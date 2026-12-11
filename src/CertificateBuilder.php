<?php

declare(strict_types=1);

namespace App;

use DateTimeImmutable;
use Endroid\QrCode\Bacon\MatrixFactory;
use Endroid\QrCode\Encoding\Encoding;
use Endroid\QrCode\ErrorCorrectionLevel;
use Endroid\QrCode\Matrix\MatrixInterface;
use Endroid\QrCode\QrCode;
use Endroid\QrCode\RoundBlockSizeMode;
use InvalidArgumentException;
use RuntimeException;
use setasign\Fpdi\Fpdi;
use Throwable;

final class CertificateBuilder
{
    private const PT_TO_MM = 0.352778;
    private const MAX_TEXT_WIDTH_RATIO = 0.85;
    private const MIN_AUTO_SCALE_FONT_PT = 10.0;
    private const DEFAULT_SAMPLE_NAME = 'Ma. Peñalosa Niño-Dela Cruz';
    private const DEFAULT_SAMPLE_AWARD = 'Certificate of Academic Excellence';
    private const DEFAULT_SAMPLE_CODE = 'SAC-2026-SAMPLE01';

    /** @var array<string, string> */
    private const ALLOWED_CORE_FONTS = [
        'helvetica' => 'Helvetica',
        'arial' => 'Arial',
        'times' => 'Times',
        'courier' => 'Courier',
    ];

    public function __construct(
        private readonly Config $config,
    ) {
    }

    public static function encodePdfText(string $text): string
    {
        if ($text === '') {
            return '';
        }

        if (function_exists('iconv')) {
            $converted = @iconv('UTF-8', 'windows-1252//TRANSLIT//IGNORE', $text);
            if (is_string($converted)) {
                return $converted;
            }
        }

        if (function_exists('mb_convert_encoding')) {
            $converted = mb_convert_encoding($text, 'Windows-1252', 'UTF-8');
            if (is_string($converted)) {
                return $converted;
            }
        }

        return $text;
    }

    /**
     * @param array<string, mixed> $recipient
     */
    public function generateForRecipient(array $recipient, bool $forceRegenerate = false): string
    {
        $rawCode = is_scalar($recipient['certificate_code'] ?? null)
            ? trim((string) $recipient['certificate_code'])
            : '';

        $safeCode = preg_replace('/[^A-Za-z0-9_-]/', '', strtoupper($rawCode)) ?? '';
        if ($safeCode === '') {
            throw new InvalidArgumentException('Recipient record must include a valid certificate_code.');
        }

        $generatedDir = $this->config->generatedDir();
        if (!is_dir($generatedDir) && !mkdir($generatedDir, 0750, true) && !is_dir($generatedDir)) {
            throw new RuntimeException(sprintf(
                'Unable to create generated certificates directory: %s',
                $generatedDir
            ));
        }

        $targetPath = $generatedDir . DIRECTORY_SEPARATOR . $safeCode . '.pdf';
        $layout = $this->config->pdfLayout();

        if (
            !$forceRegenerate
            && !$layout['debug_grid']
            && is_file($targetPath)
            && is_readable($targetPath)
            && filesize($targetPath) > 0
        ) {
            return $targetPath;
        }

        $pdfBytes = $this->renderPdfBytes($recipient);
        $this->writeAtomically($targetPath, $pdfBytes);

        return $targetPath;
    }

    /**
     * @param array<string, mixed> $recipient
     * @param array<string, mixed> $layoutOverrides
     */
    public function renderPdfBytes(
        array $recipient,
        array $layoutOverrides = [],
        ?bool $debugGridOverride = null,
    ): string {
        $templatePath = $this->config->templatePath();
        if (!is_file($templatePath) || !is_readable($templatePath)) {
            throw new RuntimeException(sprintf(
                'Master certificate PDF template not found or unreadable at: %s',
                $templatePath
            ));
        }

        $layout = $this->mergeLayout($this->config->pdfLayout(), $layoutOverrides, $debugGridOverride);

        return $this->stampTemplatePdf($templatePath, $recipient, $layout, true);
    }

