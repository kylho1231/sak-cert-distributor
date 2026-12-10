<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/vendor/autoload.php';

use App\CertificateBuilder;
use App\Config;
use App\Database;
use App\Mailer;
use App\Validator;

const ALLOWED_STATUS_FILTERS = ['all', 'pending', 'sent', 'claimed', 'revoked'];
const MIN_BATCH_SIZE = 1;
const MAX_BATCH_SIZE = 20;

/**
 * Reads JSON request payload with fallback to form-encoded POST fields.
 *
 * @return array<string, mixed>
 */
function readBulkRequestPayload(): array
{
    $body = Validator::readJsonBody();
    if ($body === [] && $_POST !== []) {
        return $_POST;
    }

    return $body;
}

/**
 * Escapes SQL LIKE wildcards using '!' as a portable escape character.
 */
function escapeLikeTerm(string $term): string
{
    return str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $term);
}

/**
 * Sanitizes an array of integer IDs for SQL exclusion clauses.
 *
 * @return array<int, int>
 */
function sanitizePositiveIntList(mixed $raw): array
{
    if (!is_array($raw)) {
        return [];
    }

    $ids = [];
    foreach ($raw as $item) {
        $id = filter_var($item, FILTER_VALIDATE_INT);
        if ($id !== false && $id > 0) {
            $ids[] = $id;
        }
    }

    return array_values(array_unique($ids));
}

/**
 * Builds the canonical verification URL for a certificate code.
 */
function buildRecipientVerifyUrl(Config $config, string $certificateCode): string
{
    return rtrim($config->appUrl(), '/') . '/verify.php?code=' . rawurlencode($certificateCode);
}

/**
 * Queries aggregate recipient counts grouped by status.
 *
 * @return array{total: int, pending: int, sent: int, claimed: int, revoked: int}
 */
function fetchRosterStats(\PDO $pdo): array
{
    $stats = [
        'total' => 0,
        'pending' => 0,
        'sent' => 0,
        'claimed' => 0,
        'revoked' => 0,
    ];

    $stmt = $pdo->query('SELECT status, COUNT(*) AS cnt FROM recipients GROUP BY status');
    foreach ($stmt->fetchAll() as $row) {
        $rowStatus = (string) ($row['status'] ?? '');
        $count = (int) ($row['cnt'] ?? 0);
        if (array_key_exists($rowStatus, $stats)) {
            $stats[$rowStatus] = $count;
        }
        $stats['total'] += $count;
    }

    return $stats;
}

/**
 * Fetches recipients filtered by optional status and parameterized search term.
 *
 * @return array<int, array<string, mixed>>
 */
function fetchFilteredRecipients(\PDO $pdo, string $status, string $search): array
{
    $whereClauses = [];
    $params = [];

    if ($status !== 'all') {
        $whereClauses[] = 'status = :status';
        $params[':status'] = $status;
    }

    if ($search !== '') {
        $likeValue = '%' . escapeLikeTerm($search) . '%';
        $whereClauses[] = "(full_name LIKE :q_name ESCAPE '!'
            OR email LIKE :q_email ESCAPE '!'
            OR student_id LIKE :q_sid ESCAPE '!'
            OR certificate_code LIKE :q_code ESCAPE '!'
            OR award_title LIKE :q_award ESCAPE '!')";
        $params[':q_name'] = $likeValue;
        $params[':q_email'] = $likeValue;
        $params[':q_sid'] = $likeValue;
        $params[':q_code'] = $likeValue;
        $params[':q_award'] = $likeValue;
    }

    $sql = 'SELECT id, student_id, full_name, email, award_title, event_date, certificate_code,
                   pdf_path, status, claimed_at, emailed_at, created_at
            FROM recipients';
    if ($whereClauses !== []) {
        $sql .= ' WHERE ' . implode(' AND ', $whereClauses);
    }
    $sql .= ' ORDER BY id DESC';

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);

    return $stmt->fetchAll();
}

/**
 * Fetches the 15 most recent audit log entries joined with recipient details.
 *
 * @return array<int, array<string, mixed>>
 */
function fetchRecentAuditLogs(\PDO $pdo): array
{
    $stmt = $pdo->query(
        'SELECT a.id, a.recipient_id, a.action, a.details, a.ip_address, a.created_at,
                r.full_name, r.certificate_code
         FROM audit_logs a
         LEFT JOIN recipients r ON r.id = a.recipient_id
         ORDER BY a.id DESC
         LIMIT 15'
    );

    return $stmt->fetchAll();
}

/**
 * Handles GET requests: returns roster statistics, filtered recipients, and recent audit logs.
 */
