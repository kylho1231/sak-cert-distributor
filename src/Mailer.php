<?php

declare(strict_types=1);

namespace App;

use InvalidArgumentException;
use PHPMailer\PHPMailer\Exception as PHPMailerException;
use PHPMailer\PHPMailer\PHPMailer;
use RuntimeException;

final class Mailer
{
    public function __construct(
        private readonly Config $config,
    ) {
    }

    public function sendOtp(
        string $toEmail,
        string $recipientName,
        string $otp,
        int $expiryMinutes = 10,
    ): void {
        $cleanEmail = Validator::normalizeEmail($toEmail);
        if ($cleanEmail === '' || filter_var($cleanEmail, FILTER_VALIDATE_EMAIL) === false) {
            throw new InvalidArgumentException('Recipient email address is invalid.');
        }

        $cleanOtp = trim($otp);
        if ($cleanOtp === '') {
            throw new InvalidArgumentException('OTP code cannot be empty.');
        }

        $safeExpiry = max(1, $expiryMinutes);
        $cleanName = Validator::sanitizeText($recipientName, 255);
        if ($cleanName === '') {
            $cleanName = 'Student';
        }

        $appName = $this->config->getString('APP_NAME', 'SAC Academic Certificate Portal');

        try {
            $mail = $this->createMailer();
            $mail->addAddress($cleanEmail, $cleanName);
            $mail->Subject = sprintf('[%s] Your Verification Code: %s', $appName, $cleanOtp);
            $mail->isHTML(true);
            $mail->Body = $this->renderOtpHtml($appName, $cleanName, $cleanOtp, $safeExpiry);
            $mail->AltBody = $this->renderOtpPlainText($appName, $cleanName, $cleanOtp, $safeExpiry);

            $mail->send();
        } catch (PHPMailerException $exception) {
            error_log(sprintf(
                '[Mailer] Failed to send OTP email to %s: %s',
                $cleanEmail,
                $this->scrubErrorMessage($exception->getMessage())
            ));

            throw new RuntimeException(
                'Unable to deliver the verification code email. Please verify SMTP settings or try again shortly.',
                0,
                $exception
            );
        }
    }

    public function sendCertificate(
        string $toEmail,
        string $recipientName,
        string $awardTitle,
        string $certificateCode,
        string $pdfPath,
        string $verifyUrl,
    ): void {
        $cleanEmail = Validator::normalizeEmail($toEmail);
        if ($cleanEmail === '' || filter_var($cleanEmail, FILTER_VALIDATE_EMAIL) === false) {
            throw new InvalidArgumentException('Recipient email address is invalid.');
        }

        if ($pdfPath === '' || !is_file($pdfPath) || !is_readable($pdfPath)) {
            throw new RuntimeException(sprintf(
                'Certificate PDF file does not exist or is not readable: %s',
                $pdfPath
            ));
        }

        $cleanName = Validator::sanitizeText($recipientName, 255);
        if ($cleanName === '') {
            $cleanName = 'Recipient';
        }

        $cleanAward = Validator::sanitizeText($awardTitle, 255);
        if ($cleanAward === '') {
            $cleanAward = 'Academic Certificate';
        }

        $cleanCode = Validator::sanitizeText($certificateCode, 64);
        $safeFilenameCode = preg_replace('/[^A-Za-z0-9_-]/', '', strtoupper($cleanCode)) ?? 'CERTIFICATE';
        if ($safeFilenameCode === '') {
            $safeFilenameCode = 'CERTIFICATE';
        }

        $appName = $this->config->getString('APP_NAME', 'SAC Academic Certificate Portal');

        try {
            $mail = $this->createMailer();
            $mail->addAddress($cleanEmail, $cleanName);
            $mail->Subject = sprintf('Official Certificate: %s (%s)', $cleanAward, $cleanCode);
            $mail->isHTML(true);
            $mail->Body = $this->renderCertificateHtml(
                $appName,
                $cleanName,
                $cleanAward,
                $cleanCode,
                $verifyUrl
            );
            $mail->AltBody = $this->renderCertificatePlainText(
                $appName,
                $cleanName,
                $cleanAward,
                $cleanCode,
                $verifyUrl
            );

            $mail->addAttachment(
                $pdfPath,
                sprintf('SAC-Certificate-%s.pdf', $safeFilenameCode),
                PHPMailer::ENCODING_BASE64,
                'application/pdf'
            );

            $mail->send();
        } catch (PHPMailerException $exception) {
            error_log(sprintf(
                '[Mailer] Failed to send certificate email (%s) to %s: %s',
                $cleanCode,
                $cleanEmail,
                $this->scrubErrorMessage($exception->getMessage())
            ));

            throw new RuntimeException(
                'Unable to deliver the certificate email. Please verify SMTP settings or try again shortly.',
                0,
                $exception
            );
        }
    }

