<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/vendor/autoload.php';

use App\CertificateBuilder;
use App\Config;
use App\Database;
use App\Mailer;
use App\OtpService;
use App\Validator;

/**
 * Reads JSON request payload with fallback to form-encoded POST fields.
 *
 * @return array<string, mixed>
 */
function readVerifyRequestPayload(): array
{
    $body = Validator::readJsonBody();
    if ($body === [] && $_POST !== []) {
        return $_POST;
    }

    return $body;
}

/**
 * Maps OTP verification failure reasons to a clean client message and HTTP status.
 *
 * @return array{message: string, status: int}
 */
function mapOtpFailureResponse(string $reason, int $remainingAttempts): array
{
    $normalized = strtolower(trim($reason));
    $isMaxAttempts = $remainingAttempts <= 0 && (
        str_contains($normalized, 'attempt')
        || str_contains($normalized, 'max')
        || str_contains($normalized, 'too many')
        || str_contains($normalized, 'locked')
    );

    if ($isMaxAttempts) {
        return [
            'message' => 'Maximum verification attempts exceeded. Please request a new 6-digit code.',
            'status' => 429,
        ];
    }

    if ($normalized === '' || $normalized === 'invalid' || $normalized === 'mismatch') {
        $msg = $remainingAttempts > 0
            ? sprintf('Invalid verification code. %d attempt(s) remaining.', $remainingAttempts)
            : 'Invalid verification code. Please request a new 6-digit code.';

        return ['message' => $msg, 'status' => 401];
    }

    if ($normalized === 'expired') {
        return [
            'message' => 'Your verification code has expired. Please request a new 6-digit code.',
            'status' => 401,
        ];
    }

    if ($normalized === 'not_found' || $normalized === 'no_otp' || $normalized === 'missing') {
        return [
            'message' => 'No active verification code was found. Please request a new 6-digit code.',
            'status' => 401,
        ];
    }

    return ['message' => $reason, 'status' => 401];
}

/**
 * Builds the canonical verification URL for a certificate code.
 */
function buildVerifyUrl(Config $config, string $certificateCode): string
{
    return rtrim($config->appUrl(), '/') . '/verify.php?code=' . rawurlencode($certificateCode);
}

/**
 * Loads an active (non-revoked) recipient by institutional email or terminates with 404/403 JSON.
 *
 * @return array<string, mixed>
 */
function findActiveRecipientByEmail(\PDO $pdo, string $email): array
{
    $stmt = $pdo->prepare(
        'SELECT id, student_id, full_name, email, award_title, event_date, certificate_code, pdf_path, status, claimed_at, emailed_at
         FROM recipients
         WHERE email = :email
         LIMIT 1'
    );
    $stmt->execute([':email' => $email]);
    $recipient = $stmt->fetch();

    if (!is_array($recipient)) {
        Validator::jsonResponse(
            false,
            'Email address was not found in the official SAC certificate roster.',
            null,
            404
        );
    }

    if (($recipient['status'] ?? '') === 'revoked') {
        Validator::jsonResponse(
            false,
            'This certificate record has been revoked. Contact the administrator.',
            null,
            403
        );
    }

    return $recipient;
}

/**
 * Attempts optional email delivery after OTP claim without failing the claim itself on SMTP error.
 *
 * @param array<string, mixed> $recipient
 * @return array{emailed: bool, email_error: ?string}
 */
function attemptClaimEmailDelivery(
    Config $config,
    \PDO $pdo,
    array $recipient,
    string $pdfPath,
    string $verifyUrl,
    string $timestamp,
    string $ipAddress,
): array {
    $recipientId = (int) $recipient['id'];

    try {
        $mailer = new Mailer($config);
        $mailer->sendCertificate(
            (string) $recipient['email'],
            (string) $recipient['full_name'],
            (string) $recipient['award_title'],
            (string) $recipient['certificate_code'],
            $pdfPath,
            $verifyUrl
        );

        $emailUpdateStmt = $pdo->prepare('UPDATE recipients SET emailed_at = :emailed_at WHERE id = :id');
        $emailUpdateStmt->execute([
            ':emailed_at' => $timestamp,
            ':id' => $recipientId,
        ]);

        Database::logAudit($pdo, $recipientId, 'certificate_emailed_self', 'Certificate emailed upon claim', $ipAddress);

        return ['emailed' => true, 'email_error' => null];
    } catch (\Throwable $e) {
        error_log(sprintf('[SAC API verify-otp] Optional claim email failed for recipient #%d: %s', $recipientId, $e->getMessage()));

        return [
            'emailed' => false,
            'email_error' => 'Your certificate is ready to download, but we could not send the email copy right now.',
        ];
    }
}

