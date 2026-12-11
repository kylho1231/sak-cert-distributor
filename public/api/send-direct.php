<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/vendor/autoload.php';

use App\CertificateBuilder;
use App\Config;
use App\Mailer;
use App\Validator;

const MAX_PDF_UPLOAD_BYTES = 15_728_640; // 15 MB
const UPLOAD_RETENTION_SECONDS = 7200; // 2 hours
const MAX_BATCH_RECIPIENTS = 100;
const MAX_RECIPIENTS_ERROR = 'A maximum of 100 recipients per send is allowed.';
const DEFAULT_EMAIL_SUBJECT = 'Certificate of Participation — Career Ready Seminar';
const DEFAULT_EMAIL_MESSAGE = "Thank you for attending our seminar on \"Career Ready: Creating Resumes and Application Letters.\"\n\nHere is your official Certificate of Participation. Thank you for being part of the seminar, and we wish you every success ahead!";
const DEFAULT_AWARD_TITLE = 'Career Ready: Creating Resumes and Application Letters.';
const DEFAULT_EVENT_DATE = '2026-08-28';

/**
 * Reads JSON request payload with fallback to form-encoded POST fields.
 *
 * @return array<string, mixed>
 */
function readDirectRequestPayload(): array
{
    $body = Validator::readJsonBody();
    if ($body === [] && $_POST !== []) {
        return $_POST;
    }

    return $body;
}

/**
 * Ensures the direct upload storage directory exists and returns its canonical realpath.
 */
function ensureUploadsDirectory(Config $config): string
{
    $uploadsDir = $config->generatedDir() . DIRECTORY_SEPARATOR . 'uploads';
    if (!is_dir($uploadsDir) && !mkdir($uploadsDir, 0775, true) && !is_dir($uploadsDir)) {
        throw new \RuntimeException('Unable to prepare the PDF upload directory.');
    }

    $resolved = realpath($uploadsDir);
    if ($resolved === false || !is_dir($resolved)) {
        throw new \RuntimeException('Unable to resolve the PDF upload directory.');
    }

    return $resolved;
}

/**
 * Removes uploaded or temporary PDFs older than UPLOAD_RETENTION_SECONDS.
 */
function pruneExpiredUploads(string $uploadsDir): void
{
    $cutoff = time() - UPLOAD_RETENTION_SECONDS;
    $files = glob($uploadsDir . DIRECTORY_SEPARATOR . '*.pdf');

    if (is_array($files)) {
        foreach ($files as $filePath) {
            if (!is_file($filePath)) {
                continue;
            }
            $mtime = @filemtime($filePath);
            if ($mtime !== false && $mtime < $cutoff) {
                @unlink($filePath);
            }
        }
    }

    if (!isset($_SESSION['direct_uploads']) || !is_array($_SESSION['direct_uploads'])) {
        return;
    }

    foreach ($_SESSION['direct_uploads'] as $id => $entry) {
        $createdAt = is_array($entry) ? (int) ($entry['created_at'] ?? 0) : 0;
        $path = is_array($entry) && is_string($entry['path'] ?? null) ? $entry['path'] : '';
        if ($createdAt < $cutoff || $path === '' || !is_file($path)) {
            unset($_SESSION['direct_uploads'][$id]);
        }
    }
}

/**
 * Verifies that a file starts with the canonical '%PDF-' magic header.
 */
function hasPdfMagicHeader(string $filePath): bool
{
    $header = @file_get_contents($filePath, false, null, 0, 5);

    return is_string($header) && $header === '%PDF-';
}

/**
 * Sanitizes multiline email message content while preserving line breaks.
 */
function sanitizeMultilineMessage(string $value, int $maxLength = 4000): string
{
    $normalizedLines = str_replace(["\r\n", "\r"], "\n", $value);
    $clean = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', $normalizedLines) ?? '';
    $trimmed = trim($clean);

    return mb_substr($trimmed, 0, $maxLength, 'UTF-8');
}

/**
 * Sanitizes an original PDF filename for safe attachment headers.
 */