    /**
     * @param array<string, mixed>|null $smtpOverride
     */
    public function testSmtpConnection(?array $smtpOverride = null): void
    {
        $mail = $this->createMailer($smtpOverride);
        $connected = false;

        try {
            $connected = $mail->smtpConnect();
            if (!$connected) {
                $detail = $this->scrubErrorMessage($mail->ErrorInfo, $smtpOverride);
                error_log(sprintf(
                    '[Mailer] SMTP connection test failed for %s:%d: %s',
                    $mail->Host,
                    $mail->Port,
                    $detail !== '' ? $detail : 'Connection refused or authentication failed'
                ));

                throw new RuntimeException($this->buildActionableSmtpError($mail->Host, $mail->Port, $detail));
            }
        } catch (PHPMailerException $exception) {
            $detail = $this->scrubErrorMessage($exception->getMessage(), $smtpOverride);
            error_log(sprintf(
                '[Mailer] SMTP connection test error for %s:%d: %s',
                $mail->Host,
                $mail->Port,
                $detail
            ));

            throw new RuntimeException(
                $this->buildActionableSmtpError($mail->Host, $mail->Port, $detail),
                0,
                $exception
            );
        } finally {
            if ($connected) {
                $mail->smtpClose();
            }
        }
    }

    /**
     * @param array<string, mixed>|null $smtpOverride
     */
    public function sendDirectCertificate(
        string $toEmail,
        string $recipientName,
        string $subject,
        string $customMessage,
        string $pdfPath,
        string $attachmentFilename = 'Career-Ready-Certificate.pdf',
        ?array $smtpOverride = null,
    ): void {
        $cleanEmail = Validator::normalizeEmail($toEmail);
        if ($cleanEmail === '' || filter_var($cleanEmail, FILTER_VALIDATE_EMAIL) === false) {
            throw new InvalidArgumentException('Recipient email address is invalid.');
        }

        $this->assertValidPdfFile($pdfPath);

        $cleanName = Validator::sanitizeText($recipientName, 255);
        if ($cleanName === '') {
            $cleanName = 'Participant';
        }

        $cleanSubject = Validator::sanitizeText($subject, 200);
        if ($cleanSubject === '') {
            $cleanSubject = 'Certificate of Participation — Career Ready Seminar';
        }

        $cleanMessage = $this->sanitizeMultilineMessage($customMessage, 4000);
        if ($cleanMessage === '') {
            $cleanMessage = 'Thank you for attending our seminar, here is your certificate.';
        }

        $safeAttachmentName = $this->sanitizeAttachmentFilename($attachmentFilename);
        $appName = $this->config->getString('APP_NAME', 'SAC Academic Certificate Portal');

        try {
            $mail = $this->createMailer($smtpOverride);
            $mail->addAddress($cleanEmail, $cleanName);
            $mail->Subject = $cleanSubject;
            $mail->isHTML(true);
            $mail->Body = $this->renderDirectCertificateHtml(
                $appName,
                $cleanName,
                $cleanSubject,
                $cleanMessage
            );
            $mail->AltBody = $this->renderDirectCertificatePlainText(
                $appName,
                $cleanName,
                $cleanMessage
            );

            $mail->addAttachment(
                $pdfPath,
                $safeAttachmentName,
                PHPMailer::ENCODING_BASE64,
                'application/pdf'
            );

            $mail->send();
        } catch (PHPMailerException $exception) {
            $detail = $this->scrubErrorMessage($exception->getMessage(), $smtpOverride);
            error_log(sprintf(
                '[Mailer] Failed to send direct certificate email to %s: %s',
                $cleanEmail,
                $detail
            ));

            $host = $this->overrideString($smtpOverride, 'host', $this->config->getString('SMTP_HOST', ''));
            $port = $this->overrideInt($smtpOverride, 'port', $this->config->getInt('SMTP_PORT', 587));

            throw new RuntimeException(
                $this->buildActionableSmtpError($host, $port, $detail),
                0,
                $exception
            );
        }
    }

