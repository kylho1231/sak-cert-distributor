<?php

declare(strict_types=1);

namespace App;

use DateTimeImmutable;
use PDO;
use RuntimeException;
use Throwable;

final class OtpService
{
    private const DEFAULT_EXPIRY_MINUTES = 10;
    private const DEFAULT_MAX_REQUESTS_WINDOW = 3;
    private const DEFAULT_RATE_WINDOW_MINUTES = 15;
    private const DEFAULT_MAX_VERIFY_ATTEMPTS = 5;

    public function __construct(
        private readonly PDO $pdo,
        private readonly Config $config,
    ) {
    }

    public function getRecentRequestCount(string $email): int
    {
        $normalizedEmail = Validator::normalizeEmail($email);
        $windowMinutes = max(1, $this->config->getInt('OTP_RATE_WINDOW_MINUTES', self::DEFAULT_RATE_WINDOW_MINUTES));
        $windowStart = (new DateTimeImmutable())
            ->modify(sprintf('-%d minutes', $windowMinutes))
            ->format('Y-m-d H:i:s');

        $statement = $this->pdo->prepare(
            'SELECT COUNT(*)
             FROM otp_verifications
             WHERE email = :email AND created_at >= :window_start'
        );
        $statement->execute([
            ':email' => $normalizedEmail,
            ':window_start' => $windowStart,
        ]);

        return (int) $statement->fetchColumn();
    }

    /**
     * @return array{otp: string, expires_at: string, expires_in_minutes: int}
     */
    public function issueOtp(string $email): array
    {
        $normalizedEmail = Validator::normalizeEmail($email);
        $maxRequests = max(1, $this->config->getInt('OTP_MAX_REQUESTS_WINDOW', self::DEFAULT_MAX_REQUESTS_WINDOW));
        $windowMinutes = max(1, $this->config->getInt('OTP_RATE_WINDOW_MINUTES', self::DEFAULT_RATE_WINDOW_MINUTES));
        $expiryMinutes = max(1, $this->config->getInt('OTP_EXPIRY_MINUTES', self::DEFAULT_EXPIRY_MINUTES));

        if ($this->getRecentRequestCount($normalizedEmail) >= $maxRequests) {
            throw new RuntimeException(
                sprintf(
                    'Too many OTP requests. You may request up to %d verification codes every %d minutes.',
                    $maxRequests,
                    $windowMinutes
                ),
                429
            );
        }

        $otp = sprintf('%06d', random_int(100000, 999999));
        $otpHash = password_hash($otp, PASSWORD_DEFAULT);

        $now = new DateTimeImmutable();
        $nowFormatted = $now->format('Y-m-d H:i:s');
        $expiresAt = $now->modify(sprintf('+%d minutes', $expiryMinutes))->format('Y-m-d H:i:s');

        $startedTransaction = !$this->pdo->inTransaction();
        if ($startedTransaction) {
            $this->pdo->beginTransaction();
        }

        try {
            $invalidate = $this->pdo->prepare(
                'UPDATE otp_verifications
                 SET used_at = :used_at
                 WHERE email = :email AND used_at IS NULL'
            );
            $invalidate->execute([
                ':used_at' => $nowFormatted,
                ':email' => $normalizedEmail,
            ]);

            $insert = $this->pdo->prepare(
                'INSERT INTO otp_verifications (email, otp_hash, attempts, expires_at, used_at, created_at)
                 VALUES (:email, :otp_hash, 0, :expires_at, NULL, :created_at)'
            );
            $insert->execute([
                ':email' => $normalizedEmail,
                ':otp_hash' => $otpHash,
                ':expires_at' => $expiresAt,
                ':created_at' => $nowFormatted,
            ]);

            if ($startedTransaction) {
                $this->pdo->commit();
            }
        } catch (Throwable $exception) {
            if ($startedTransaction && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }

            throw $exception;
        }

        return [
            'otp' => $otp,
            'expires_at' => $expiresAt,
            'expires_in_minutes' => $expiryMinutes,
        ];
    }