function sanitizePdfAttachmentName(string $originalName, string $fallback = 'Career-Ready-Certificate.pdf'): string
{
    $base = pathinfo(basename($originalName), PATHINFO_FILENAME);
    if (function_exists('iconv')) {
        $translit = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $base);
        if (is_string($translit) && $translit !== '') {
            $base = $translit;
        }
    }

    $slug = preg_replace('/[^A-Za-z0-9._-]+/', '-', $base) ?? '';
    $slug = trim($slug, '.-_');
    if ($slug === '') {
        return $fallback;
    }

    return substr($slug, 0, 100) . '.pdf';
}

/**
 * Builds a clean personalized attachment filename for a stamped recipient PDF.
 */
function buildStampedAttachmentName(string $recipientName): string
{
    $base = $recipientName;
    if (function_exists('iconv')) {
        $translit = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $base);
        if (is_string($translit) && $translit !== '') {
            $base = $translit;
        }
    }

    $slug = preg_replace('/[^A-Za-z0-9]+/', '-', $base) ?? '';
    $slug = trim($slug, '-');
    if ($slug === '') {
        $slug = 'Participant';
    }

    return sprintf('Certificate-%s.pdf', substr($slug, 0, 80));
}

/**
 * Validates and parses optional client-supplied SMTP override settings.
 * Never logs credentials.
 *
 * @return array<string, mixed>|null
 */
function parseSmtpOverride(mixed $rawSmtp): ?array
{
    if ($rawSmtp === null || $rawSmtp === '') {
        return null;
    }

    if (!is_array($rawSmtp)) {
        Validator::jsonResponse(false, 'Invalid SMTP settings payload.', null, 400);
    }

    $override = [];

    if (isset($rawSmtp['host']) && is_string($rawSmtp['host']) && trim($rawSmtp['host']) !== '') {
        $host = trim($rawSmtp['host']);
        if (preg_match('/^[A-Za-z0-9.\-:]{1,255}\z/', $host) !== 1) {
            Validator::jsonResponse(false, 'SMTP host format is invalid.', null, 400);
        }
        $override['host'] = $host;
    }

    if (isset($rawSmtp['port']) && $rawSmtp['port'] !== '' && $rawSmtp['port'] !== null) {
        $port = filter_var($rawSmtp['port'], FILTER_VALIDATE_INT);
        if ($port === false || $port < 1 || $port > 65535) {
            Validator::jsonResponse(false, 'SMTP port must be an integer between 1 and 65535.', null, 400);
        }
        $override['port'] = $port;
    }

    if (isset($rawSmtp['encryption']) && is_string($rawSmtp['encryption']) && trim($rawSmtp['encryption']) !== '') {
        $encryption = strtolower(trim($rawSmtp['encryption']));
        if (!in_array($encryption, ['tls', 'ssl', 'none'], true)) {
            Validator::jsonResponse(false, 'SMTP encryption must be tls, ssl, or none.', null, 400);
        }
        $override['encryption'] = $encryption;
    }

    if (isset($rawSmtp['username']) && is_string($rawSmtp['username']) && trim($rawSmtp['username']) !== '') {
        $username = trim($rawSmtp['username']);
        if (filter_var($username, FILTER_VALIDATE_EMAIL) === false) {
            Validator::jsonResponse(false, 'SMTP username must be a valid email address.', null, 400);
        }
        $override['username'] = $username;
    }

    if (isset($rawSmtp['password']) && is_string($rawSmtp['password']) && $rawSmtp['password'] !== '') {
        $override['password'] = $rawSmtp['password'];
    }

    if (isset($rawSmtp['from_email']) && is_string($rawSmtp['from_email']) && trim($rawSmtp['from_email']) !== '') {
        $fromEmail = trim($rawSmtp['from_email']);
        if (filter_var($fromEmail, FILTER_VALIDATE_EMAIL) === false) {
            Validator::jsonResponse(false, 'SMTP From Email must be a valid email address.', null, 400);
        }
        $override['from_email'] = $fromEmail;
    }

    if (isset($rawSmtp['from_name']) && is_string($rawSmtp['from_name']) && trim($rawSmtp['from_name']) !== '') {
        $override['from_name'] = Validator::sanitizeText($rawSmtp['from_name'], 150);
    }

    return $override === [] ? null : $override;
}

