<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/vendor/autoload.php';

use App\CertificateBuilder;
use App\Config;
use App\Database;
use App\Validator;

/**
 * Validates request authentication/token parameters before establishing a database connection.
 *
 * @return array{mode: 'admin'|'token', recipient_id: int, certificate_code: ?string}
 */
function authorizeDownloadParams(Config $config): array
{
    $isAdminPreview = isset($_GET['admin_preview']) && (string) $_GET['admin_preview'] === '1';

    if ($isAdminPreview) {
        if (!Validator::isAdminAuthenticated()) {
            Validator::jsonResponse(false, 'Administrator authentication is required.', null, 401);
        }

        $recipientId = filter_var($_GET['recipient_id'] ?? null, FILTER_VALIDATE_INT);
        if ($recipientId === false || $recipientId <= 0) {
            Validator::jsonResponse(false, 'A valid recipient_id is required.', null, 400);
        }

        return [
            'mode' => 'admin',
            'recipient_id' => $recipientId,
            'certificate_code' => null,
        ];
    }

    $token = isset($_GET['token']) && is_string($_GET['token']) ? trim($_GET['token']) : '';
    if ($token === '') {
        Validator::jsonResponse(false, 'A valid download token is required.', null, 401);
    }

    try {
        $payload = Validator::verifyDownloadToken($token, $config->appSecret());
    } catch (\Throwable $e) {
        error_log(sprintf('[SAC API download] Token verification configuration error: %s', $e->getMessage()));
        Validator::jsonResponse(false, 'Service configuration error. Please contact the administrator.', null, 500);
    }

    if ($payload === null) {
        Validator::jsonResponse(
            false,
            'Download link is invalid or has expired. Please verify your OTP again.',
            null,
            401
        );
    }

    return [
        'mode' => 'token',
        'recipient_id' => (int) $payload['recipient_id'],
        'certificate_code' => (string) $payload['certificate_code'],
    ];
}

/**
 * Loads the authorized recipient row and resolves corresponding audit metadata.
 *
 * @param array{mode: 'admin'|'token', recipient_id: int, certificate_code: ?string} $auth
 * @return array{recipient: array<string, mixed>, audit_action: string, audit_details: string}
 */
function loadAuthorizedRecipient(\PDO $pdo, array $auth): array
{
    if ($auth['mode'] === 'admin') {
        $stmt = $pdo->prepare(
            'SELECT id, student_id, full_name, email, award_title, event_date, certificate_code, pdf_path, status
             FROM recipients
             WHERE id = :id
             LIMIT 1'
        );
        $stmt->execute([':id' => $auth['recipient_id']]);
        $recipient = $stmt->fetch();

        if (!is_array($recipient)) {
            Validator::jsonResponse(false, 'Certificate record was not found.', null, 404);
        }

        return [
            'recipient' => $recipient,
            'audit_action' => 'certificate_admin_previewed',
            'audit_details' => 'Administrator previewed certificate PDF',
        ];
    }

    $stmt = $pdo->prepare(
        'SELECT id, student_id, full_name, email, award_title, event_date, certificate_code, pdf_path, status
         FROM recipients
         WHERE id = :id AND certificate_code = :certificate_code
         LIMIT 1'
    );
    $stmt->execute([
        ':id' => $auth['recipient_id'],
        ':certificate_code' => (string) $auth['certificate_code'],
    ]);
    $recipient = $stmt->fetch();

    if (!is_array($recipient)) {
        Validator::jsonResponse(false, 'Certificate record was not found.', null, 404);
    }

    if (($recipient['status'] ?? '') === 'revoked') {
        Validator::jsonResponse(
            false,
            'This certificate record has been revoked and cannot be downloaded.',
            null,
            403
        );
    }

    return [
        'recipient' => $recipient,
        'audit_action' => 'certificate_downloaded',
        'audit_details' => 'Recipient downloaded certificate PDF',
    ];
}

/**
 * Ensures the recipient PDF exists on disk and passes strict realpath confinement checks.
 *
 * @param array<string, mixed> $recipient
 */
function resolveSafePdfPath(Config $config, array $recipient): string
{
    $builder = new CertificateBuilder($config);
    $filePath = $builder->generateForRecipient($recipient);
    if (!is_file($filePath) || !is_readable($filePath)) {
        $filePath = $builder->generateForRecipient($recipient, true);
    }

    $resolvedBaseDir = realpath($config->generatedDir());
    $resolvedFilePath = realpath($filePath);

    if ($resolvedBaseDir === false || $resolvedFilePath === false || !is_file($resolvedFilePath) || !is_readable($resolvedFilePath)) {
        error_log('[SAC API download] Generated PDF path could not be resolved or read.');
        Validator::jsonResponse(false, 'Certificate PDF is temporarily unavailable.', null, 500);
    }

    $basePrefix = rtrim($resolvedBaseDir, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
    if (!str_starts_with($resolvedFilePath, $basePrefix)) {
        error_log(sprintf('[SAC API download] Blocked path traversal attempt: %s', $resolvedFilePath));
        Validator::jsonResponse(false, 'Access to the requested file is denied.', null, 403);
    }

    return $resolvedFilePath;
}

/**
 * Streams the validated PDF file with strict security headers.
 */
function streamPdfFile(string $resolvedFilePath, string $certificateCode, bool $inline): never
{
    $safeCode = preg_replace('/[^A-Za-z0-9_-]/', '', $certificateCode);
    if (!is_string($safeCode) || $safeCode === '') {
        $safeCode = 'certificate';
    }

    $disposition = $inline ? 'inline' : 'attachment';
    $fileSize = filesize($resolvedFilePath);

    while (ob_get_level() > 0) {
        ob_end_clean();
    }

    http_response_code(200);
    header('Content-Type: application/pdf');
    header(sprintf('Content-Disposition: %s; filename="SAC-Certificate-%s.pdf"', $disposition, $safeCode));
    if ($fileSize !== false) {
        header('Content-Length: ' . $fileSize);
    }
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: private, no-store, max-age=0');
    header('Pragma: no-cache');

    readfile($resolvedFilePath);
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
    header('Allow: GET');
    Validator::jsonResponse(false, 'Method not allowed. Use GET.', null, 405);
}

try {
    $config = Config::load(dirname(__DIR__, 2));
} catch (\Throwable $e) {
    error_log(sprintf('[SAC API download] Config load failed: %s', $e->getMessage()));
    Validator::jsonResponse(false, 'Service configuration error. Please contact the administrator.', null, 500);
}

Validator::startSecureSession();
$auth = authorizeDownloadParams($config);

try {
    $pdo = Database::getConnection($config);
    $resolved = loadAuthorizedRecipient($pdo, $auth);
    $recipient = $resolved['recipient'];
    $safePdfPath = resolveSafePdfPath($config, $recipient);

    try {
        Database::logAudit(
            $pdo,
            (int) $recipient['id'],
            $resolved['audit_action'],
            $resolved['audit_details'],
            Validator::getClientIp()
        );
    } catch (\Throwable $auditError) {
        error_log(sprintf('[SAC API download] Audit log failed: %s', $auditError->getMessage()));
    }

    $inline = ((string) ($_GET['inline'] ?? '0')) === '1';
    streamPdfFile($safePdfPath, (string) $recipient['certificate_code'], $inline);
} catch (\Throwable $e) {
    error_log(sprintf('[SAC API download] Unhandled error: %s in %s:%d', $e->getMessage(), $e->getFile(), $e->getLine()));
    Validator::jsonResponse(false, 'Unable to stream the certificate PDF right now.', null, 500);
}