/**
 * Handles Action A: OTP verification, certificate stamping, claim recording, and download token issuance.
 *
 * @param array<string, mixed> $body
 */
function handleOtpVerification(Config $config, array $body): never
{
    $rawEmail = isset($body['email']) && is_string($body['email']) ? $body['email'] : '';
    $otp = isset($body['otp']) && is_string($body['otp']) ? trim($body['otp']) : '';
    $sendEmail = filter_var($body['send_email'] ?? false, FILTER_VALIDATE_BOOLEAN);

    try {
        $email = Validator::validateInstitutionalEmail($rawEmail, $config->allowedDomain());
    } catch (\InvalidArgumentException $e) {
        Validator::jsonResponse(false, $e->getMessage(), null, 400);
    }

    if (!Validator::isValidOtp($otp)) {
        Validator::jsonResponse(false, 'Please enter a valid 6-digit numeric verification code.', null, 400);
    }

    $pdo = Database::getConnection($config);
    $recipient = findActiveRecipientByEmail($pdo, $email);
    $recipientId = (int) $recipient['id'];
    $ipAddress = Validator::getClientIp();

    $result = (new OtpService($pdo, $config))->verifyOtp($email, $otp);
    if (!($result['valid'] ?? false)) {
        $reason = (string) ($result['reason'] ?? 'Invalid verification code.');
        $remainingAttempts = max(0, (int) ($result['remaining_attempts'] ?? 0));

        Database::logAudit(
            $pdo,
            $recipientId,
            'otp_verify_failed',
            'OTP verification failed: ' . mb_substr($reason, 0, 200),
            $ipAddress
        );

        $mapped = mapOtpFailureResponse($reason, $remainingAttempts);
        Validator::jsonResponse(false, $mapped['message'], ['remaining_attempts' => $remainingAttempts], $mapped['status']);
    }

    $pdfPath = (new CertificateBuilder($config))->generateForRecipient($recipient);
    $now = (new \DateTimeImmutable())->format('Y-m-d H:i:s');

    $updateStmt = $pdo->prepare(
        'UPDATE recipients
         SET pdf_path = :pdf_path,
             status = :status,
             claimed_at = COALESCE(claimed_at, :claimed_at)
         WHERE id = :id'
    );
    $updateStmt->execute([
        ':pdf_path' => 'storage/generated/' . basename($pdfPath),
        ':status' => 'claimed',
        ':claimed_at' => $now,
        ':id' => $recipientId,
    ]);

    $certificateCode = (string) $recipient['certificate_code'];
    $verifyUrl = buildVerifyUrl($config, $certificateCode);
    $emailStatus = $sendEmail
        ? attemptClaimEmailDelivery($config, $pdo, $recipient, $pdfPath, $verifyUrl, $now, $ipAddress)
        : ['emailed' => false, 'email_error' => null];

    $downloadToken = Validator::createDownloadToken(
        $recipientId,
        $certificateCode,
        $config->appSecret(),
        $config->getInt('DOWNLOAD_TOKEN_TTL_SECONDS', 900)
    );

    Database::logAudit($pdo, $recipientId, 'certificate_claimed', 'OTP verified and certificate claimed', $ipAddress);

    $responseData = [
        'download_token' => $downloadToken,
        'download_url' => 'api/download.php?token=' . urlencode($downloadToken),
        'verify_url' => $verifyUrl,
        'emailed' => $emailStatus['emailed'],
        'recipient' => [
            'student_id' => (string) $recipient['student_id'],
            'full_name' => (string) $recipient['full_name'],
            'email' => (string) $recipient['email'],
            'award_title' => (string) $recipient['award_title'],
            'event_date' => (string) $recipient['event_date'],
            'certificate_code' => $certificateCode,
            'status' => 'claimed',
        ],
    ];

    if ($emailStatus['email_error'] !== null) {
        $responseData['email_error'] = $emailStatus['email_error'];
    }

    Validator::jsonResponse(true, 'Verification successful. Your official certificate is ready.', $responseData, 200);
}