function handleRosterGet(\PDO $pdo): never
{
    $status = strtolower(trim((string) ($_GET['status'] ?? 'all')));
    if ($status === '') {
        $status = 'all';
    }

    if (!in_array($status, ALLOWED_STATUS_FILTERS, true)) {
        Validator::jsonResponse(false, 'Invalid status filter.', null, 400);
    }

    $search = trim((string) ($_GET['q'] ?? ''));

    Validator::jsonResponse(
        true,
        'Roster loaded.',
        [
            'stats' => fetchRosterStats($pdo),
            'recipients' => fetchFilteredRecipients($pdo, $status, $search),
            'audit_logs' => fetchRecentAuditLogs($pdo),
        ],
        200
    );
}

/**
 * Fetches the next batch of pending recipients excluding any already-failed IDs.
 *
 * @param array<int, int> $excludeIds
 * @return array<int, array<string, mixed>>
 */
function fetchPendingBatch(\PDO $pdo, int $batchSize, array $excludeIds): array
{
    $sql = 'SELECT id, student_id, full_name, email, award_title, event_date, certificate_code, pdf_path, status
            FROM recipients
            WHERE status = ?';

    if ($excludeIds !== []) {
        $placeholders = implode(', ', array_fill(0, count($excludeIds), '?'));
        $sql .= " AND id NOT IN ({$placeholders})";
    }

    $sql .= ' ORDER BY id ASC LIMIT ?';

    $stmt = $pdo->prepare($sql);
    $paramIndex = 1;
    $stmt->bindValue($paramIndex++, 'pending', \PDO::PARAM_STR);
    foreach ($excludeIds as $id) {
        $stmt->bindValue($paramIndex++, $id, \PDO::PARAM_INT);
    }
    $stmt->bindValue($paramIndex, $batchSize, \PDO::PARAM_INT);
    $stmt->execute();

    return $stmt->fetchAll();
}

/**
 * Counts remaining pending recipients excluding IDs already marked as failed in the current run.
 *
 * @param array<int, int> $excludedIds
 */
function countRemainingPending(\PDO $pdo, array $excludedIds): int
{
    $sql = 'SELECT COUNT(*) FROM recipients WHERE status = ?';
    if ($excludedIds !== []) {
        $placeholders = implode(', ', array_fill(0, count($excludedIds), '?'));
        $sql .= " AND id NOT IN ({$placeholders})";
    }

    $stmt = $pdo->prepare($sql);
    $paramIndex = 1;
    $stmt->bindValue($paramIndex++, 'pending', \PDO::PARAM_STR);
    foreach ($excludedIds as $id) {
        $stmt->bindValue($paramIndex++, $id, \PDO::PARAM_INT);
    }
    $stmt->execute();

    return (int) $stmt->fetchColumn();
}

/**
 * Generates and emails a certificate for a single pending recipient without aborting the batch.
 *
 * @param array<string, mixed> $recipient
 * @return array{recipient_id: int, full_name: string, email: string, certificate_code: string, success: bool, message: string}
 */
function dispatchSingleRecipient(
    Config $config,
    \PDO $pdo,
    \PDOStatement $updateStmt,
    CertificateBuilder $builder,
    Mailer $mailer,
    array $recipient,
    string $ipAddress,
): array {
    $recipientId = (int) $recipient['id'];
    $fullName = (string) $recipient['full_name'];
    $email = (string) $recipient['email'];
    $certificateCode = (string) $recipient['certificate_code'];

    try {
        $pdfPath = $builder->generateForRecipient($recipient);
        $verifyUrl = buildRecipientVerifyUrl($config, $certificateCode);

        $mailer->sendCertificate(
            $email,
            $fullName,
            (string) $recipient['award_title'],
            $certificateCode,
            $pdfPath,
            $verifyUrl
        );

        $updateStmt->execute([
            ':status' => 'sent',
            ':pdf_path' => 'storage/generated/' . basename($pdfPath),
            ':emailed_at' => (new \DateTimeImmutable())->format('Y-m-d H:i:s'),
            ':id' => $recipientId,
        ]);

        Database::logAudit(
            $pdo,
            $recipientId,
            'certificate_bulk_sent',
            sprintf('Certificate %s generated and bulk-emailed', $certificateCode),
            $ipAddress
        );

        return [
            'recipient_id' => $recipientId,
            'full_name' => $fullName,
            'email' => $email,
            'certificate_code' => $certificateCode,
            'success' => true,
            'message' => 'Sent successfully.',
        ];
    } catch (\Throwable $e) {
        error_log(sprintf('[SAC API bulk-send] Failed recipient #%d (%s): %s', $recipientId, $email, $e->getMessage()));

        try {
            Database::logAudit(
                $pdo,
                $recipientId,
                'certificate_send_failed',
                'Bulk dispatch failed: ' . mb_substr($e->getMessage(), 0, 200),
                $ipAddress
            );
        } catch (\Throwable $auditError) {
            error_log(sprintf('[SAC API bulk-send] Audit log failed: %s', $auditError->getMessage()));
        }

        return [
            'recipient_id' => $recipientId,
            'full_name' => $fullName,
            'email' => $email,
            'certificate_code' => $certificateCode,
            'success' => false,
            'message' => 'Failed to generate or email certificate. Check server logs.',
        ];
    }
}