/**
 * Resolves either the default pre-loaded template or a session-owned uploaded PDF with strict realpath checks.
 *
 * @return array{path: string, original_name: string, fpdi_compatible: bool, is_default: bool}
 */
function resolvePdfSource(Config $config, string $uploadId): array
{
    $cleanId = trim($uploadId);
    if ($cleanId === '' || $cleanId === 'default') {
        $templatePath = $config->templatePath();
        if (!is_file($templatePath) || !is_readable($templatePath) || !hasPdfMagicHeader($templatePath)) {
            error_log('[SAC API send-direct] Default certificate template is missing or invalid.');
            Validator::jsonResponse(false, 'Default certificate template is currently unavailable.', null, 500);
        }

        return [
            'path' => $templatePath,
            'original_name' => 'Career-Ready-Certificate.pdf',
            'fpdi_compatible' => true,
            'is_default' => true,
        ];
    }

    if (preg_match('/^[a-f0-9]{32}\z/', $cleanId) !== 1) {
        Validator::jsonResponse(false, 'Uploaded PDF was not found or has expired. Please upload it again.', null, 404);
    }

    $uploads = $_SESSION['direct_uploads'] ?? null;
    if (!is_array($uploads) || !isset($uploads[$cleanId]) || !is_array($uploads[$cleanId])) {
        Validator::jsonResponse(false, 'Uploaded PDF was not found or has expired. Please upload it again.', null, 404);
    }

    $uploadsDir = ensureUploadsDirectory($config);
    $candidatePath = $uploadsDir . DIRECTORY_SEPARATOR . $cleanId . '.pdf';
    $resolvedPath = realpath($candidatePath);

    if ($resolvedPath === false || !is_file($resolvedPath) || !is_readable($resolvedPath)) {
        unset($_SESSION['direct_uploads'][$cleanId]);
        Validator::jsonResponse(false, 'Uploaded PDF has expired. Please upload the file again.', null, 404);
    }

    $prefix = rtrim($uploadsDir, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
    if (!str_starts_with($resolvedPath, $prefix)) {
        error_log('[SAC API send-direct] Blocked path traversal attempt in resolvePdfSource.');
        Validator::jsonResponse(false, 'Access to the requested file is denied.', null, 403);
    }

    if (!hasPdfMagicHeader($resolvedPath)) {
        Validator::jsonResponse(false, 'Stored PDF file failed integrity verification.', null, 400);
    }

    $meta = $uploads[$cleanId];

    return [
        'path' => $resolvedPath,
        'original_name' => is_string($meta['original_name'] ?? null) ? $meta['original_name'] : 'Career-Ready-Certificate.pdf',
        'fpdi_compatible' => (bool) ($meta['fpdi_compatible'] ?? false),
        'is_default' => false,
    ];
}

/**
 * Replaces a saved upload file atomically with a normalized PDF even across different mounts.
 */
function replaceUploadedPdfAtomically(string $normalizedPath, string $savedPath, string $uploadsDir, string $uploadId): void
{
    $siblingTemp = $uploadsDir . DIRECTORY_SEPARATOR . $uploadId . '.norm.tmp';
    try {
        if (!@copy($normalizedPath, $siblingTemp)) {
            throw new \RuntimeException('Failed to stage normalized PDF.');
        }

        if (!@rename($siblingTemp, $savedPath)) {
            throw new \RuntimeException('Failed to replace uploaded PDF with normalized version.');
        }
    } finally {
        if (is_file($siblingTemp)) {
            @unlink($siblingTemp);
        }
        if ($normalizedPath !== $savedPath && is_file($normalizedPath)) {
            @unlink($normalizedPath);
        }
    }
}

/**
 * Streams raw PDF bytes or an on-disk PDF file inline with strict security headers.
 */
function streamInlinePdf(?string $pdfBytes, ?string $filePath, string $filename = 'Career-Ready-Preview.pdf'): never
{
    while (ob_get_level() > 0) {
        ob_end_clean();
    }

    $safeFilename = sanitizePdfAttachmentName($filename, 'Career-Ready-Preview.pdf');
    http_response_code(200);
    header('Content-Type: application/pdf');
    header(sprintf('Content-Disposition: inline; filename="%s"', $safeFilename));
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: private, no-store, max-age=0');
    header('Pragma: no-cache');

    if ($pdfBytes !== null) {
        header('Content-Length: ' . strlen($pdfBytes));
        echo $pdfBytes;
        exit;
    }

    if ($filePath !== null) {
        $size = filesize($filePath);
        if ($size !== false) {
            header('Content-Length: ' . $size);
        }
        readfile($filePath);
        exit;
    }

    exit;
}

/**
 * Parses an optional name_y coordinate override within valid page bounds (0..300 mm).
 *
 * @return array<string, mixed>
 */
function buildLayoutOverridesFromInput(mixed $rawNameY): array
{
    if ($rawNameY === null || (is_string($rawNameY) && trim($rawNameY) === '')) {
        return [];
    }

    $parsed = filter_var($rawNameY, FILTER_VALIDATE_FLOAT);
    if ($parsed === false || $parsed < 0.0 || $parsed > 300.0) {
        Validator::jsonResponse(false, 'name_y must be a number between 0 and 300 mm.', null, 400);
    }

    return ['name_y' => (float) $parsed];
}

/**
 * Handles GET action 'preview_pdf': streams either raw direct PDF or live stamped preview PDF.
 */
function handlePreviewPdf(Config $config): never
{
    $uploadId = isset($_GET['upload_id']) && is_string($_GET['upload_id']) ? trim($_GET['upload_id']) : 'default';
    $mode = isset($_GET['mode']) && is_string($_GET['mode']) ? strtolower(trim($_GET['mode'])) : 'stamp';
    if ($mode === '') {
        $mode = 'stamp';
    }

    if ($mode !== 'direct' && $mode !== 'stamp') {
        Validator::jsonResponse(false, 'Invalid preview mode. Use direct or stamp.', null, 400);
    }

    $source = resolvePdfSource($config, $uploadId);

    if ($mode === 'direct') {
        streamInlinePdf(null, $source['path'], $source['original_name']);
    }

    if (!$source['fpdi_compatible']) {
        Validator::jsonResponse(
            false,
            'This PDF cannot be stamped directly. Switch to Direct Attach Mode or export the PDF as version 1.4.',
            null,
            400
        );
    }

    $sampleName = isset($_GET['sample_name']) && is_string($_GET['sample_name'])
        ? Validator::sanitizeText($_GET['sample_name'], 255)
        : '';
    if ($sampleName === '') {
        $sampleName = 'Jhon Estrabo';
    }

    $includeQr = filter_var($_GET['include_qr'] ?? false, FILTER_VALIDATE_BOOLEAN);
    $overrides = buildLayoutOverridesFromInput($_GET['name_y'] ?? null);

    try {
        $builder = new CertificateBuilder($config);
        $pdfBytes = $builder->renderForCustomTemplate(
            $source['path'],
            [
                'full_name' => $sampleName,
                'award_title' => DEFAULT_AWARD_TITLE,
                'event_date' => DEFAULT_EVENT_DATE,
                'certificate_code' => 'SAC-2026-PREVIEW',
            ],
            $overrides,
            $includeQr
        );
    } catch (\RuntimeException $e) {
        Validator::jsonResponse(false, $e->getMessage(), null, 400);
    }

    streamInlinePdf($pdfBytes, null, 'Career-Ready-Preview.pdf');
}

/**
 * Handles POST action 'upload_pdf': validates, stores, and optionally FPDI-normalizes an uploaded PDF.
 */
function handleUploadPdf(Config $config): never
{
    if (!isset($_FILES['pdf_file']) || !is_array($_FILES['pdf_file'])) {
        Validator::jsonResponse(false, 'No PDF file was uploaded.', null, 400);
    }

    $file = $_FILES['pdf_file'];
    $uploadError = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);

    if ($uploadError !== UPLOAD_ERR_OK) {
        $message = match ($uploadError) {
            UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'PDF file exceeds the maximum allowed upload size (15 MB).',
            UPLOAD_ERR_PARTIAL => 'PDF file was only partially uploaded. Please try again.',
            UPLOAD_ERR_NO_FILE => 'Please choose a PDF file to upload.',
            default => 'File upload failed due to a server error.',
        };
        Validator::jsonResponse(false, $message, null, 400);
    }

    $fileSize = (int) ($file['size'] ?? 0);
    if ($fileSize <= 0) {
        Validator::jsonResponse(false, 'The uploaded PDF file is empty.', null, 400);
    }

    if ($fileSize > MAX_PDF_UPLOAD_BYTES) {
        Validator::jsonResponse(false, 'PDF file exceeds the 15 MB maximum size limit.', null, 400);
    }

    $originalName = is_string($file['name'] ?? null) ? $file['name'] : '';
    $extension = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
    $allowedExtensions = ['pdf', 'jpg', 'jpeg', 'png'];
    if (!in_array($extension, $allowedExtensions, true)) {
        Validator::jsonResponse(false, 'Only .pdf, .jpg, .jpeg, and .png certificate files are accepted.', null, 400);
    }

    $tmpPath = is_string($file['tmp_name'] ?? null) ? $file['tmp_name'] : '';
    if ($tmpPath === '' || !is_file($tmpPath) || !is_readable($tmpPath) || !is_uploaded_file($tmpPath)) {
        Validator::jsonResponse(false, 'Uploaded certificate file could not be verified.', null, 400);
    }

    $isImageUpload = in_array($extension, ['jpg', 'jpeg', 'png'], true);

    if ($isImageUpload) {
        $imageInfo = @getimagesize($tmpPath);
        $detectedType = is_array($imageInfo) ? ($imageInfo[2] ?? 0) : 0;
        if (!in_array($detectedType, [IMAGETYPE_JPEG, IMAGETYPE_PNG], true)) {
            Validator::jsonResponse(false, 'Uploaded file is not a valid JPG or PNG picture.', null, 400);
        }
    } elseif (!hasPdfMagicHeader($tmpPath)) {
        Validator::jsonResponse(false, 'Uploaded file is not a valid PDF document (missing %PDF- header).', null, 400);
    }

    $uploadsDir = ensureUploadsDirectory($config);
    pruneExpiredUploads($uploadsDir);

    $uploadId = bin2hex(random_bytes(16));
    $savedPath = $uploadsDir . DIRECTORY_SEPARATOR . $uploadId . '.pdf';

    $fpdiCompatible = false;
    $normalized = false;
    $convertedFromImage = false;

    if ($isImageUpload) {
        $tempImagePath = $uploadsDir . DIRECTORY_SEPARATOR . $uploadId . '.src.' . $extension;
        if (!move_uploaded_file($tmpPath, $tempImagePath)) {
            error_log('[SAC API send-direct] move_uploaded_file failed for image.');
            Validator::jsonResponse(false, 'Unable to store the uploaded certificate picture. Please try again.', null, 500);
        }

        try {
            $builder = new CertificateBuilder($config);
            $builder->convertImageToPdf($tempImagePath, $savedPath);
            $fpdiCompatible = true;
            $convertedFromImage = true;
        } catch (\RuntimeException $e) {
            if (is_file($savedPath)) {
                @unlink($savedPath);
            }
            Validator::jsonResponse(false, $e->getMessage(), null, 400);
        } catch (\Throwable $e) {
            if (is_file($savedPath)) {
                @unlink($savedPath);
            }
            error_log(sprintf('[SAC API send-direct] Image-to-PDF conversion failed: %s', $e->getMessage()));
            Validator::jsonResponse(false, 'Unable to convert the uploaded certificate picture to PDF. Try a standard JPG or PDF.', null, 400);
        } finally {
            if (is_file($tempImagePath)) {
                @unlink($tempImagePath);
            }
        }
    } else {
        if (!move_uploaded_file($tmpPath, $savedPath)) {
            error_log('[SAC API send-direct] move_uploaded_file failed.');
            Validator::jsonResponse(false, 'Unable to store the uploaded PDF file. Please try again.', null, 500);
        }

        try {
            $builder = new CertificateBuilder($config);
            $normalizedPath = $builder->normalizePdfForFpdi($savedPath);
            if ($normalizedPath !== $savedPath && is_file($normalizedPath)) {
                replaceUploadedPdfAtomically($normalizedPath, $savedPath, $uploadsDir, $uploadId);
                $normalized = true;
            }
            $fpdiCompatible = true;
        } catch (\Throwable $e) {
            error_log(sprintf('[SAC API send-direct] Uploaded PDF not FPDI-compatible (direct attach still allowed): %s', $e->getMessage()));
            $fpdiCompatible = false;
            $normalized = false;
        }
    }

    $cleanOriginalName = Validator::sanitizeText(basename($originalName), 180);
    if ($cleanOriginalName === '') {
        $cleanOriginalName = 'Career-Ready-Certificate.pdf';
    } elseif ($convertedFromImage) {
        $stem = pathinfo($cleanOriginalName, PATHINFO_FILENAME);
        $cleanOriginalName = ($stem !== '' ? $stem : 'Career-Ready-Certificate') . '.pdf';
    }

    $finalSize = filesize($savedPath);
    $sizeBytes = $finalSize === false ? $fileSize : $finalSize;

    if (!isset($_SESSION['direct_uploads']) || !is_array($_SESSION['direct_uploads'])) {
        $_SESSION['direct_uploads'] = [];
    }

    $_SESSION['direct_uploads'][$uploadId] = [
        'path' => $savedPath,
        'original_name' => $cleanOriginalName,
        'size_bytes' => $sizeBytes,
        'fpdi_compatible' => $fpdiCompatible,
        'normalized' => $normalized,
        'converted_from_image' => $convertedFromImage,
        'created_at' => time(),
    ];

    $message = $convertedFromImage
        ? 'Certificate picture uploaded and converted to a crisp PDF — ready for name stamping or direct attachment.'
        : ($fpdiCompatible
            ? ($normalized
                ? 'PDF uploaded and optimized for name stamping.'
                : 'PDF uploaded and verified — ready for name stamping or direct attachment.')
            : 'PDF uploaded and verified for Direct Attach Mode (name stamping requires PDF 1.4 or qpdf).');

    Validator::jsonResponse(
        true,
        $message,
        [
            'upload_id' => $uploadId,
            'original_name' => $cleanOriginalName,
            'size_bytes' => $sizeBytes,
            'fpdi_compatible' => $fpdiCompatible,
            'normalized' => $normalized,
            'converted_from_image' => $convertedFromImage,
        ],
        200
    );
}