    /**
     * Verifies a PDF file is readable by FPDI; if compressed with PDF 1.5+ object
     * streams (e.g. Canva exports), attempts safe qpdf normalization via proc_open.
     */
    public function normalizePdfForFpdi(string $pdfPath): string
    {
        if ($pdfPath === '' || !is_file($pdfPath) || !is_readable($pdfPath)) {
            throw new RuntimeException(sprintf(
                'Certificate PDF template not found or unreadable at: %s',
                $pdfPath
            ));
        }

        $header = @file_get_contents($pdfPath, false, null, 0, 5);
        if ($header !== '%PDF-') {
            throw new RuntimeException('Uploaded file is not a valid PDF (missing %PDF- signature).');
        }

        if ($this->canFpdiImport($pdfPath)) {
            return $pdfPath;
        }

        $qpdfBinary = $this->findQpdfBinary();
        if ($qpdfBinary === null) {
            throw new RuntimeException(
                'This PDF uses compression features (PDF 1.5+ object streams) that cannot be stamped directly. Use Direct Attach Mode (works for any PDF version) or re-export the template as PDF 1.4.'
            );
        }

        $normalizedPath = sys_get_temp_dir()
            . DIRECTORY_SEPARATOR
            . 'sac_fpdi_norm_'
            . bin2hex(random_bytes(8))
            . '.pdf';

        $command = [
            $qpdfBinary,
            '--object-streams=disable',
            '--stream-data=uncompress',
            $pdfPath,
            $normalizedPath,
        ];

        $descriptors = [
            0 => ['pipe', 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ];

        $process = @proc_open($command, $descriptors, $pipes);
        if (!is_resource($process)) {
            @unlink($normalizedPath);
            throw new RuntimeException(
                'Unable to invoke PDF normalizer. Use Direct Attach Mode (works for any PDF version) or export the template as PDF 1.4.'
            );
        }

        fclose($pipes[0]);
        $stdout = stream_get_contents($pipes[1]);
        $stderr = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $exitCode = proc_close($process);

        if (($exitCode !== 0 && $exitCode !== 3) || !is_file($normalizedPath) || filesize($normalizedPath) <= 0) {
            @unlink($normalizedPath);
            error_log(sprintf(
                '[CertificateBuilder] qpdf normalization failed (exit %d): %s %s',
                $exitCode,
                trim((string) $stdout),
                trim((string) $stderr)
            ));

            throw new RuntimeException(
                'Unable to normalize this PDF for name stamping. Please use Direct Attach Mode (works for any PDF version) or export the template as PDF 1.4.'
            );
        }

        if (!$this->canFpdiImport($normalizedPath)) {
            @unlink($normalizedPath);

            throw new RuntimeException(
                'Normalized PDF is still not supported for stamping. Please use Direct Attach Mode (works for any PDF version) or export the template as PDF 1.4.'
            );
        }

        return $normalizedPath;
    }

    /**
     * Stamps recipient text onto a custom uploaded (or pre-loaded) PDF template.
     *
     * @param array<string, mixed> $recipient
     * @param array<string, mixed> $layoutOverrides
     */
    public function renderForCustomTemplate(
        string $templatePdfPath,
        array $recipient,
        array $layoutOverrides = [],
        bool $includeVerificationFooter = false,
    ): string {
        $normalizedPath = $this->normalizePdfForFpdi($templatePdfPath);
        $shouldCleanup = ($normalizedPath !== $templatePdfPath);

        try {
            $layout = $this->mergeLayout($this->config->pdfLayout(), $layoutOverrides, null);

            return $this->stampTemplatePdf($normalizedPath, $recipient, $layout, $includeVerificationFooter);
        } finally {
            if ($shouldCleanup && is_file($normalizedPath)) {
                @unlink($normalizedPath);
            }
        }
    }

    /**
     * @param array<string, mixed> $recipient
     * @param array{
     *     debug_grid: bool,
     *     show_award: bool,
     *     show_date: bool,
     *     font_family: string,
     *     name_y: float,
     *     name_font_size: float,
     *     name_color: array{0: int, 1: int, 2: int},
     *     award_y: float,
     *     award_font_size: float,
     *     award_color: array{0: int, 1: int, 2: int},
     *     date_y: float,
     *     date_font_size: float,
     *     date_color: array{0: int, 1: int, 2: int},
     *     code_x: float,
     *     code_y: float,
     *     code_font_size: float,
     *     code_color: array{0: int, 1: int, 2: int},
     *     qr_x: float,
     *     qr_y: float,
     *     qr_size: float
     * } $layout
     */
    private function stampTemplatePdf(
        string $templatePath,
        array $recipient,
        array $layout,
        bool $includeVerificationFooter,
    ): string {
        $fontFamily = $this->resolveFontFamily($layout['font_family']);

        $fullName = $this->extractString($recipient, 'full_name', 'Recipient Name');
        $awardTitle = $this->extractString($recipient, 'award_title', 'Certificate of Recognition');
        $eventDate = $this->formatDisplayDate($this->extractString($recipient, 'event_date', ''));
        $certificateCode = $this->extractString($recipient, 'certificate_code', self::DEFAULT_SAMPLE_CODE);

        $pdf = new Fpdi();
        $pdf->SetAutoPageBreak(false);
        $pdf->SetMargins(0.0, 0.0, 0.0);
        $pdf->SetCreator('SAC Academic Certificate Distributor', true);
        $pdf->SetAuthor($this->config->getString('APP_NAME', 'SAC Academic Certificate Portal'), true);
        $pdf->SetTitle('Certificate - ' . $fullName, true);

        $pageCount = $pdf->setSourceFile($templatePath);
        if ($pageCount < 1) {
            throw new RuntimeException('Master certificate PDF template does not contain any pages.');
        }

        $templateId = $pdf->importPage(1);
        $templateSize = $pdf->getTemplateSize($templateId);
        if (!is_array($templateSize)) {
            throw new RuntimeException('Failed to read dimensions from master certificate PDF template.');
        }

        $pageWidth = (float) $templateSize['width'];
        $pageHeight = (float) $templateSize['height'];
        $orientation = isset($templateSize['orientation']) && is_string($templateSize['orientation'])
            ? $templateSize['orientation']
            : ($pageWidth >= $pageHeight ? 'L' : 'P');

        $pdf->AddPage($orientation, [$pageWidth, $pageHeight]);
        $pdf->useTemplate($templateId, 0.0, 0.0, $pageWidth, $pageHeight, true);

        $this->drawCenteredText(
            $pdf,
            $fullName,
            $fontFamily,
            'B',
            $layout['name_font_size'],
            $layout['name_color'],
            $layout['name_y'],
            $pageWidth
        );

        if ($layout['show_award'] === true) {
            $this->drawCenteredText(
                $pdf,
                $awardTitle,
                $fontFamily,
                '',
                $layout['award_font_size'],
                $layout['award_color'],
                $layout['award_y'],
                $pageWidth
            );
        }

        if ($layout['show_date'] === true && $eventDate !== '') {
            $this->drawCenteredText(
                $pdf,
                $eventDate,
                $fontFamily,
                '',
                $layout['date_font_size'],
                $layout['date_color'],
                $layout['date_y'],
                $pageWidth
            );
        }

        if ($includeVerificationFooter) {
            $this->drawCertificateCode(
                $pdf,
                $certificateCode,
                $fontFamily,
                $layout['code_font_size'],
                $layout['code_color'],
                $layout['code_x'],
                $layout['code_y']
            );

            $verifyUrl = $this->config->appUrl() . '/verify.php?code=' . rawurlencode($certificateCode);
            $this->drawQrCode($pdf, $verifyUrl, $layout['qr_x'], $layout['qr_y'], $layout['qr_size']);
        }

        if ($layout['debug_grid']) {
            $this->drawDebugGrid($pdf, $pageWidth, $pageHeight, $layout);
        }

        $output = $pdf->Output('S');
        if (!is_string($output) || $output === '') {
            throw new RuntimeException('FPDI returned empty PDF output.');
        }

        return $output;
    }

    private function canFpdiImport(string $pdfPath): bool
    {
        try {
            $probe = new Fpdi();
            $pageCount = $probe->setSourceFile($pdfPath);
            if ($pageCount < 1) {
                return false;
            }
            $probe->importPage(1);

            return true;
        } catch (Throwable) {
            return false;
        }
    }

    private function findQpdfBinary(): ?string
    {
        $isWindows = DIRECTORY_SEPARATOR === '\\';
        $binaryName = $isWindows ? 'qpdf.exe' : 'qpdf';

        $candidates = $isWindows
            ? ['C:\\Program Files\\qpdf\\bin\\qpdf.exe']
            : ['/usr/bin/qpdf', '/usr/local/bin/qpdf', '/opt/homebrew/bin/qpdf'];

        $envPath = getenv('PATH');
        if (is_string($envPath) && $envPath !== '') {
            foreach (explode(PATH_SEPARATOR, $envPath) as $dir) {
                $trimmedDir = trim($dir, " \t\n\r\0\x0B\"");
                if ($trimmedDir !== '') {
                    $candidates[] = rtrim($trimmedDir, '/\\') . DIRECTORY_SEPARATOR . $binaryName;
                }
            }
        }

        foreach (array_unique($candidates) as $candidate) {
            if (is_file($candidate) && ($isWindows || is_executable($candidate))) {
                return $candidate;
            }
        }

        return null;
    }

    /**
     * @param array<string, mixed> $overrides
     */
    public function buildCalibrationSample(array $overrides = []): string
    {
        $sampleName = $this->extractString($overrides, 'sample_name', self::DEFAULT_SAMPLE_NAME);
        $sampleAward = $this->extractString($overrides, 'sample_award', self::DEFAULT_SAMPLE_AWARD);
        $sampleDate = $this->extractString(
            $overrides,
            'sample_date',
            (new DateTimeImmutable())->format('Y-m-d')
        );
        $sampleCode = $this->extractString($overrides, 'sample_code', self::DEFAULT_SAMPLE_CODE);

        $debugGrid = true;
        if (array_key_exists('grid', $overrides)) {
            $debugGrid = $this->parseBool($overrides['grid'], true);
        } elseif (array_key_exists('debug_grid', $overrides)) {
            $debugGrid = $this->parseBool($overrides['debug_grid'], true);
        }

        $sampleRecipient = [
            'full_name' => $sampleName,
            'award_title' => $sampleAward,
            'event_date' => $sampleDate,
            'certificate_code' => $sampleCode,
        ];

        return $this->renderPdfBytes($sampleRecipient, $overrides, $debugGrid);
    }

    /**
     * @param array{0: int, 1: int, 2: int} $rgb
     */
    private function drawCenteredText(
        Fpdi $pdf,
        string $text,
        string $fontFamily,
        string $fontStyle,
        float $baseFontSize,
        array $rgb,
        float $yPosition,
        float $pageWidth,
    ): void {
        $encoded = self::encodePdfText($text);
        $maxWidth = $pageWidth * self::MAX_TEXT_WIDTH_RATIO;
        $fontSize = max(self::MIN_AUTO_SCALE_FONT_PT, $baseFontSize);

        $pdf->SetFont($fontFamily, $fontStyle, $fontSize);
        while ($fontSize > self::MIN_AUTO_SCALE_FONT_PT && $pdf->GetStringWidth($encoded) > $maxWidth) {
            $fontSize = max(self::MIN_AUTO_SCALE_FONT_PT, $fontSize - 0.5);
            $pdf->SetFont($fontFamily, $fontStyle, $fontSize);
        }

        $lineHeightMm = $fontSize * self::PT_TO_MM * 1.15;
        $pdf->SetTextColor($rgb[0], $rgb[1], $rgb[2]);
        $pdf->SetXY(0.0, $yPosition);
        $pdf->Cell($pageWidth, $lineHeightMm, $encoded, 0, 0, 'C');
    }

    /**
     * @param array{0: int, 1: int, 2: int} $rgb
     */
    private function drawCertificateCode(
        Fpdi $pdf,
        string $certificateCode,
        string $fontFamily,
        float $fontSize,
        array $rgb,
        float $xPosition,
        float $yPosition,
    ): void {
        $clampedSize = max(6.0, $fontSize);
        $lineHeightMm = $clampedSize * self::PT_TO_MM * 1.2;

        $pdf->SetFont($fontFamily, '', $clampedSize);
        $pdf->SetTextColor($rgb[0], $rgb[1], $rgb[2]);
        $pdf->SetXY($xPosition, $yPosition);
        $pdf->Cell(0.0, $lineHeightMm, self::encodePdfText('Certificate ID: ' . $certificateCode), 0, 0, 'L');
    }

    private function drawQrCode(
        Fpdi $pdf,
        string $verifyUrl,
        float $qrX,
        float $qrY,
        float $qrSize,
    ): void {
        $clampedSize = max(10.0, $qrSize);
        $matrix = $this->buildQrMatrix($verifyUrl);
        $blockCount = $matrix->getBlockCount();

        if ($blockCount <= 0) {
            throw new RuntimeException('Generated QR code matrix has invalid dimensions.');
        }

        // Crisp white quiet zone with subtle border for reliable mobile camera scanning.
        $pdf->SetFillColor(255, 255, 255);
        $pdf->SetDrawColor(203, 213, 225);
        $pdf->SetLineWidth(0.2);
        $pdf->Rect($qrX, $qrY, $clampedSize, $clampedSize, 'DF');

        $quietZone = max(1.2, $clampedSize * 0.06);
        $innerSize = max(4.0, $clampedSize - (2.0 * $quietZone));
        $moduleSize = $innerSize / $blockCount;
        $originX = $qrX + $quietZone;
        $originY = $qrY + $quietZone;

        $pdf->SetFillColor(15, 23, 42);

        for ($row = 0; $row < $blockCount; ++$row) {
            $col = 0;
            while ($col < $blockCount) {
                if ($matrix->getBlockValue($row, $col) !== 1) {
                    ++$col;
                    continue;
                }

                $runStart = $col;
                while ($col < $blockCount && $matrix->getBlockValue($row, $col) === 1) {
                    ++$col;
                }

                $runLength = $col - $runStart;
                $rectX = $originX + ($runStart * $moduleSize);
                $rectY = $originY + ($row * $moduleSize);
                $rectW = ($runLength * $moduleSize) + 0.02;
                $rectH = $moduleSize + 0.02;

                $pdf->Rect($rectX, $rectY, $rectW, $rectH, 'F');
            }
        }

        $pdf->Link($qrX, $qrY, $clampedSize, $clampedSize, $verifyUrl);
    }

    private function buildQrMatrix(string $data): MatrixInterface
    {
        $qrCode = new QrCode(
            data: $data,
            encoding: new Encoding('UTF-8'),
            errorCorrectionLevel: ErrorCorrectionLevel::High,
            size: 300,
            margin: 0,
            roundBlockSizeMode: RoundBlockSizeMode::None,
        );

        return (new MatrixFactory())->create($qrCode);
    }

    /**
     * @param array<string, mixed> $layout
     */
    private function drawDebugGrid(
        Fpdi $pdf,
        float $pageWidth,
        float $pageHeight,
        array $layout,
    ): void {
        $pdf->SetFont('Helvetica', '', 5.5);

        for ($x = 0; $x <= (int) ceil($pageWidth); $x += 10) {
            $isMajor = ($x % 50 === 0);
            if ($isMajor) {
                $pdf->SetDrawColor(220, 38, 38);
                $pdf->SetLineWidth(0.28);
            } else {
                $pdf->SetDrawColor(148, 163, 184);
                $pdf->SetLineWidth(0.12);
            }

            $pdf->Line((float) $x, 0.0, (float) $x, $pageHeight);

            if ($x > 0 && $x < $pageWidth - 4) {
                $pdf->SetTextColor($isMajor ? 185 : 71, $isMajor ? 28 : 85, $isMajor ? 28 : 105);
                $pdf->SetXY((float) $x + 0.6, 1.5);
                $pdf->Cell(9.0, 3.0, (string) $x, 0, 0, 'L');
            }
        }

        for ($y = 0; $y <= (int) ceil($pageHeight); $y += 10) {
            $isMajor = ($y % 50 === 0);
            if ($isMajor) {
                $pdf->SetDrawColor(220, 38, 38);
                $pdf->SetLineWidth(0.28);
            } else {
                $pdf->SetDrawColor(148, 163, 184);
                $pdf->SetLineWidth(0.12);
            }

            $pdf->Line(0.0, (float) $y, $pageWidth, (float) $y);

            if ($y > 0 && $y < $pageHeight - 3) {
                $pdf->SetTextColor($isMajor ? 185 : 71, $isMajor ? 28 : 85, $isMajor ? 28 : 105);
                $pdf->SetXY(1.0, (float) $y + 0.4);
                $pdf->Cell(8.0, 3.0, (string) $y, 0, 0, 'L');
            }
        }

        // Highlight horizontal guide anchors and crosshairs for dynamic fields.
        $centerX = $pageWidth / 2.0;
        $this->drawCrosshair($pdf, $centerX, (float) $layout['name_y'], sprintf('Name Y=%.1f', (float) $layout['name_y']));
        if (!empty($layout['show_award'])) {
            $this->drawCrosshair($pdf, $centerX, (float) $layout['award_y'], sprintf('Award Y=%.1f', (float) $layout['award_y']));
        }
        if (!empty($layout['show_date'])) {
            $this->drawCrosshair($pdf, $centerX, (float) $layout['date_y'], sprintf('Date Y=%.1f', (float) $layout['date_y']));
        }
        $this->drawCrosshair(
            $pdf,
            (float) $layout['code_x'],
            (float) $layout['code_y'],
            sprintf('Code (%.1f,%.1f)', (float) $layout['code_x'], (float) $layout['code_y'])
        );

        $qrX = (float) $layout['qr_x'];
        $qrY = (float) $layout['qr_y'];
        $qrSize = (float) $layout['qr_size'];
        $pdf->SetDrawColor(217, 70, 239);
        $pdf->SetLineWidth(0.35);
        $pdf->Rect($qrX, $qrY, $qrSize, $qrSize, 'D');
        $this->drawCrosshair($pdf, $qrX, $qrY, sprintf('QR (%.1f,%.1f,%.1fmm)', $qrX, $qrY, $qrSize));
    }

    private function drawCrosshair(Fpdi $pdf, float $x, float $y, string $label): void
    {
        $pdf->SetDrawColor(217, 70, 239);
        $pdf->SetLineWidth(0.35);
        $pdf->Line($x - 3.5, $y, $x + 3.5, $y);
        $pdf->Line($x, $y - 3.5, $x, $y + 3.5);

        $pdf->SetFont('Helvetica', 'B', 6.0);
        $pdf->SetFillColor(255, 255, 255);
        $pdf->SetTextColor(162, 28, 175);
        $labelWidth = $pdf->GetStringWidth($label) + 2.0;
        $labelX = min($x + 2.0, max(2.0, $pdf->GetPageWidth() - $labelWidth - 2.0));
        $labelY = max(2.0, $y - 3.8);
        $pdf->SetXY($labelX, $labelY);
        $pdf->Cell($labelWidth, 3.2, $label, 0, 0, 'L', true);
    }

    /**
     * @param array<string, mixed> $base
     * @param array<string, mixed> $overrides
     * @return array{
     *     debug_grid: bool,
     *     show_award: bool,
     *     show_date: bool,
     *     font_family: string,
     *     name_y: float,
     *     name_font_size: float,
     *     name_color: array{0: int, 1: int, 2: int},
     *     award_y: float,
     *     award_font_size: float,
     *     award_color: array{0: int, 1: int, 2: int},
     *     date_y: float,
     *     date_font_size: float,
     *     date_color: array{0: int, 1: int, 2: int},
     *     code_x: float,
     *     code_y: float,
     *     code_font_size: float,
     *     code_color: array{0: int, 1: int, 2: int},
     *     qr_x: float,
     *     qr_y: float,
     *     qr_size: float
     * }
     */
    private function mergeLayout(array $base, array $overrides, ?bool $debugGridOverride): array
    {
        $floatKeys = [
            'name_y',
            'name_font_size',
            'award_y',
            'award_font_size',
            'date_y',
            'date_font_size',
            'code_x',
            'code_y',
            'code_font_size',
            'qr_x',
            'qr_y',
            'qr_size',
        ];

        $colorKeys = ['name_color', 'award_color', 'date_color', 'code_color'];

        $merged = $base;

        if (isset($overrides['font_family']) && is_string($overrides['font_family']) && trim($overrides['font_family']) !== '') {
            $merged['font_family'] = trim($overrides['font_family']);
        }

        foreach ($floatKeys as $key) {
            if (!array_key_exists($key, $overrides)) {
                continue;
            }
            $value = filter_var($overrides[$key], FILTER_VALIDATE_FLOAT);
            if ($value !== false && is_finite((float) $value)) {
                $merged[$key] = (float) $value;
            }
        }

        foreach ($colorKeys as $key) {
            if (!array_key_exists($key, $overrides)) {
                continue;
            }
            $parsedColor = $this->parseColorOverride($overrides[$key]);
            if ($parsedColor !== null) {
                $merged[$key] = $parsedColor;
            }
        }

        if (array_key_exists('show_award', $overrides)) {
            $merged['show_award'] = $this->parseBool($overrides['show_award'], (bool) ($merged['show_award'] ?? false));
        }

        if (array_key_exists('show_date', $overrides)) {
            $merged['show_date'] = $this->parseBool($overrides['show_date'], (bool) ($merged['show_date'] ?? false));
        }

        if (array_key_exists('debug_grid', $overrides)) {
            $merged['debug_grid'] = $this->parseBool($overrides['debug_grid'], (bool) $merged['debug_grid']);
        } elseif (array_key_exists('grid', $overrides)) {
            $merged['debug_grid'] = $this->parseBool($overrides['grid'], (bool) $merged['debug_grid']);
        }

        if ($debugGridOverride !== null) {
            $merged['debug_grid'] = $debugGridOverride;
        }

        /** @var array{
         *     debug_grid: bool,
         *     show_award: bool,
         *     show_date: bool,
         *     font_family: string,
         *     name_y: float,
         *     name_font_size: float,
         *     name_color: array{0: int, 1: int, 2: int},
         *     award_y: float,
         *     award_font_size: float,
         *     award_color: array{0: int, 1: int, 2: int},
         *     date_y: float,
         *     date_font_size: float,
         *     date_color: array{0: int, 1: int, 2: int},
         *     code_x: float,
         *     code_y: float,
         *     code_font_size: float,
         *     code_color: array{0: int, 1: int, 2: int},
         *     qr_x: float,
         *     qr_y: float,
         *     qr_size: float
         * } $merged
         */
        return $merged;
    }

    /**
     * @return array{0: int, 1: int, 2: int}|null
     */
    private function parseColorOverride(mixed $value): ?array
    {
        if (is_array($value) && count($value) === 3) {
            $channels = [];
            foreach (array_values($value) as $part) {
                $intVal = filter_var($part, FILTER_VALIDATE_INT);
                if ($intVal === false) {
                    return null;
                }
                $channels[] = max(0, min(255, $intVal));
            }

            return [$channels[0], $channels[1], $channels[2]];
        }

        if (!is_string($value)) {
            return null;
        }

        $trimmed = trim($value);
        if (preg_match('/^#?([0-9a-fA-F]{6})\z/', $trimmed, $matches) === 1) {
            $hex = $matches[1];

            return [
                (int) hexdec(substr($hex, 0, 2)),
                (int) hexdec(substr($hex, 2, 2)),
                (int) hexdec(substr($hex, 4, 2)),
            ];
        }

        $parts = array_map('trim', explode(',', $trimmed));
        if (count($parts) !== 3) {
            return null;
        }

        $channels = [];
        foreach ($parts as $part) {
            $intVal = filter_var($part, FILTER_VALIDATE_INT);
            if ($intVal === false) {
                return null;
            }
            $channels[] = max(0, min(255, $intVal));
        }

        return [$channels[0], $channels[1], $channels[2]];
    }

    private function parseBool(mixed $value, bool $default): bool
    {
        if (is_bool($value)) {
            return $value;
        }

        if (is_int($value)) {
            return $value !== 0;
        }

        if (is_string($value)) {
            return match (strtolower(trim($value))) {
                '1', 'true', 'yes', 'on' => true,
                '0', 'false', 'no', 'off' => false,
                default => $default,
            };
        }

        return $default;
    }

    private function resolveFontFamily(string $fontFamily): string
    {
        $normalized = strtolower(trim($fontFamily));

        return self::ALLOWED_CORE_FONTS[$normalized] ?? 'Helvetica';
    }

    private function formatDisplayDate(string $rawDate): string
    {
        $trimmed = trim($rawDate);
        if ($trimmed === '') {
            return '';
        }

        $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $trimmed);
        if ($parsed !== false && $parsed->format('Y-m-d') === $trimmed) {
            return $parsed->format('F j, Y');
        }

        return $trimmed;
    }