    /**
     * @param array<string, mixed>|null $smtpOverride
     */
    private function createMailer(?array $smtpOverride = null): PHPMailer
    {
        $host = $this->overrideString($smtpOverride, 'host', $this->config->getString('SMTP_HOST', ''));
        if ($host === '') {
            throw new RuntimeException('SMTP_HOST is not configured.');
        }

        $port = $this->overrideInt($smtpOverride, 'port', $this->config->getInt('SMTP_PORT', 587));
        if ($port < 1 || $port > 65535) {
            throw new RuntimeException('SMTP_PORT must be between 1 and 65535.');
        }

        $encryption = strtolower($this->overrideString(
            $smtpOverride,
            'encryption',
            $this->config->getString('SMTP_ENCRYPTION', 'tls')
        ));

        $overrideUsername = $this->overrideString($smtpOverride, 'username', '');
        $username = $overrideUsername !== ''
            ? $overrideUsername
            : $this->config->getString('SMTP_USERNAME', '');

        $overridePassword = $this->overrideString($smtpOverride, 'password', '');
        $password = $overridePassword !== ''
            ? $overridePassword
            : $this->config->getString('SMTP_PASSWORD', '');

        $overrideFromEmail = $this->overrideString($smtpOverride, 'from_email', '');
        if ($overrideFromEmail !== '') {
            $fromEmail = $overrideFromEmail;
        } elseif ($overrideUsername !== '' && filter_var($overrideUsername, FILTER_VALIDATE_EMAIL) !== false) {
            $fromEmail = $overrideUsername;
        } else {
            $fromEmail = $this->config->getString('SMTP_FROM_EMAIL', $username);
        }

        $fromName = $this->overrideString(
            $smtpOverride,
            'from_name',
            $this->config->getString('SMTP_FROM_NAME', 'SAC Registrar & Certificates Office')
        );

        if ($fromEmail === '' || filter_var($fromEmail, FILTER_VALIDATE_EMAIL) === false) {
            throw new RuntimeException('SMTP_FROM_EMAIL must be configured with a valid email address.');
        }

        $mail = new PHPMailer(true);
        $mail->isSMTP();
        $mail->Host = $host;
        $mail->Port = $port;
        $mail->CharSet = PHPMailer::CHARSET_UTF8;
        $mail->Encoding = PHPMailer::ENCODING_BASE64;
        $mail->Timeout = max(5, $this->config->getInt('SMTP_TIMEOUT', 20));

        if ($username !== '' || $password !== '') {
            $mail->SMTPAuth = true;
            $mail->Username = $username;
            $mail->Password = $password;
        } else {
            $mail->SMTPAuth = false;
        }

        match ($encryption) {
            'tls', 'starttls' => (static function (PHPMailer $mailer): void {
                $mailer->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
                $mailer->SMTPAutoTLS = true;
            })($mail),
            'ssl', 'smtps' => (static function (PHPMailer $mailer): void {
                $mailer->SMTPSecure = PHPMailer::ENCRYPTION_SMTPS;
                $mailer->SMTPAutoTLS = false;
            })($mail),
            'none', '' => (static function (PHPMailer $mailer): void {
                $mailer->SMTPSecure = '';
                $mailer->SMTPAutoTLS = false;
            })($mail),
            default => throw new RuntimeException(
                'Invalid SMTP_ENCRYPTION value configured. Expected tls, ssl, or none.'
            ),
        };

        $mail->setFrom($fromEmail, $fromName);

        return $mail;
    }

