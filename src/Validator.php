<?php

declare(strict_types=1);

namespace App;

use DateTimeImmutable;
use InvalidArgumentException;
use JsonException;

final class Validator
{
    public const ALLOWED_DOMAIN = 'sak.edu.ph';

    private const MAX_EMAIL_LENGTH = 254;
    private const CSRF_SESSION_KEY = '_csrf_token';

    private function __construct()
    {
    }

    public static function normalizeEmail(string $email): string
    {
        return strtolower(trim($email));
    }

    public static function isValidInstitutionalEmail(
        string $email,
        string $allowedDomain = self::ALLOWED_DOMAIN,
    ): bool {
        $normalized = self::normalizeEmail($email);
        $domain = strtolower(ltrim(trim($allowedDomain), '@'));

        if ($normalized === '' || $domain === '' || strlen($normalized) > self::MAX_EMAIL_LENGTH) {
            return false;
        }

        if (preg_match('/[\x00-\x1F\x7F\s]/', $normalized) === 1) {
            return false;
        }

        if (filter_var($normalized, FILTER_VALIDATE_EMAIL) === false) {
            return false;
        }

        $parts = explode('@', $normalized);
        if (count($parts) !== 2 || $parts[0] === '') {
            return false;
        }

        return $parts[1] === $domain;
    }

    public static function validateInstitutionalEmail(
        string $email,
        string $allowedDomain = self::ALLOWED_DOMAIN,
    ): string {
        $normalized = self::normalizeEmail($email);
        $domain = strtolower(ltrim(trim($allowedDomain), '@'));

        if (!self::isValidInstitutionalEmail($normalized, $domain)) {
            throw new InvalidArgumentException(sprintf(
                'Invalid email address. Only official @%s institutional accounts are allowed.',
                $domain !== '' ? $domain : self::ALLOWED_DOMAIN
            ));
        }

        return $normalized;
    }

    public static function isValidOtp(string $otp): bool
    {
        return preg_match('/^\d{6}\z/', $otp) === 1;
    }

    public static function sanitizeText(string $value, int $maxLength = 255): string
    {
        $withoutControls = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', $value) ?? '';
        $normalizedSpaces = preg_replace('/[\r\n\t]+/', ' ', $withoutControls) ?? '';
        $trimmed = trim($normalizedSpaces);

        if ($maxLength <= 0) {
            return '';
        }

        return mb_substr($trimmed, 0, $maxLength, 'UTF-8');
    }

    public static function validateDate(string $date): string
    {
        $trimmed = trim($date);
        if (preg_match('/^\d{4}-\d{2}-\d{2}\z/', $trimmed) !== 1) {
            throw new InvalidArgumentException(
                'Invalid event_date format. Expected a valid YYYY-MM-DD calendar date.'
            );
        }

        $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $trimmed);
        $errors = DateTimeImmutable::getLastErrors();
        $hasErrors = is_array($errors) && ($errors['warning_count'] > 0 || $errors['error_count'] > 0);

        if ($parsed === false || $hasErrors || $parsed->format('Y-m-d') !== $trimmed) {
            throw new InvalidArgumentException(
                'Invalid event_date value. Expected a valid YYYY-MM-DD calendar date.'
            );
        }