/**
 * Handles POST action 'bulk_batch': processes a bounded batch of pending recipients.
 *
 * @param array<string, mixed> $body
 */
function handleBulkBatch(Config $config, \PDO $pdo, array $body): never
{
    $defaultBatchSize = $config->getInt('BULK_BATCH_SIZE', 5);
    $requestedSize = filter_var($body['batch_size'] ?? $defaultBatchSize, FILTER_VALIDATE_INT);
    $batchSize = max(MIN_BATCH_SIZE, min(MAX_BATCH_SIZE, $requestedSize === false ? $defaultBatchSize : $requestedSize));

    $excludeIds = sanitizePositiveIntList($body['exclude_ids'] ?? []);
    $recipients = fetchPendingBatch($pdo, $batchSize, $excludeIds);

    $builder = new CertificateBuilder($config);
    $mailer = new Mailer($config);
    $ipAddress = Validator::getClientIp();
    $updateStmt = $pdo->prepare(
        'UPDATE recipients SET status = :status, pdf_path = :pdf_path, emailed_at = :emailed_at WHERE id = :id'
    );

    $succeeded = 0;
    $failed = 0;
    $failedIds = [];
    $batchResults = [];

    foreach ($recipients as $recipient) {
        $result = dispatchSingleRecipient($config, $pdo, $updateStmt, $builder, $mailer, $recipient, $ipAddress);
        $batchResults[] = $result;

        if ($result['success']) {
            $succeeded++;
        } else {
            $failed++;
            $failedIds[] = $result['recipient_id'];
        }
    }

    $processed = count($batchResults);
    $allExcluded = array_values(array_unique(array_merge($excludeIds, $failedIds)));
    $remainingPending = countRemainingPending($pdo, $allExcluded);

    $message = $processed === 0
        ? 'No remaining pending recipients to send.'
        : sprintf('Processed %d recipient(s): %d sent, %d failed.', $processed, $succeeded, $failed);

    Validator::jsonResponse(
        true,
        $message,
        [
            'processed' => $processed,
            'succeeded' => $succeeded,
            'failed' => $failed,
            'remaining_pending' => $remainingPending,
            'failed_ids' => $failedIds,
            'batch_results' => $batchResults,
        ],
        200
    );
}

/**
 * Handles POST action 'resend': regenerates/retrieves PDF and emails a single recipient.
 *
 * @param array<string, mixed> $body
 */
function handleResend(Config $config, \PDO $pdo, array $body): never
{
    $recipientId = filter_var($body['recipient_id'] ?? null, FILTER_VALIDATE_INT);
    if ($recipientId === false || $recipientId <= 0) {
        Validator::jsonResponse(false, 'A valid recipient_id is required.', null, 400);
    }

    $stmt = $pdo->prepare(
        'SELECT id, student_id, full_name, email, award_title, event_date, certificate_code, pdf_path, status
         FROM recipients
         WHERE id = :id
         LIMIT 1'
    );
    $stmt->execute([':id' => $recipientId]);
    $recipient = $stmt->fetch();

    if (!is_array($recipient)) {
        Validator::jsonResponse(false, 'Recipient record was not found.', null, 404);
    }

    if (($recipient['status'] ?? '') === 'revoked') {
        Validator::jsonResponse(false, 'Cannot resend a revoked certificate.', null, 403);
    }

    $certificateCode = (string) $recipient['certificate_code'];
    $recipientEmail = (string) $recipient['email'];

    try {
        $pdfPath = (new CertificateBuilder($config))->generateForRecipient($recipient);
        (new Mailer($config))->sendCertificate(
            $recipientEmail,
            (string) $recipient['full_name'],
            (string) $recipient['award_title'],
            $certificateCode,
            $pdfPath,
            buildRecipientVerifyUrl($config, $certificateCode)
        );
    } catch (\Throwable $e) {
        error_log(sprintf('[SAC API bulk-send] Resend failed for recipient #%d: %s', $recipientId, $e->getMessage()));
        Validator::jsonResponse(false, 'Unable to resend the certificate email right now. Check SMTP configuration and logs.', null, 500);
    }

    $currentStatus = (string) $recipient['status'];
    $newStatus = $currentStatus === 'pending' ? 'sent' : $currentStatus;

    $updateStmt = $pdo->prepare('UPDATE recipients SET status = :status, pdf_path = :pdf_path, emailed_at = :emailed_at WHERE id = :id');
    $updateStmt->execute([
        ':status' => $newStatus,
        ':pdf_path' => 'storage/generated/' . basename($pdfPath),
        ':emailed_at' => (new \DateTimeImmutable())->format('Y-m-d H:i:s'),
        ':id' => $recipientId,
    ]);

    Database::logAudit(
        $pdo,
        $recipientId,
        'certificate_resent',
        sprintf('Administrator resent certificate %s to %s', $certificateCode, $recipientEmail),
        Validator::getClientIp()
    );

    Validator::jsonResponse(
        true,
        sprintf('Certificate resent to %s.', $recipientEmail),
        ['recipient_id' => $recipientId, 'email' => $recipientEmail, 'status' => $newStatus],
        200
    );
}

