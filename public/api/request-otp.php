<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/vendor/autoload.php';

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
function readRequestPayload(): array
{
    $body = Validator::readJsonBody();
    if ($body === [] && $_POST !== []) {
        return $_POST;
    }

    return $body;
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    header('Allow: POST');
    Validator::jsonResponse(false, 'Method not allowed. Use POST.', null, 405);
}

try {
    $config = Config::load(dirname(__DIR__, 2));
} catch (\Throwable $e) {
    error_log(sprintf('[SAK API request-otp] Config load failed: %s', $e->getMessage()));
    Validator::jsonResponse(false, 'Service configuration error. Please contact the administrator.', null, 500);
}

try {
    $body = readRequestPayload();
} catch (\InvalidArgumentException|\JsonException $e) {
    Validator::jsonResponse(false, 'Invalid request payload format.', null, 400);
}

$rawEmail = isset($body['email']) && is_string($body['email']) ? $body['email'] : '';
$allowedDomain = $config->allowedDomain();

try {
    $email = Validator::validateInstitutionalEmail($rawEmail, $allowedDomain);
} catch (\InvalidArgumentException $e) {
    Validator::jsonResponse(false, $e->getMessage(), null, 400);
}

try {
    $pdo = Database::getConnection($config);
    $stmt = $pdo->prepare(
        'SELECT id, student_id, full_name, email, award_title, event_date, certificate_code, status
         FROM recipients
         WHERE email = :email
         LIMIT 1'
    );
    $stmt->execute([':email' => $email]);
    $recipient = $stmt->fetch();
} catch (\Throwable $e) {
    error_log(sprintf('[SAK API request-otp] Database lookup failed: %s', $e->getMessage()));
    Validator::jsonResponse(false, 'Unable to verify recipient record right now. Please try again later.', null, 500);
}

if (!is_array($recipient)) {
    Validator::jsonResponse(
        false,
        'Email address was not found in the official SAK certificate roster.',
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

$recipientId = (int) $recipient['id'];
$ipAddress = Validator::getClientIp();

try {
    $otpService = new OtpService($pdo, $config);
    $issued = $otpService->issueOtp($email);
} catch (\RuntimeException $e) {
    if ($e->getCode() === 429) {
        try {
            Database::logAudit($pdo, $recipientId, 'otp_rate_limited', 'OTP request blocked by rate limit', $ipAddress);
        } catch (\Throwable $auditError) {
            error_log(sprintf('[SAK API request-otp] Audit log failed: %s', $auditError->getMessage()));
        }

        Validator::jsonResponse(false, $e->getMessage(), null, 429);
    }

    error_log(sprintf('[SAK API request-otp] OTP issuance failed: %s', $e->getMessage()));
    Validator::jsonResponse(false, 'Unable to generate verification code right now. Please try again later.', null, 500);
} catch (\Throwable $e) {
    error_log(sprintf('[SAK API request-otp] Unexpected OTP issuance error: %s', $e->getMessage()));
    Validator::jsonResponse(false, 'Unable to generate verification code right now. Please try again later.', null, 500);
}

$otpCode = (string) ($issued['otp'] ?? '');
$expiryMinutes = (int) ($issued['expires_in_minutes'] ?? $config->getInt('OTP_EXPIRY_MINUTES', 10));

try {
    $mailer = new Mailer($config);
    $mailer->sendOtp($email, (string) $recipient['full_name'], $otpCode, $expiryMinutes);
} catch (\Throwable $e) {
    error_log(sprintf('[SAK API request-otp] Failed sending OTP email to %s: %s', $email, $e->getMessage()));
    Validator::jsonResponse(
        false,
        'Unable to send the verification code email right now. Please try again later or contact the administrator.',
        null,
        500
    );
}

try {
    Database::logAudit($pdo, $recipientId, 'otp_requested', '6-digit verification OTP sent', $ipAddress);
} catch (\Throwable $e) {
    error_log(sprintf('[SAK API request-otp] Audit log failed after OTP send: %s', $e->getMessage()));
}

Validator::jsonResponse(
    true,
    sprintf('A 6-digit verification code has been sent to your @%s inbox.', $allowedDomain),
    [
        'email' => $email,
        'expires_in_minutes' => $expiryMinutes,
    ],
    200
);