/**
 * Handles POST action 'test_smtp': verifies PHPMailer SMTP connectivity with optional overrides.
 *
 * @param array<string, mixed> $body
 */
function handleTestSmtp(Config $config, array $body): never
{
    $smtpOverride = parseSmtpOverride($body['smtp'] ?? null);

    try {
        (new Mailer($config))->testSmtpConnection($smtpOverride);
    } catch (\RuntimeException|\InvalidArgumentException $e) {
        Validator::jsonResponse(false, $e->getMessage(), ['connected' => false], 400);
    } catch (\Throwable $e) {
        error_log('[SAC API send-direct] SMTP connection test failed unexpectedly.');
        Validator::jsonResponse(
            false,
            'Unable to connect to the SMTP server. Verify host, port, encryption, and credentials.',
            ['connected' => false],
            400
        );
    }

    Validator::jsonResponse(
        true,
        'SMTP connection verified successfully. Ready to send certificates.',
        ['connected' => true],
        200
    );
}

/**
 * Sends a single certificate email in either 'direct' or 'stamp' mode without aborting the batch.
 *
 * @param array<string, mixed> $item
 * @param array{path: string, original_name: string, fpdi_compatible: bool, is_default: bool} $source
 * @param array<string, mixed> $layoutOverrides
 * @param array<string, mixed>|null $smtpOverride
 * @return array{name: string, email: string, success: bool, error: ?string}
 */