    private function assertValidPdfFile(string $pdfPath): void
    {
        if ($pdfPath === '' || !is_file($pdfPath) || !is_readable($pdfPath)) {
            throw new RuntimeException(sprintf(
                'Certificate PDF file does not exist or is not readable: %s',
                $pdfPath
            ));
        }

        $fileSize = filesize($pdfPath);
        if ($fileSize === false || $fileSize <= 0) {
            throw new RuntimeException('Certificate PDF file is empty.');
        }

        $header = @file_get_contents($pdfPath, false, null, 0, 5);
        if ($header !== '%PDF-') {
            throw new RuntimeException('Attachment is not a valid PDF file (missing %PDF- signature).');
        }
    }

    /**
     * @param array<string, mixed>|null $override
     */
    private function overrideString(?array $override, string $key, string $default): string
    {
        if ($override === null || !array_key_exists($key, $override) || !is_scalar($override[$key])) {
            return $default;
        }

        $trimmed = trim((string) $override[$key]);

        return $trimmed === '' ? $default : $trimmed;
    }

    /**
     * @param array<string, mixed>|null $override
     */
    private function overrideInt(?array $override, string $key, int $default): int
    {
        if ($override === null || !array_key_exists($key, $override)) {
            return $default;
        }

        $raw = is_scalar($override[$key]) ? trim((string) $override[$key]) : '';
        if ($raw === '') {
            return $default;
        }

        $parsed = filter_var($raw, FILTER_VALIDATE_INT);

        return $parsed === false ? $default : $parsed;
    }

    private function sanitizeMultilineMessage(string $message, int $maxLength): string
    {
        $normalized = str_replace(["\r\n", "\r"], "\n", $message);
        $withoutControls = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', $normalized) ?? '';
        $trimmed = trim($withoutControls);

        if ($maxLength <= 0) {
            return '';
        }

        return mb_substr($trimmed, 0, $maxLength, 'UTF-8');
    }

    private function sanitizeAttachmentFilename(string $filename): string
    {
        $base = basename(str_replace('\\', '/', trim($filename)));
        $cleaned = preg_replace('/[^A-Za-z0-9._ -]/', '', $base) ?? '';
        $cleaned = trim($cleaned, " .");

        if ($cleaned === '' || strtolower($cleaned) === '.pdf') {
            return 'Career-Ready-Certificate.pdf';
        }

        if (!str_ends_with(strtolower($cleaned), '.pdf')) {
            $cleaned .= '.pdf';
        }

        return $cleaned;
    }

    /**
     * @param array<string, mixed>|null $smtpOverride
     */
    private function scrubErrorMessage(string $message, ?array $smtpOverride = null): string
    {
        $scrubbed = $message;
        $secrets = array_filter([
            $this->config->getString('SMTP_PASSWORD', ''),
            $this->overrideString($smtpOverride, 'password', ''),
        ], static fn (string $secret): bool => $secret !== '');

        foreach ($secrets as $secret) {
            $scrubbed = str_replace($secret, '[REDACTED]', $scrubbed);
        }

        return $scrubbed;
    }

    private function buildActionableSmtpError(string $host, int $port, string $detail): string
    {
        $lowerDetail = strtolower($detail);
        $isGmail = str_contains(strtolower($host), 'gmail.com');
        $isAuthError = str_contains($lowerDetail, 'authenticate')
            || str_contains($lowerDetail, '535')
            || str_contains($lowerDetail, '534')
            || str_contains($lowerDetail, 'username and password');

        if ($isAuthError || $isGmail) {
            return sprintf(
                'SMTP connection/authentication failed for %s:%d. For Gmail, enable 2-Step Verification and use a 16-character Google App Password (instead of your normal Gmail password) with host smtp.gmail.com, port 587, and TLS.',
                $host !== '' ? $host : 'configured SMTP host',
                $port
            );
        }

        return sprintf(
            'Unable to connect to SMTP server %s:%d. Verify your SMTP host, port, encryption (tls/ssl/none), and credentials (for Gmail, use a 16-character Google App Password).',
            $host !== '' ? $host : 'configured SMTP host',
            $port
        );
    }