        return $trimmed;
    }

    public static function isValidCertificateCode(string $code): bool
    {
        return preg_match('/^[A-Z0-9-]{6,64}\z/', $code) === 1;
    }

    public static function generateCertificateCode(string $eventDate = ''): string
    {
        $year = (new DateTimeImmutable())->format('Y');

        if ($eventDate !== '') {
            try {
                $validDate = self::validateDate($eventDate);
                $year = substr($validDate, 0, 4);
            } catch (InvalidArgumentException) {
                $year = (new DateTimeImmutable())->format('Y');
            }
        }

        $randomHex = strtoupper(bin2hex(random_bytes(4)));

        return sprintf('SAK-%s-%s', $year, $randomHex);
    }

    /**
     * @param array<string|int, mixed> $row
     * @return array{
     *     student_id: string,
     *     full_name: string,
     *     email: string,
     *     award_title: string,
     *     event_date: string
     * }
     */
    public static function validateCsvRow(
        array $row,
        string $allowedDomain = self::ALLOWED_DOMAIN,
    ): array {
        $normalizedRow = [];
        foreach ($row as $key => $value) {
            $cleanKey = strtolower(trim((string) preg_replace('/^\xEF\xBB\xBF/', '', (string) $key)));
            $normalizedRow[$cleanKey] = is_scalar($value) ? (string) $value : '';
        }

        $studentId = self::sanitizeText($normalizedRow['student_id'] ?? '', 64);
        if ($studentId === '') {
            throw new InvalidArgumentException('Missing required column value: student_id.');
        }

        $fullName = self::sanitizeText($normalizedRow['full_name'] ?? '', 255);
        if ($fullName === '') {
            throw new InvalidArgumentException('Missing required column value: full_name.');
        }

        $email = self::validateInstitutionalEmail($normalizedRow['email'] ?? '', $allowedDomain);

        $awardTitle = self::sanitizeText($normalizedRow['award_title'] ?? '', 255);
        if ($awardTitle === '') {
            throw new InvalidArgumentException('Missing required column value: award_title.');
        }

        $eventDate = self::validateDate($normalizedRow['event_date'] ?? '');

        return [
            'student_id' => $studentId,
            'full_name' => $fullName,
            'email' => $email,
            'award_title' => $awardTitle,
            'event_date' => $eventDate,
        ];
    }

    public static function escape(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    public static function startSecureSession(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }

        if (headers_sent()) {
            if (!isset($_SESSION) || !is_array($_SESSION)) {
                $_SESSION = [];
            }
            return;
        }

        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');

        session_set_cookie_params([
            'lifetime' => 0,
            'path' => '/',
            'domain' => '',
            'secure' => self::isHttpsRequest(),
            'httponly' => true,
            'samesite' => 'Lax',
        ]);

        session_start();
    }

    public static function csrfToken(): string
    {
        self::startSecureSession();

        $existing = $_SESSION[self::CSRF_SESSION_KEY] ?? null;
        if (is_string($existing) && $existing !== '') {
            return $existing;
        }

        $token = bin2hex(random_bytes(32));
        $_SESSION[self::CSRF_SESSION_KEY] = $token;

        return $token;
    }

    public static function verifyCsrfToken(?string $token): bool
    {
        self::startSecureSession();

        $expected = $_SESSION[self::CSRF_SESSION_KEY] ?? null;
        if ($token === null || $token === '' || !is_string($expected) || $expected === '') {
            return false;
        }

        return hash_equals($expected, $token);
    }

    public static function isAdminAuthenticated(): bool
    {
        self::startSecureSession();

        return isset($_SESSION['admin_authenticated']) && $_SESSION['admin_authenticated'] === true;
    }

    public static function requireAdminAuth(bool $json = false): void
    {
        if (self::isAdminAuthenticated()) {
            return;
        }

        if ($json) {
            self::jsonResponse(false, 'Admin authentication required.', null, 401);
        }

        http_response_code(302);
        header('Location: login.php');
        exit;
    }

    public static function createDownloadToken(
        int $recipientId,
        string $certificateCode,
        string $secret,
        int $ttlSeconds = 900,
    ): string {
        if ($recipientId <= 0) {
            throw new InvalidArgumentException('Recipient ID must be a positive integer.');
        }

        $cleanCode = trim($certificateCode);
        if ($cleanCode === '') {
            throw new InvalidArgumentException('Certificate code cannot be empty.');
        }

        if ($secret === '') {
            throw new InvalidArgumentException('Signing secret cannot be empty.');
        }

        $payload = [
            'recipient_id' => $recipientId,
            'certificate_code' => $cleanCode,
            'exp' => time() + $ttlSeconds,
        ];

        $encodedPayload = self::base64UrlEncode(json_encode($payload, JSON_THROW_ON_ERROR));
        $signature = hash_hmac('sha256', $encodedPayload, $secret, true);
        $encodedSignature = self::base64UrlEncode($signature);

        return $encodedPayload . '.' . $encodedSignature;
    }

    /**
     * @return array{recipient_id: int, certificate_code: string, exp: int}|null
     */
    public static function verifyDownloadToken(string $token, string $secret): ?array
    {
        if ($token === '' || $secret === '') {
            return null;
        }

        $segments = explode('.', $token);
        if (count($segments) !== 2 || $segments[0] === '' || $segments[1] === '') {
            return null;
        }

        [$encodedPayload, $providedSignature] = $segments;
        $expectedSignature = self::base64UrlEncode(
            hash_hmac('sha256', $encodedPayload, $secret, true)
        );

        if (!hash_equals($expectedSignature, $providedSignature)) {
            return null;
        }

        $decodedJson = self::base64UrlDecode($encodedPayload);
        if ($decodedJson === null) {
            return null;
        }

        try {
            $payload = json_decode($decodedJson, true, 16, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return null;
        }

        if (!is_array($payload)) {
            return null;
        }

        $recipientId = $payload['recipient_id'] ?? null;
        $certificateCode = $payload['certificate_code'] ?? null;
        $exp = $payload['exp'] ?? null;

        if (
            !is_int($recipientId)
            || $recipientId <= 0
            || !is_string($certificateCode)
            || $certificateCode === ''
            || !is_int($exp)
            || $exp < time()
        ) {
            return null;
        }

        return [
            'recipient_id' => $recipientId,
            'certificate_code' => $certificateCode,
            'exp' => $exp,
        ];
    }

    public static function getClientIp(): string
    {
        $rawIp = isset($_SERVER['REMOTE_ADDR']) && is_string($_SERVER['REMOTE_ADDR'])
            ? trim($_SERVER['REMOTE_ADDR'])
            : '127.0.0.1';

        $validated = filter_var($rawIp, FILTER_VALIDATE_IP);

        return $validated === false ? '0.0.0.0' : $validated;
    }

    public static function jsonResponse(
        bool $success,
        string $message,
        mixed $data = null,
        int $statusCode = 200,
    ): never {
        http_response_code($statusCode);
        header('Content-Type: application/json; charset=utf-8');
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: no-store, max-age=0');

        echo json_encode(
            [
                'success' => $success,
                'message' => $message,
                'data' => $data,
            ],
            JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR
        );

        exit;
    }

    /**
     * @return array<string, mixed>
     */
    public static function readJsonBody(): array
    {
        $rawBody = file_get_contents('php://input');
        if (is_string($rawBody) && trim($rawBody) !== '') {
            try {
                $decoded = json_decode($rawBody, true, 32, JSON_THROW_ON_ERROR);
                if (is_array($decoded)) {
                    return $decoded;
                }
            } catch (JsonException) {
                // Fall through to $_POST when body is not JSON.
            }
        }

        return is_array($_POST) && $_POST !== [] ? $_POST : [];
    }

    private static function isHttpsRequest(): bool
    {
        if (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off') {
            return true;
        }

        if (isset($_SERVER['SERVER_PORT']) && (int) $_SERVER['SERVER_PORT'] === 443) {
            return true;
        }

        return isset($_SERVER['HTTP_X_FORWARDED_PROTO'])
            && strtolower((string) $_SERVER['HTTP_X_FORWARDED_PROTO']) === 'https';
    }

    private static function base64UrlEncode(string $binary): string
    {
        return rtrim(strtr(base64_encode($binary), '+/', '-_'), '=');
    }

    private static function base64UrlDecode(string $encoded): ?string
    {
        $remainder = strlen($encoded) % 4;
        $padded = $remainder === 0 ? $encoded : $encoded . str_repeat('=', 4 - $remainder);
        $decoded = base64_decode(strtr($padded, '-_', '+/'), true);

        return $decoded === false ? null : $decoded;
    }
}
