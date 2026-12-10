<?php

declare(strict_types=1);

namespace Tests;

use App\Config;
use App\Mailer;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class MailerTest extends TestCase
{
    public function testSendCertificateThrowsRuntimeExceptionWhenPdfPathMissing(): void
    {
        $secretPassword = 'SuperSecretSmtpPassword!987654';
        $config = Config::fromArray([
            'SMTP_HOST' => '127.0.0.1',
            'SMTP_PORT' => '1025',
            'SMTP_ENCRYPTION' => 'none',
            'SMTP_USERNAME' => 'certificates@sac.edu.ph',
            'SMTP_PASSWORD' => $secretPassword,
            'SMTP_FROM_EMAIL' => 'certificates@sac.edu.ph',
            'SMTP_FROM_NAME' => 'SAC Certificates',
        ], dirname(__DIR__));

        $mailer = new Mailer($config);
        $missingPath = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'generated' . DIRECTORY_SEPARATOR . 'nonexistent-file-12345.pdf';

        try {
            $mailer->sendCertificate(
                'estrabojhon@sac.edu.ph',
                'Ma. Peñalosa Niño',
                'Certificate of Academic Excellence',
                'SAC-2026-TEST0001',
                $missingPath,
                'https://certs.sac.edu.ph/verify.php?code=SAC-2026-TEST0001'
            );
            self::fail('Expected RuntimeException when PDF attachment path does not exist.');
        } catch (RuntimeException $e) {
            self::assertNotSame('', $e->getMessage());
            self::assertStringNotContainsString($secretPassword, $e->getMessage());
        }
    }

    public function testSendOtpFailsCleanlyWithoutLeakingSecretsWhenSmtpUnreachable(): void
    {
        $secretPassword = 'TopSecretAppPassword!XYZ123';
        $config = Config::fromArray([
            'SMTP_HOST' => '127.0.0.1',
            'SMTP_PORT' => '1',
            'SMTP_ENCRYPTION' => 'none',
            'SMTP_USERNAME' => 'certificates@sac.edu.ph',
            'SMTP_PASSWORD' => $secretPassword,
            'SMTP_FROM_EMAIL' => 'certificates@sac.edu.ph',
            'SMTP_FROM_NAME' => 'SAC Certificates',
        ], dirname(__DIR__));

        $mailer = new Mailer($config);

        try {
            $mailer->sendOtp('estrabojhon@sac.edu.ph', 'Juan Dela Cruz', '123456', 10);
            self::fail('Expected RuntimeException when SMTP server is unreachable.');
        } catch (RuntimeException $e) {
            self::assertNotSame('', $e->getMessage());
            self::assertStringNotContainsString($secretPassword, $e->getMessage());
        }
    }

    public function testMissingSmtpHostAndInvalidEncryptionThrowCleanRuntimeException(): void
    {
        $secretPassword = 'AnotherSecretPassword!456';

        $noHostMailer = new Mailer(Config::fromArray([
            'SMTP_HOST' => '',
            'SMTP_PASSWORD' => $secretPassword,
            'SMTP_FROM_EMAIL' => 'certificates@sac.edu.ph',
        ], dirname(__DIR__)));

        try {
            $noHostMailer->sendOtp('estrabojhon@sac.edu.ph', 'Juan Dela Cruz', '123456', 10);
            self::fail('Expected RuntimeException when SMTP_HOST is empty.');
        } catch (RuntimeException $e) {
            self::assertStringContainsString('SMTP_HOST', $e->getMessage());
            self::assertStringNotContainsString($secretPassword, $e->getMessage());
        }

        $badEncMailer = new Mailer(Config::fromArray([
            'SMTP_HOST' => 'smtp.sac.edu.ph',
            'SMTP_ENCRYPTION' => 'rot13',
            'SMTP_PASSWORD' => $secretPassword,
            'SMTP_FROM_EMAIL' => 'certificates@sac.edu.ph',
        ], dirname(__DIR__)));

        try {
            $badEncMailer->sendOtp('estrabojhon@sac.edu.ph', 'Juan Dela Cruz', '123456', 10);
            self::fail('Expected RuntimeException when SMTP_ENCRYPTION is invalid.');
        } catch (RuntimeException $e) {
            self::assertStringContainsString('SMTP_ENCRYPTION', $e->getMessage());
            self::assertStringNotContainsString($secretPassword, $e->getMessage());
        }
    }
}