function deliverSingleDirectRecipient(
    CertificateBuilder $builder,
    Mailer $mailer,
    array $item,
    string $mode,
    array $source,
    string $uploadsDir,
    string $subject,
    string $message,
    bool $includeQr,
    array $layoutOverrides,
    ?array $smtpOverride,
): array {
    $rawName = is_string($item['name'] ?? null) ? $item['name'] : '';
    $rawEmail = is_string($item['email'] ?? null) ? $item['email'] : '';
    $name = Validator::sanitizeText($rawName, 255);
    $email = Validator::normalizeEmail($rawEmail);

    if ($email === '' || strlen($email) > 254 || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
        return [
            'name' => $name,
            'email' => trim($rawEmail),
            'success' => false,
            'error' => 'Invalid email address.',
        ];
    }

    if ($mode === 'stamp' && $name === '') {
        return [
            'name' => '',
            'email' => $email,
            'success' => false,
            'error' => 'Recipient full name is required in Name Stamping mode.',
        ];
    }

    $tempPdfPath = null;

    try {
        if ($mode === 'direct') {
            $attachPath = $source['path'];
            $attachmentFilename = sanitizePdfAttachmentName($source['original_name'], 'Career-Ready-Certificate.pdf');
        } else {
            $certificateCode = $includeQr
                ? Validator::generateCertificateCode(DEFAULT_EVENT_DATE)
                : 'SAC-2026-PARTICIPANT';

            $pdfBytes = $builder->renderForCustomTemplate(
                $source['path'],
                [
                    'full_name' => $name,
                    'award_title' => DEFAULT_AWARD_TITLE,
                    'event_date' => DEFAULT_EVENT_DATE,
                    'certificate_code' => $certificateCode,
                ],
                $layoutOverrides,
                $includeQr
            );

            $tempPdfPath = $uploadsDir . DIRECTORY_SEPARATOR . 'tmp_' . bin2hex(random_bytes(12)) . '.pdf';
            if (file_put_contents($tempPdfPath, $pdfBytes, LOCK_EX) === false) {
                throw new \RuntimeException('Unable to write temporary stamped PDF for attachment.');
            }

            $attachPath = $tempPdfPath;
            $attachmentFilename = buildStampedAttachmentName($name);
        }

        $mailer->sendDirectCertificate(
            $email,
            $name !== '' ? $name : 'Participant',
            $subject,
            $message,
            $attachPath,
            $attachmentFilename,
            $smtpOverride
        );

        return [
            'name' => $name,
            'email' => $email,
            'success' => true,
            'error' => null,
        ];
    } catch (\Throwable $e) {
        error_log(sprintf('[SAC API send-direct] Delivery failed for %s: %s', $email, mb_substr($e->getMessage(), 0, 250)));

        return [
            'name' => $name,
            'email' => $email,
            'success' => false,
            'error' => mb_substr($e->getMessage(), 0, 250),
        ];
    } finally {
        if ($tempPdfPath !== null && is_file($tempPdfPath)) {
            @unlink($tempPdfPath);
        }
    }
}