/**
 * Handles Action B: emailing a copy of the claimed certificate using a valid signed download token.
 *
 * @param array<string, mixed> $body
 */
function handleEmailCopy(Config $config, array $body): never
{
    $token = isset($body['token']) && is_string($body['token']) ? trim($body['token']) : '';
    if ($token === '') {
        Validator::jsonResponse(false, 'Download token is required.', null, 400);
    }

    $payload = Validator::verifyDownloadToken($token, $config->appSecret());
    if ($payload === null) {
        Validator::jsonResponse(false, 'Your download session has expired or is invalid. Please verify your OTP again.', null, 401);
    }

    $pdo = Database::getConnection($config);
    $stmt = $pdo->prepare(
        'SELECT id, student_id, full_name, email, award_title, event_date, certificate_code, pdf_path, status
         FROM recipients
         WHERE id = :id AND certificate_code = :certificate_code
         LIMIT 1'
    );
    $stmt->execute([
        ':id' => (int) $payload['recipient_id'],
        ':certificate_code' => (string) $payload['certificate_code'],
    ]);
    $recipient = $stmt->fetch();

    if (!is_array($recipient)) {
        Validator::jsonResponse(false, 'Certificate record was not found.', null, 404);
    }

    if (($recipient['status'] ?? '') === 'revoked') {
        Validator::jsonResponse(false, 'This certificate record has been revoked. Contact the administrator.', null, 403);
    }

    $recipientId = (int) $recipient['id'];
    $certificateCode = (string) $recipient['certificate_code'];
    $recipientEmail = (string) $recipient['email'];
    $pdfPath = (new CertificateBuilder($config))->generateForRecipient($recipient);
    $verifyUrl = buildVerifyUrl($config, $certificateCode);

    try {
        (new Mailer($config))->sendCertificate(
            $recipientEmail,
            (string) $recipient['full_name'],
            (string) $recipient['award_title'],
            $certificateCode,
            $pdfPath,
            $verifyUrl
        );
    } catch (\Throwable $e) {
        error_log(sprintf('[SAC API verify-otp] Email copy failed for recipient #%d: %s', $recipientId, $e->getMessage()));
        Validator::jsonResponse(
            false,
            'Unable to email your certificate right now. Please download the PDF directly or try again later.',
            null,
            500
        );
    }

    $updateStmt = $pdo->prepare('UPDATE recipients SET pdf_path = :pdf_path, emailed_at = :emailed_at WHERE id = :id');
    $updateStmt->execute([
        ':pdf_path' => 'storage/generated/' . basename($pdfPath),
        ':emailed_at' => (new \DateTimeImmutable())->format('Y-m-d H:i:s'),
        ':id' => $recipientId,
    ]);

    Database::logAudit(
        $pdo,
        $recipientId,
        'certificate_emailed_self',
        'Recipient requested PDF copy via institutional email',
        Validator::getClientIp()
    );

    Validator::jsonResponse(
        true,
        sprintf('A copy of your certificate has been emailed to your @%s inbox.', $config->allowedDomain()),
        ['email' => $recipientEmail],
        200
    );
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    header('Allow: POST');
    Validator::jsonResponse(false, 'Method not allowed. Use POST.', null, 405);
}

try {
    $config = Config::load(dirname(__DIR__, 2));
} catch (\Throwable $e) {
    error_log(sprintf('[SAC API verify-otp] Config load failed: %s', $e->getMessage()));
    Validator::jsonResponse(false, 'Service configuration error. Please contact the administrator.', null, 500);
}

try {
    $body = readVerifyRequestPayload();
} catch (\InvalidArgumentException|\JsonException $e) {
    Validator::jsonResponse(false, 'Invalid request payload format.', null, 400);
}

$action = isset($body['action']) && is_string($body['action']) ? trim($body['action']) : '';
if ($action === '') {
    $action = 'verify';
}

try {
    if ($action === 'verify') {
        handleOtpVerification($config, $body);
    }

    if ($action === 'email_copy') {
        handleEmailCopy($config, $body);
    }

    Validator::jsonResponse(false, 'Unsupported action.', null, 400);
} catch (\Throwable $e) {
    error_log(sprintf('[SAC API verify-otp] Unhandled error: %s in %s:%d', $e->getMessage(), $e->getFile(), $e->getLine()));
    Validator::jsonResponse(false, 'An unexpected error occurred while processing your request.', null, 500);
}