    private function renderOtpHtml(
        string $appName,
        string $recipientName,
        string $otp,
        int $expiryMinutes,
    ): string {
        $escapedApp = Validator::escape($appName);
        $escapedName = Validator::escape($recipientName);
        $escapedOtp = Validator::escape($otp);
        $escapedExpiry = Validator::escape((string) $expiryMinutes);

        return <<<HTML
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <title>Verification Code</title>
</head>
<body style="margin:0;padding:24px;background-color:#f1f5f9;font-family:Arial,Helvetica,sans-serif;color:#0f172a;">
  <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="max-width:560px;margin:0 auto;background:#ffffff;border-radius:10px;border:1px solid #e2e8f0;overflow:hidden;">
    <tr>
      <td style="background:#0f294a;padding:22px 28px;border-bottom:3px solid #c9a227;">
        <div style="font-size:18px;font-weight:700;color:#ffffff;letter-spacing:0.3px;">{$escapedApp}</div>
        <div style="font-size:12px;color:#cbd5e1;margin-top:4px;">Institutional Identity Verification</div>
      </td>
    </tr>
    <tr>
      <td style="padding:28px;">
        <p style="margin:0 0 14px;font-size:15px;line-height:1.6;">Dear {$escapedName},</p>
        <p style="margin:0 0 18px;font-size:14px;line-height:1.6;color:#334155;">
          Use the following 6-digit one-time verification code to claim and download your official academic certificate:
        </p>
        <div style="text-align:center;margin:22px 0;padding:18px;background:#f8fafc;border:1px dashed #94a3b8;border-radius:8px;">
          <span style="font-family:'Courier New',Courier,monospace;font-size:32px;font-weight:700;letter-spacing:8px;color:#0f294a;">{$escapedOtp}</span>
        </div>
        <p style="margin:0 0 12px;font-size:13px;line-height:1.6;color:#475569;">
          This code expires in <strong>{$escapedExpiry} minutes</strong> and can only be used once.
        </p>
        <p style="margin:0;font-size:12px;line-height:1.6;color:#64748b;">
          If you did not request this verification code, you may safely ignore this message.
        </p>
      </td>
    </tr>
  </table>
</body>
</html>
HTML;
    }

    private function renderOtpPlainText(
        string $appName,
        string $recipientName,
        string $otp,
        int $expiryMinutes,
    ): string {
        return sprintf(
            "%s\n\nDear %s,\n\nYour 6-digit verification code is: %s\n\nThis code expires in %d minutes and can only be used once.\nIf you did not request this code, please ignore this message.\n",
            $appName,
            $recipientName,
            $otp,
            $expiryMinutes
        );
    }