/**
 * Handles POST action 'toggle_revoke': revokes an active certificate or restores a revoked one.
 *
 * @param array<string, mixed> $body
 */
function handleToggleRevoke(\PDO $pdo, array $body): never
{
    $recipientId = filter_var($body['recipient_id'] ?? null, FILTER_VALIDATE_INT);
    if ($recipientId === false || $recipientId <= 0) {
        Validator::jsonResponse(false, 'A valid recipient_id is required.', null, 400);
    }

    $stmt = $pdo->prepare('SELECT id, certificate_code, status, claimed_at, emailed_at FROM recipients WHERE id = :id LIMIT 1');
    $stmt->execute([':id' => $recipientId]);
    $recipient = $stmt->fetch();

    if (!is_array($recipient)) {
        Validator::jsonResponse(false, 'Recipient record was not found.', null, 404);
    }

    $certificateCode = (string) $recipient['certificate_code'];
    $isRevoked = ((string) $recipient['status']) === 'revoked';

    if ($isRevoked) {
        $newStatus = ($recipient['claimed_at'] !== null && (string) $recipient['claimed_at'] !== '')
            ? 'claimed'
            : (($recipient['emailed_at'] !== null && (string) $recipient['emailed_at'] !== '') ? 'sent' : 'pending');
        $auditAction = 'certificate_restored';
        $auditDetails = sprintf('Administrator restored certificate %s to status "%s"', $certificateCode, $newStatus);
        $message = sprintf('Certificate %s has been restored (%s).', $certificateCode, $newStatus);
    } else {
        $newStatus = 'revoked';
        $auditAction = 'certificate_revoked';
        $auditDetails = sprintf('Administrator revoked certificate %s', $certificateCode);
        $message = sprintf('Certificate %s has been revoked.', $certificateCode);
    }

    $updateStmt = $pdo->prepare('UPDATE recipients SET status = :status WHERE id = :id');
    $updateStmt->execute([':status' => $newStatus, ':id' => $recipientId]);

    Database::logAudit($pdo, $recipientId, $auditAction, $auditDetails, Validator::getClientIp());

    Validator::jsonResponse(true, $message, ['recipient_id' => $recipientId, 'new_status' => $newStatus], 200);
}

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
if ($method !== 'GET' && $method !== 'POST') {
    header('Allow: GET, POST');
    Validator::jsonResponse(false, 'Method not allowed. Use GET or POST.', null, 405);
}

try {
    $config = Config::load(dirname(__DIR__, 2));
} catch (\Throwable $e) {
    error_log(sprintf('[SAC API bulk-send] Config load failed: %s', $e->getMessage()));
    Validator::jsonResponse(false, 'Service configuration error. Please contact the administrator.', null, 500);
}

Validator::requireAdminAuth(true);

try {
    if ($method === 'GET') {
        handleRosterGet(Database::getConnection($config));
    }

    try {
        $body = readBulkRequestPayload();
    } catch (\InvalidArgumentException|\JsonException $e) {
        Validator::jsonResponse(false, 'Invalid request payload format.', null, 400);
    }

    $csrfToken = (string) ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? $body['csrf_token'] ?? '');
    if (!Validator::verifyCsrfToken($csrfToken)) {
        Validator::jsonResponse(false, 'Invalid or missing CSRF token. Please refresh and try again.', null, 403);
    }

    $action = isset($body['action']) && is_string($body['action']) ? trim($body['action']) : '';
    if ($action === '') {
        $action = 'bulk_batch';
    }

    $pdo = Database::getConnection($config);

    if ($action === 'bulk_batch') {
        handleBulkBatch($config, $pdo, $body);
    }

    if ($action === 'resend') {
        handleResend($config, $pdo, $body);
    }

    if ($action === 'toggle_revoke') {
        handleToggleRevoke($pdo, $body);
    }

    Validator::jsonResponse(false, 'Unsupported action.', null, 400);
} catch (\Throwable $e) {
    error_log(sprintf('[SAC API bulk-send] Unhandled error: %s in %s:%d', $e->getMessage(), $e->getFile(), $e->getLine()));
    Validator::jsonResponse(false, 'An unexpected error occurred while processing the request.', null, 500);
}
