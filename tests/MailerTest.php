<?php

declare(strict_types=1);

namespace Tests;

use App\Config;
use App\Mailer;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class MailerTest extends TestCase
{
    /** @var list<string> */
    private array $tempFiles = [];

    protected function tearDown(): void
    {
        foreach ($this->tempFiles as $file) {
            if (is_file($file)) {
                @unlink($file);
            }
        }
        $this->tempFiles = [];
        parent::tearDown();
    }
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

    public function testSendDirectCertificateValidatesEmailAndPdfMagicHeader(): void
    {
        $overrideSecret = 'OverrideGmailAppPass!2026XYZ';
        $mailer = new Mailer(Config::fromArray([
            'SMTP_HOST' => '127.0.0.1',
            'SMTP_PORT' => '1',
            'SMTP_ENCRYPTION' => 'none',
            'SMTP_FROM_EMAIL' => 'certificates@sac.edu.ph',
        ], dirname(__DIR__)));

        $validPdf = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'templates' . DIRECTORY_SEPARATOR . 'certificate_base.pdf';

        // Reject malformed email
        try {
            $mailer->sendDirectCertificate(
                'not-a-valid-email',
                'Classmate',
                'Career Ready Certificate',
                'Thank you for attending!',
                $validPdf
            );
            self::fail('Expected InvalidArgumentException for malformed recipient email.');
        } catch (InvalidArgumentException) {
            $this->addToAssertionCount(1);
        }

        // Reject fake non-PDF file without leaking SMTP override password
        $fakePdf = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'sak_fake_' . bin2hex(random_bytes(4)) . '.pdf';
        file_put_contents($fakePdf, 'NOT-A-REAL-PDF-FILE');
        $this->tempFiles[] = $fakePdf;

        try {
            $mailer->sendDirectCertificate(
                'classmate@gmail.com',
                'Classmate One',
                'Career Ready Certificate',
                'Thank you for attending!',
                $fakePdf,
                'Career-Ready-Certificate.pdf',
                [
                    'host' => '127.0.0.1',
                    'port' => 1,
                    'encryption' => 'none',
                    'username' => 'sender@gmail.com',
                    'password' => $overrideSecret,
                ]
            );
            self::fail('Expected RuntimeException when file lacks %PDF- magic header.');
        } catch (RuntimeException $e) {
            self::assertNotSame('', $e->getMessage());
            self::assertStringNotContainsString($overrideSecret, $e->getMessage());
        }
    }

    public function testSendDirectCertificateAcceptsGmailAndTestSmtpConnectionRedactsSecrets(): void
    {
        $overrideSecret = 'SuperSecretGmail16CharPass!';
        $mailer = new Mailer(Config::fromArray([
            'SMTP_HOST' => 'smtp.gmail.com',
            'SMTP_PORT' => '587',
            'SMTP_ENCRYPTION' => 'tls',
            'SMTP_FROM_EMAIL' => 'certificates@sac.edu.ph',
        ], dirname(__DIR__)));

        $smtpOverride = [
            'host' => '127.0.0.1',
            'port' => 1,
            'encryption' => 'none',
            'username' => 'organizer@gmail.com',
            'password' => $overrideSecret,
            'from_name' => 'SAC ITE Seminar Committee',
        ];

        $validPdf = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'templates' . DIRECTORY_SEPARATOR . 'certificate_base.pdf';

        // Direct send to Gmail should pass validation and fail cleanly at unreachable SMTP without leaking secret
        try {
            $mailer->sendDirectCertificate(
                'classmate60@gmail.com',
                'Maria Peñalosa',
                'Certificate of Participation — Career Ready Seminar',
                "Thank you for attending our seminar.\n\nHere is your certificate.",
                $validPdf,
                'Certificate-Maria-Penalosa.pdf',
                $smtpOverride
            );
            self::fail('Expected RuntimeException when override SMTP port is unreachable.');
        } catch (RuntimeException $e) {
            self::assertNotSame('', $e->getMessage());
            self::assertStringNotContainsString($overrideSecret, $e->getMessage());
        }

        // testSmtpConnection should also fail cleanly without leaking secret
        try {
            $mailer->testSmtpConnection($smtpOverride);
            self::fail('Expected RuntimeException from testSmtpConnection on unreachable SMTP.');
        } catch (RuntimeException $e) {
            self::assertNotSame('', $e->getMessage());
            self::assertStringNotContainsString($overrideSecret, $e->getMessage());
        }
    }
}