    /**
     * @param array<string, mixed> $source
     */
    private function extractString(array $source, string $key, string $default): string
    {
        if (!isset($source[$key]) || !is_scalar($source[$key])) {
            return $default;
        }

        $value = trim((string) $source[$key]);

        return $value === '' ? $default : $value;
    }

    /**
     * Converts a validated JPEG or PNG certificate picture into an aspect-preserving PDF 1.4 file
     * suitable for both direct email attachment and FPDI name stamping.
     */
    public function convertImageToPdf(string $imagePath, string $outputPdfPath): void
    {
        if ($imagePath === '' || !is_file($imagePath) || !is_readable($imagePath)) {
            throw new RuntimeException('Uploaded certificate image could not be read.');
        }

        $imageInfo = @getimagesize($imagePath);
        if (!is_array($imageInfo) || !isset($imageInfo[0], $imageInfo[1], $imageInfo[2])) {
            throw new RuntimeException('Uploaded file is not a valid JPG or PNG image.');
        }

        $widthPx = (int) $imageInfo[0];
        $heightPx = (int) $imageInfo[1];
        $imageType = (int) $imageInfo[2];

        if ($widthPx < 10 || $heightPx < 10 || $widthPx > 12000 || $heightPx > 12000) {
            throw new RuntimeException('Certificate image dimensions are out of supported bounds (10–12000 px).');
        }

        $fpdfType = match ($imageType) {
            IMAGETYPE_JPEG => 'JPG',
            IMAGETYPE_PNG => 'PNG',
            default => throw new RuntimeException('Only JPG, JPEG, and PNG certificate images are supported.'),
        };

        $isLandscape = $widthPx >= $heightPx;
        $orientation = $isLandscape ? 'L' : 'P';
        $pageWidthMm = $isLandscape ? 279.4 : 215.9;
        $pageHeightMm = round($pageWidthMm * ($heightPx / $widthPx), 2);

        $embedPath = $imagePath;
        $embedType = $fpdfType;
        $tempFlattenedJpg = null;

        try {
            $pdfBytes = $this->renderSingleImagePdfBytes($embedPath, $embedType, $orientation, $pageWidthMm, $pageHeightMm);
        } catch (\Throwable $firstError) {
            if ($fpdfType !== 'PNG') {
                throw new RuntimeException(
                    'Unable to convert the uploaded JPG image into a certificate PDF.',
                    0,
                    $firstError
                );
            }

            if (!extension_loaded('gd') || !function_exists('imagecreatefrompng')) {
                throw new RuntimeException(
                    'This PNG uses transparency or interlacing. Please upload it as a JPG (.jpg) or PDF file instead.',
                    0,
                    $firstError
                );
            }

            $tempFlattenedJpg = $this->flattenPngToJpegTemp($imagePath, $widthPx, $heightPx);
            try {
                $pdfBytes = $this->renderSingleImagePdfBytes($tempFlattenedJpg, 'JPG', $orientation, $pageWidthMm, $pageHeightMm);
            } finally {
                if (is_file($tempFlattenedJpg)) {
                    @unlink($tempFlattenedJpg);
                }
            }
        }

        $this->writeAtomically($outputPdfPath, $pdfBytes);
    }

