<?php

declare(strict_types=1);

namespace Tests;

use App\Validator;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class ValidatorTest extends TestCase
{
    public function testInstitutionalEmailAcceptsValidSakAddresses(): void
    {
        $validEmails = [
            'juan.delacruz@sak.edu.ph' => 'juan.delacruz@sak.edu.ph',
            '  MARIA.SANTOS@SAK.EDU.PH  ' => 'maria.santos@sak.edu.ph',
            'Student_01+cert@Sak.Edu.Ph' => 'student_01+cert@sak.edu.ph',
            'a-b.c@sak.edu.ph' => 'a-b.c@sak.edu.ph',
        ];

        foreach ($validEmails as $input => $expected) {
            self::assertTrue(
                Validator::isValidInstitutionalEmail($input),
                "Expected valid institutional email: {$input}"
            );
            self::assertSame($expected, Validator::validateInstitutionalEmail($input));
        }
    }

    public function testInstitutionalEmailRejectsExternalAndMalformedAddresses(): void
    {
        $invalidEmails = [
            'student@gmail.com',
            'student@yahoo.com',
            'student@sub.sak.edu.ph',
            'student@notsak.edu.ph',
            'student@sak.edu.ph.evil.com',
            'student@sak.edu',
            '@sak.edu.ph',
            'student@',
            'not-an-email',
            'student@@sak.edu.ph',
            'student name@sak.edu.ph',
            '',
            '   ',
        ];

        foreach ($invalidEmails as $input) {
            self::assertFalse(
                Validator::isValidInstitutionalEmail($input),
                "Expected invalid institutional email: {$input}"
            );

            try {
                Validator::validateInstitutionalEmail($input);
                self::fail("Expected InvalidArgumentException for: {$input}");
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function testNormalizeEmailTrimsAndLowercases(): void
    {
        self::assertSame(
            'registrar@sak.edu.ph',
            Validator::normalizeEmail(" \tReGiStRaR@SAK.EDU.PH\n ")
        );
    }

    public function testOtpValidationAcceptsExactlySixDigits(): void
    {
        self::assertTrue(Validator::isValidOtp('000000'));
        self::assertTrue(Validator::isValidOtp('123456'));
        self::assertTrue(Validator::isValidOtp('999999'));

        $invalidOtps = ['', '12345', '1234567', '12345a', 'abcdef', ' 123456', '123456 ', "123456\n"];
        foreach ($invalidOtps as $otp) {
            self::assertFalse(Validator::isValidOtp($otp), "Expected invalid OTP: {$otp}");
        }
    }

    public function testValidateDateEnforcesStrictIsoCalendarDate(): void
    {
        self::assertSame('2026-12-10', Validator::validateDate('2026-12-10'));
        self::assertSame('2024-02-29', Validator::validateDate(' 2024-02-29 '));

        $invalidDates = ['2026-02-29', '2026-02-30', '2026-13-01', '12/10/2026', '2026-1-5', '', 'not-a-date'];
        foreach ($invalidDates as $date) {
            try {
                Validator::validateDate($date);
                self::fail("Expected InvalidArgumentException for date: {$date}");
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function testValidateCsvRowAcceptsValidRowAndNormalizesFields(): void
    {
        $row = [
            'student_id' => ' 2026-00142 ',
            'full_name' => '  Ma. Peñalosa Niño-Dela Cruz  ',
            'email' => '  MA.PENALOSA@SAK.EDU.PH ',
            'award_title' => '  Certificate of Academic Excellence  ',
            'event_date' => '2026-12-10',
        ];

        $validated = Validator::validateCsvRow($row);

        self::assertSame('2026-00142', $validated['student_id']);
        self::assertSame('Ma. Peñalosa Niño-Dela Cruz', $validated['full_name']);
        self::assertSame('ma.penalosa@sak.edu.ph', $validated['email']);
        self::assertSame('Certificate of Academic Excellence', $validated['award_title']);
        self::assertSame('2026-12-10', $validated['event_date']);
    }

    public function testValidateCsvRowRejectsInvalidEmailMissingFieldsOrBadDate(): void
    {
        $baseRow = [
            'student_id' => '2026-00142',
            'full_name' => 'Juan Dela Cruz',
            'email' => 'juan@sak.edu.ph',
            'award_title' => 'Dean Lister Award',
            'event_date' => '2026-05-15',
        ];

        $invalidVariants = [
            array_merge($baseRow, ['email' => 'juan@gmail.com']),
            array_merge($baseRow, ['email' => 'juan@sub.sak.edu.ph']),
            array_merge($baseRow, ['student_id' => '   ']),
            array_merge($baseRow, ['full_name' => '']),
            array_merge($baseRow, ['award_title' => '']),
            array_merge($baseRow, ['event_date' => '05/15/2026']),
            array_diff_key($baseRow, ['email' => true]),
        ];

        foreach ($invalidVariants as $idx => $variant) {
            try {
                Validator::validateCsvRow($variant);
                self::fail("Expected InvalidArgumentException for CSV variant #{$idx}");
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function testCertificateCodeGenerationAndValidation(): void
    {
        $code1 = Validator::generateCertificateCode('2026-12-10');
        $code2 = Validator::generateCertificateCode('2026-12-10');
        $codeDefault = Validator::generateCertificateCode('');

        self::assertMatchesRegularExpression('/^SAK-2026-[0-9A-F]{8}$/', $code1);
        self::assertMatchesRegularExpression('/^SAK-2026-[0-9A-F]{8}$/', $code2);
        self::assertNotSame($code1, $code2);
        self::assertMatchesRegularExpression('/^SAK-' . date('Y') . '-[0-9A-F]{8}$/', $codeDefault);

        self::assertTrue(Validator::isValidCertificateCode($code1));
        self::assertTrue(Validator::isValidCertificateCode('SAK-2026-SAMPLE01'));

        self::assertFalse(Validator::isValidCertificateCode('short'));
        self::assertFalse(Validator::isValidCertificateCode('sak-2026-lowercase'));
        self::assertFalse(Validator::isValidCertificateCode('../etc/passwd'));
        self::assertFalse(Validator::isValidCertificateCode("SAK-2026-ABCDEF12\n"));
        self::assertFalse(Validator::isValidCertificateCode("SAK-2026-1234' OR 1=1--"));
        self::assertFalse(Validator::isValidCertificateCode(str_repeat('A', 65)));
    }

    public function testDownloadTokenSigningVerificationExpiryAndTamperResistance(): void
    {
        $secret = str_repeat('a1b2c3d4', 8);
        $token = Validator::createDownloadToken(42, 'SAK-2026-ABCD1234', $secret, 900);

        $decoded = Validator::verifyDownloadToken($token, $secret);
        self::assertIsArray($decoded);
        self::assertSame(42, $decoded['recipient_id']);
        self::assertSame('SAK-2026-ABCD1234', $decoded['certificate_code']);
        self::assertGreaterThanOrEqual(time(), $decoded['exp']);

        // Wrong secret
        self::assertNull(Validator::verifyDownloadToken($token, 'wrong-secret'));

        // Tampered payload
        $parts = explode('.', $token);
        self::assertCount(2, $parts);
        $tamperedPayload = rtrim(strtr(base64_encode('{"recipient_id":999,"certificate_code":"SAK-2026-ABCD1234","exp":' . (time() + 900) . '}'), '+/', '-_'), '=');
        self::assertNull(Validator::verifyDownloadToken($tamperedPayload . '.' . $parts[1], $secret));

        // Tampered signature
        $tamperedSig = $parts[1] === '' ? 'x' : substr($parts[1], 0, -1) . ($parts[1][-1] === 'A' ? 'B' : 'A');
        self::assertNull(Validator::verifyDownloadToken($parts[0] . '.' . $tamperedSig, $secret));

        // Malformed token
        self::assertNull(Validator::verifyDownloadToken('not-a-valid-token', $secret));
        self::assertNull(Validator::verifyDownloadToken('', $secret));

        // Expired token
        $expiredToken = Validator::createDownloadToken(42, 'SAK-2026-ABCD1234', $secret, -10);
        self::assertNull(Validator::verifyDownloadToken($expiredToken, $secret));
    }

    public function testCsrfTokenGenerationAndVerification(): void
    {
        if (session_status() === PHP_SESSION_NONE && !headers_sent()) {
            @session_start();
        }
        $_SESSION = [];

        $token = Validator::csrfToken();
        self::assertNotSame('', $token);
        self::assertGreaterThanOrEqual(32, strlen($token));
        self::assertSame($token, Validator::csrfToken());

        self::assertTrue(Validator::verifyCsrfToken($token));
        self::assertFalse(Validator::verifyCsrfToken('invalid-token'));
        self::assertFalse(Validator::verifyCsrfToken(''));
        self::assertFalse(Validator::verifyCsrfToken(null));
    }

    public function testEscapePreventsXssWhilePreservingUtf8(): void
    {
        $payload = '<script>alert("xss" & \'1\')</script> Ma. Peñalosa Niño';
        $escaped = Validator::escape($payload);

        self::assertStringNotContainsString('<script>', $escaped);
        self::assertStringContainsString('&lt;script&gt;', $escaped);
        self::assertStringContainsString('&quot;xss&quot;', $escaped);
        self::assertStringContainsString('&amp;', $escaped);
        self::assertStringContainsString('Ma. Peñalosa Niño', $escaped);
    }
}