/**
 * Handles POST action 'send_batch': dispatches 1..100 recipients in direct or stamp mode.
 *
 * @param array<string, mixed> $body
 */
function handleSendBatch(Config $config, array $body): never
{
    $mode = isset($body['mode']) && is_string($body['mode']) ? strtolower(trim($body['mode'])) : 'stamp';
    if ($mode === '') {
        $mode = 'stamp';
    }

    if ($mode !== 'direct' && $mode !== 'stamp') {
        Validator::jsonResponse(false, 'Invalid sending mode. Use direct or stamp.', null, 400);
    }

    $rawRecipients = $body['recipients'] ?? null;
    if (!is_array($rawRecipients) || $rawRecipients === []) {
        Validator::jsonResponse(false, 'Provide at least 1 recipient to send.', null, 400);
    }

    if (count($rawRecipients) > MAX_BATCH_RECIPIENTS) {
        Validator::jsonResponse(false, MAX_RECIPIENTS_ERROR, null, 400);
    }

    @set_time_limit(300);

    $uploadId = isset($body['upload_id']) && is_string($body['upload_id']) ? trim($body['upload_id']) : 'default';
    $source = resolvePdfSource($config, $uploadId);

    if ($mode === 'stamp' && !$source['fpdi_compatible']) {
        Validator::jsonResponse(
            false,
            'This uploaded PDF cannot be stamped with names. Switch to Direct Attach Mode or export as PDF 1.4.',
            null,
            400
        );
    }

    $subject = isset($body['subject']) && is_string($body['subject'])
        ? Validator::sanitizeText($body['subject'], 200)
        : '';
    if ($subject === '') {
        $subject = DEFAULT_EMAIL_SUBJECT;
    }

    $message = isset($body['message']) && is_string($body['message'])
        ? sanitizeMultilineMessage($body['message'], 4000)
        : '';
    if ($message === '') {
        $message = DEFAULT_EMAIL_MESSAGE;
    }

    $includeQr = filter_var($body['include_qr'] ?? false, FILTER_VALIDATE_BOOLEAN);
    $layoutOverrides = buildLayoutOverridesFromInput($body['name_y'] ?? null);
    $smtpOverride = parseSmtpOverride($body['smtp'] ?? null);

    $uploadsDir = ensureUploadsDirectory($config);
    pruneExpiredUploads($uploadsDir);

    $builder = new CertificateBuilder($config);
    $mailer = new Mailer($config);

    $succeeded = 0;
    $failed = 0;
    $results = [];

    foreach ($rawRecipients as $item) {
        if (!is_array($item)) {
            $failed++;
            $results[] = [
                'name' => '',
                'email' => '',
                'success' => false,
                'error' => 'Malformed recipient entry.',
            ];
            continue;
        }

        $result = deliverSingleDirectRecipient(
            $builder,
            $mailer,
            $item,
            $mode,
            $source,
            $uploadsDir,
            $subject,
            $message,
            $includeQr,
            $layoutOverrides,
            $smtpOverride
        );

        $results[] = $result;
        if ($result['success']) {
            $succeeded++;
        } else {
            $failed++;
        }
    }

    $processed = count($results);
    Validator::jsonResponse(
        true,
        sprintf('Batch complete: %d sent, %d failed.', $succeeded, $failed),
        [
            'processed' => $processed,
            'succeeded' => $succeeded,
            'failed' => $failed,
            'results' => $results,
        ],
        200
    );
}

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
if ($method !== 'GET' && $method !== 'POST') {
    header('Allow: GET, POST');
    Validator::jsonResponse(false, 'Method not allowed. Use GET or POST.', null, 405);
}