    private function renderCertificateHtml(
        string $appName,
        string $recipientName,
        string $awardTitle,
        string $certificateCode,
        string $verifyUrl,
    ): string {
        $escapedApp = Validator::escape($appName);
        $escapedName = Validator::escape($recipientName);
        $escapedAward = Validator::escape($awardTitle);
        $escapedCode = Validator::escape($certificateCode);
        $escapedVerifyUrl = Validator::escape($verifyUrl);

        return <<<HTML
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <title>Official Academic Certificate</title>
</head>
<body style="margin:0;padding:24px;background-color:#f1f5f9;font-family:Arial,Helvetica,sans-serif;color:#0f172a;">
  <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="max-width:600px;margin:0 auto;background:#ffffff;border-radius:10px;border:1px solid #e2e8f0;overflow:hidden;">
    <tr>
      <td style="background:#0f294a;padding:24px 28px;border-bottom:3px solid #c9a227;">
        <div style="font-size:18px;font-weight:700;color:#ffffff;letter-spacing:0.3px;">{$escapedApp}</div>
        <div style="font-size:12px;color:#cbd5e1;margin-top:4px;">Official Academic Certificate Issuance</div>
      </td>
    </tr>
    <tr>
      <td style="padding:28px;">
        <p style="margin:0 0 14px;font-size:15px;line-height:1.6;">Dear {$escapedName},</p>
        <p style="margin:0 0 18px;font-size:14px;line-height:1.6;color:#334155;">
          Congratulations! Your official PDF certificate is attached to this email.
        </p>
        <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="background:#f8fafc;border:1px solid #e2e8f0;border-radius:8px;margin-bottom:20px;">
          <tr>
            <td style="padding:14px 18px;font-size:13px;line-height:1.7;color:#334155;">
              <div><strong>Award / Event:</strong> {$escapedAward}</div>
              <div><strong>Certificate ID:</strong> <span style="font-family:'Courier New',Courier,monospace;">{$escapedCode}</span></div>
            </td>
          </tr>
        </table>
        <p style="margin:0 0 18px;font-size:14px;line-height:1.6;color:#334155;">
          Anyone can independently verify the authenticity of your certificate online or by scanning the QR code on the PDF:
        </p>
        <p style="margin:0 0 20px;">
          <a href="{$escapedVerifyUrl}" style="display:inline-block;padding:11px 20px;background:#0f294a;color:#ffffff;text-decoration:none;border-radius:6px;font-size:14px;font-weight:700;">Verify Certificate Online</a>
        </p>
        <p style="margin:0;font-size:12px;line-height:1.6;color:#64748b;word-break:break-all;">
          Verification URL: {$escapedVerifyUrl}
        </p>
      </td>
    </tr>
  </table>
</body>
</html>
HTML;
    }

    private function renderCertificatePlainText(
        string $appName,
        string $recipientName,
        string $awardTitle,
        string $certificateCode,
        string $verifyUrl,
    ): string {
        return sprintf(
            "%s\n\nDear %s,\n\nCongratulations! Your official PDF certificate is attached to this email.\n\nAward / Event: %s\nCertificate ID: %s\nVerification Link: %s\n",
            $appName,
            $recipientName,
            $awardTitle,
            $certificateCode,
            $verifyUrl
        );
    }

    private function renderDirectCertificateHtml(
        string $appName,
        string $recipientName,
        string $subject,
        string $customMessage,
    ): string {
        $escapedApp = Validator::escape($appName);
        $escapedName = Validator::escape($recipientName);
        $escapedSubject = Validator::escape($subject);
        $formattedMessage = nl2br(Validator::escape($customMessage), false);

        return <<<HTML
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <title>{$escapedSubject}</title>
</head>
<body style="margin:0;padding:24px;background-color:#f1f5f9;font-family:Arial,Helvetica,sans-serif;color:#0f172a;">
  <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="max-width:600px;margin:0 auto;background:#ffffff;border-radius:10px;border:1px solid #e2e8f0;overflow:hidden;">
    <tr>
      <td style="background:#1e3a5f;padding:24px 28px;border-bottom:3px solid #a16207;">
        <div style="font-size:18px;font-weight:700;color:#ffffff;letter-spacing:0.3px;">{$escapedApp}</div>
        <div style="font-size:12px;color:#cbd5e1;margin-top:4px;">{$escapedSubject}</div>
      </td>
    </tr>
    <tr>
      <td style="padding:28px;">
        <p style="margin:0 0 16px;font-size:15px;line-height:1.6;">Dear {$escapedName},</p>
        <div style="margin:0 0 20px;font-size:14px;line-height:1.7;color:#334155;">{$formattedMessage}</div>
        <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="background:#f8fafc;border:1px solid #e2e8f0;border-radius:8px;">
          <tr>
            <td style="padding:14px 18px;font-size:13px;line-height:1.6;color:#475569;">
              Your official PDF certificate is attached to this email for your records.
            </td>
          </tr>
        </table>
      </td>
    </tr>
  </table>
</body>
</html>
HTML;
    }

    private function renderDirectCertificatePlainText(
        string $appName,
        string $recipientName,
        string $customMessage,
    ): string {
        return sprintf(
            "%s\n\nDear %s,\n\n%s\n\nYour official PDF certificate is attached to this email.\n",
            $appName,
            $recipientName,
            $customMessage
        );
    }
}