    /**
     * @return array{valid: bool, reason: string, remaining_attempts: int}
     */
    public function verifyOtp(string $email, string $otp): array
    {
        $normalizedEmail = Validator::normalizeEmail($email);
        $trimmedOtp = trim($otp);
        $maxAttempts = max(1, $this->config->getInt('OTP_MAX_VERIFY_ATTEMPTS', self::DEFAULT_MAX_VERIFY_ATTEMPTS));
        $now = new DateTimeImmutable();
        $nowFormatted = $now->format('Y-m-d H:i:s');

        $statement = $this->pdo->prepare(
            'SELECT id, otp_hash, attempts, expires_at
             FROM otp_verifications
             WHERE email = :email AND used_at IS NULL
             ORDER BY id DESC
             LIMIT 1'
        );
        $statement->execute([':email' => $normalizedEmail]);
        $record = $statement->fetch(PDO::FETCH_ASSOC);

        if (!is_array($record)) {
            return [
                'valid' => false,
                'reason' => 'No active verification code found. Please request a new code.',
                'remaining_attempts' => 0,
            ];
        }

        $recordId = (int) $record['id'];
        $attempts = (int) $record['attempts'];
        $expiresAt = (string) $record['expires_at'];
        $otpHash = (string) $record['otp_hash'];

        if ($this->isExpired($expiresAt, $now)) {
            $this->markUsed($recordId, $nowFormatted);

            return [
                'valid' => false,
                'reason' => 'Verification code has expired. Please request a new code.',
                'remaining_attempts' => 0,
            ];
        }

        if ($attempts >= $maxAttempts) {
            $this->markUsed($recordId, $nowFormatted);

            return [
                'valid' => false,
                'reason' => 'Maximum verification attempts reached. Please request a new code.',
                'remaining_attempts' => 0,
            ];
        }

        if (Validator::isValidOtp($trimmedOtp) && password_verify($trimmedOtp, $otpHash)) {
            $marked = $this->markUsed($recordId, $nowFormatted);
            if (!$marked) {
                return [
                    'valid' => false,
                    'reason' => 'Verification code has already been used. Please request a new code.',
                    'remaining_attempts' => 0,
                ];
            }

            return [
                'valid' => true,
                'reason' => 'ok',
                'remaining_attempts' => max(0, $maxAttempts - $attempts),
            ];
        }

        $updatedAttempts = $attempts + 1;
        $remainingAttempts = max(0, $maxAttempts - $updatedAttempts);

        if ($updatedAttempts >= $maxAttempts) {
            $lock = $this->pdo->prepare(
                'UPDATE otp_verifications
                 SET attempts = :attempts, used_at = :used_at
                 WHERE id = :id AND used_at IS NULL'
            );
            $lock->execute([
                ':attempts' => $updatedAttempts,
                ':used_at' => $nowFormatted,
                ':id' => $recordId,
            ]);

            return [
                'valid' => false,
                'reason' => 'Maximum verification attempts reached. Please request a new code.',
                'remaining_attempts' => 0,
            ];
        }

        $increment = $this->pdo->prepare(
            'UPDATE otp_verifications
             SET attempts = :attempts
             WHERE id = :id AND used_at IS NULL'
        );
        $increment->execute([
            ':attempts' => $updatedAttempts,
            ':id' => $recordId,
        ]);

        return [
            'valid' => false,
            'reason' => 'Invalid verification code. Please try again.',
            'remaining_attempts' => $remainingAttempts,
        ];
    }

    private function isExpired(string $expiresAt, DateTimeImmutable $now): bool
    {
        try {
            $expiryDate = new DateTimeImmutable($expiresAt);

            return $expiryDate < $now;
        } catch (Throwable) {
            return $expiresAt < $now->format('Y-m-d H:i:s');
        }
    }

    private function markUsed(int $recordId, string $timestamp): bool
    {
        $statement = $this->pdo->prepare(
            'UPDATE otp_verifications
             SET used_at = :used_at
             WHERE id = :id AND used_at IS NULL'
        );
        $statement->execute([
            ':used_at' => $timestamp,
            ':id' => $recordId,
        ]);

        return $statement->rowCount() === 1;
    }
}