try {
    $config = Config::load(dirname(__DIR__, 2));
} catch (\Throwable $e) {
    error_log(sprintf('[SAC API send-direct] Config load failed: %s', $e->getMessage()));
    Validator::jsonResponse(false, 'Service configuration error. Please contact the administrator.', null, 500);
}

Validator::startSecureSession();

try {
    if ($method === 'GET') {
        $getAction = isset($_GET['action']) && is_string($_GET['action']) ? trim($_GET['action']) : '';
        if ($getAction === 'preview_pdf') {
            handlePreviewPdf($config);
        }

        Validator::jsonResponse(false, 'Unsupported GET action. Use action=preview_pdf.', null, 400);
    }

    $body = readDirectRequestPayload();
    $csrfToken = (string) ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? $_POST['csrf_token'] ?? ($body['csrf_token'] ?? ''));
    if (!Validator::verifyCsrfToken($csrfToken)) {
        Validator::jsonResponse(false, 'Invalid or missing CSRF token. Please refresh the page and try again.', null, 403);
    }

    $action = '';
    if (isset($body['action']) && is_string($body['action'])) {
        $action = trim($body['action']);
    } elseif (isset($_POST['action']) && is_string($_POST['action'])) {
        $action = trim($_POST['action']);
    } elseif (isset($_GET['action']) && is_string($_GET['action'])) {
        $action = trim($_GET['action']);
    }

    if (
        $action === ''
        && $_FILES === []
        && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0
        && str_starts_with(strtolower((string) ($_SERVER['CONTENT_TYPE'] ?? '')), 'multipart/form-data')
    ) {
        Validator::jsonResponse(false, 'Uploaded file exceeds the server POST size limit (15 MB maximum).', null, 400);
    }

    if ($action === 'upload_pdf') {
        handleUploadPdf($config);
    }

    if ($action === 'test_smtp') {
        handleTestSmtp($config, $body);
    }

    if ($action === 'send_batch') {
        handleSendBatch($config, $body);
    }

    Validator::jsonResponse(false, 'Unsupported action.', null, 400);
} catch (\Throwable $e) {
    error_log(sprintf('[SAC API send-direct] Unhandled error in %s:%d: %s', $e->getFile(), $e->getLine(), mb_substr($e->getMessage(), 0, 200)));
    Validator::jsonResponse(false, 'An unexpected error occurred while processing your request.', null, 500);
}