    private function renderSingleImagePdfBytes(
        string $imagePath,
        string $fpdfType,
        string $orientation,
        float $pageWidthMm,
        float $pageHeightMm,
    ): string {
        $pdf = new Fpdi();
        $pdf->SetAutoPageBreak(false);
        $pdf->SetMargins(0.0, 0.0, 0.0);
        $pdf->SetCreator('SAC Academic Certificate Distributor', true);
        $pdf->AddPage($orientation, [$pageWidthMm, $pageHeightMm]);
        $pdf->Image($imagePath, 0.0, 0.0, $pageWidthMm, $pageHeightMm, $fpdfType);

        $output = $pdf->Output('S');
        if (!is_string($output) || !str_starts_with($output, '%PDF-')) {
            throw new RuntimeException('Failed to generate PDF from certificate image.');
        }

        return $output;
    }

    private function flattenPngToJpegTemp(string $pngPath, int $widthPx, int $heightPx): string
    {
        $source = @imagecreatefrompng($pngPath);
        if ($source === false) {
            throw new RuntimeException('Unable to decode uploaded PNG image.');
        }

        $canvas = imagecreatetruecolor($widthPx, $heightPx);
        if ($canvas === false) {
            imagedestroy($source);
            throw new RuntimeException('Unable to allocate image canvas for PNG conversion.');
        }

        $white = imagecolorallocate($canvas, 255, 255, 255);
        imagefilledrectangle($canvas, 0, 0, $widthPx, $heightPx, $white);
        imagealphablending($canvas, true);
        imagecopy($canvas, $source, 0, 0, 0, 0, $widthPx, $heightPx);
        imagedestroy($source);

        $tmpJpg = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'sac_img_' . bin2hex(random_bytes(8)) . '.jpg';
        $saved = @imagejpeg($canvas, $tmpJpg, 96);
        imagedestroy($canvas);

        if (!$saved || !is_file($tmpJpg)) {
            throw new RuntimeException('Unable to convert PNG image to JPEG for PDF embedding.');
        }

        return $tmpJpg;
    }

    private function writeAtomically(string $targetPath, string $contents): void
    {
        $tempPath = $targetPath . '.' . bin2hex(random_bytes(4)) . '.tmp';
        $bytesWritten = file_put_contents($tempPath, $contents, LOCK_EX);

        if ($bytesWritten === false) {
            throw new RuntimeException(sprintf('Failed to write temporary certificate PDF at: %s', $tempPath));
        }

        if (@rename($tempPath, $targetPath)) {
            return;
        }

        $directBytes = file_put_contents($targetPath, $contents, LOCK_EX);
        @unlink($tempPath);

        if ($directBytes === false) {
            throw new RuntimeException(sprintf('Failed to persist certificate PDF at: %s', $targetPath));
        }
    }
}
