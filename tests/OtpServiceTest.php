<?php

declare(strict_types=1);

namespace Tests;

use App\Config;
use App\OtpService;
use DateTimeImmutable;
use PDO;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class OtpServiceTest extends TestCase
{
    private PDO $pdo;
    private Config $config;
    private OtpService $service;

    protected function setUp(): void
    {
        parent::setUp();

        $this->pdo = new PDO('sqlite::memory:');
        $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $this->pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);

        $this->pdo->exec(
            'CREATE TABLE otp_verifications (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                email TEXT NOT NULL,
                otp_hash TEXT NOT NULL,
                attempts INTEGER NOT NULL DEFAULT 0,
                expires_at TEXT NOT NULL,
                used_at TEXT NULL DEFAULT NULL,
                created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
            )'
        );

        $this->config = Config::fromArray([
            'OTP_EXPIRY_MINUTES' => '10',
            'OTP_MAX_REQUESTS_WINDOW' => '3',
            'OTP_RATE_WINDOW_MINUTES' => '15',
            'OTP_MAX_VERIFY_ATTEMPTS' => '5',
        ], dirname(__DIR__));

        $this->service = new OtpService($this->pdo, $this->config);
    }

    public function testIssueOtpGeneratesHashedSixDigitCodeAndDoesNotStorePlaintext(): void
    {
        $issued = $this->service->issueOtp('Juan.DelaCruz@SAK.EDU.PH');

        self::assertMatchesRegularExpression('/^\d{6}$/', $issued['otp']);
        self::assertSame(10, $issued['expires_in_minutes']);
        self::assertNotEmpty($issued['expires_at']);

        $row = $this->pdo->query('SELECT * FROM otp_verifications LIMIT 1')->fetch();
        self::assertIsArray($row);
        self::assertSame('juan.delacruz@sak.edu.ph', $row['email']);
        self::assertNotSame($issued['otp'], $row['otp_hash']);
        self::assertTrue(password_verify($issued['otp'], (string) $row['otp_hash']));
        self::assertNull($row['used_at']);
        self::assertSame(0, (int) $row['attempts']);
    }

    public function testVerifyOtpSucceedsOnceAndPreventsReplay(): void
    {
        $issued = $this->service->issueOtp('student@sak.edu.ph');

        $first = $this->service->verifyOtp('STUDENT@SAK.EDU.PH', $issued['otp']);
        self::assertTrue($first['valid']);
        self::assertSame('ok', $first['reason']);

        $usedAt = $this->pdo->query('SELECT used_at FROM otp_verifications LIMIT 1')->fetchColumn();
        self::assertNotNull($usedAt);
        self::assertNotSame('', (string) $usedAt);

        // Replay must fail
        $replay = $this->service->verifyOtp('student@sak.edu.ph', $issued['otp']);
        self::assertFalse($replay['valid']);
    }

    public function testMaxFiveFailedAttemptsInvalidatesOtp(): void
    {
        $issued = $this->service->issueOtp('attempts@sak.edu.ph');
        $wrongOtp = $issued['otp'] === '000000' ? '999999' : '000000';

        for ($attempt = 1; $attempt <= 4; $attempt++) {
            $res = $this->service->verifyOtp('attempts@sak.edu.ph', $wrongOtp);
            self::assertFalse($res['valid']);
            self::assertSame(5 - $attempt, $res['remaining_attempts']);
        }

        // 5th failed attempt invalidates OTP
        $fifth = $this->service->verifyOtp('attempts@sak.edu.ph', $wrongOtp);
        self::assertFalse($fifth['valid']);
        self::assertSame(0, $fifth['remaining_attempts']);

        $row = $this->pdo->query('SELECT attempts, used_at FROM otp_verifications LIMIT 1')->fetch();
        self::assertSame(5, (int) $row['attempts']);
        self::assertNotNull($row['used_at']);

        // Even the real OTP is now rejected
        $afterLockout = $this->service->verifyOtp('attempts@sak.edu.ph', $issued['otp']);
        self::assertFalse($afterLockout['valid']);
    }

    public function testRateLimitEnforcesMaxThreeRequestsWithinFifteenMinutes(): void
    {
        $email = 'ratelimit@sak.edu.ph';

        $otp1 = $this->service->issueOtp($email);
        $otp2 = $this->service->issueOtp($email);
        $otp3 = $this->service->issueOtp($email);

        self::assertSame(3, $this->service->getRecentRequestCount($email));

        // Previous OTPs should have been superseded
        $oldCheck = $this->service->verifyOtp($email, $otp1['otp']);
        if ($otp1['otp'] !== $otp3['otp']) {
            self::assertFalse($oldCheck['valid']);
        }

        // 4th request must throw RuntimeException with code 429
        try {
            $this->service->issueOtp($email);
            self::fail('Expected RuntimeException with code 429 on 4th OTP request within window.');
        } catch (RuntimeException $e) {
            self::assertSame(429, $e->getCode());
        }

        // Different email is unaffected
        $other = $this->service->issueOtp('other@sak.edu.ph');
        self::assertMatchesRegularExpression('/^\d{6}$/', $other['otp']);
    }

    public function testExpiredOtpIsRejected(): void
    {
        $issued = $this->service->issueOtp('expired@sak.edu.ph');
        $past = (new DateTimeImmutable('-5 minutes'))->format('Y-m-d H:i:s');

        $stmt = $this->pdo->prepare('UPDATE otp_verifications SET expires_at = :past');
        $stmt->execute([':past' => $past]);

        $result = $this->service->verifyOtp('expired@sak.edu.ph', $issued['otp']);
        self::assertFalse($result['valid']);
    }
}
