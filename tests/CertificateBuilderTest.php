<?php

declare(strict_types=1);

namespace Tests;

use App\CertificateBuilder;
use App\Config;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use setasign\Fpdi\Fpdi;

final class CertificateBuilderTest extends TestCase
{
    /** @var list<string> */
    private array $createdFiles = [];

    private Config $config;

    protected function setUp(): void
    {
        parent::setUp();

        $this->config = Config::fromArray([
            'APP_URL' => 'https://certs.sac.edu.ph',
            'PDF_TEMPLATE_PATH' => 'templates/certificate_base.pdf',
            'PDF_DEBUG_GRID' => 'false',
            'PDF_SHOW_AWARD' => 'false',
            'PDF_SHOW_DATE' => 'false',
            'PDF_FONT_FAMILY' => 'Times',
            'PDF_NAME_Y' => '90',
            'PDF_NAME_FONT_SIZE' => '28',
            'PDF_NAME_COLOR' => '11,46,89',
            'PDF_AWARD_Y' => '126',
            'PDF_AWARD_FONT_SIZE' => '16',
            'PDF_AWARD_COLOR' => '30,58,138',
            'PDF_DATE_Y' => '146',
            'PDF_DATE_FONT_SIZE' => '12',
            'PDF_DATE_COLOR' => '71,85,105',
            'PDF_CODE_X' => '214',
            'PDF_CODE_Y' => '201',
            'PDF_CODE_FONT_SIZE' => '8.5',
            'PDF_CODE_COLOR' => '71,85,105',
            'PDF_QR_X' => '239',
            'PDF_QR_Y' => '172',
            'PDF_QR_SIZE' => '26',
        ], dirname(__DIR__));
    }

    protected function tearDown(): void
    {
        foreach ($this->createdFiles as $file) {
            if (is_file($file)) {
                @unlink($file);
            }
        }
        $this->createdFiles = [];
        parent::tearDown();
    }

    public function testMasterTemplateIsValidUsLetterLandscapePdf(): void
    {
        $templatePath = $this->config->templatePath();
        self::assertFileExists($templatePath);

        $fpdi = new Fpdi();
        $pageCount = $fpdi->setSourceFile($templatePath);
        self::assertGreaterThanOrEqual(1, $pageCount);

        $tplId = $fpdi->importPage(1);
        $size = $fpdi->getTemplateSize($tplId);
        self::assertIsArray($size);
        self::assertSame('L', $size['orientation']);
        self::assertEqualsWithDelta(279.4, (float) $size['width'], 0.5);
        self::assertEqualsWithDelta(215.9, (float) $size['height'], 0.5);
    }

    public function testEncodePdfTextPreservesFilipinoEnyeInWindows1252(): void
    {
        $source = 'Ma. Peñalosa Niño';
        $encoded = CertificateBuilder::encodePdfText($source);

        // Windows-1252: 'ñ' = 0xF1, 'Ñ' = 0xD1
        self::assertStringContainsString("\xF1", $encoded);
        self::assertSame(
            $source,
            iconv('windows-1252', 'UTF-8', $encoded)
        );

        $upperEncoded = CertificateBuilder::encodePdfText('NIÑO PEÑALOSA');
        self::assertStringContainsString("\xD1", $upperEncoded);
        self::assertSame(
            'NIÑO PEÑALOSA',
            iconv('windows-1252', 'UTF-8', $upperEncoded)
        );
    }

    public function testRenderPdfBytesSupportsPrePrintedAndFullOverlayModesWithoutGd(): void
    {
        $builder = new CertificateBuilder($this->config);
        $recipient = [
            'full_name' => 'Ma. Peñalosa Niño-Dela Cruz',
            'award_title' => 'Career Ready: Creating Resumes and Application Letters.',
            'event_date' => '2026-08-28',
            'certificate_code' => 'SAC-2026-TEST0001',
        ];

        // Default pre-printed mode (show_award=false, show_date=false)
        $prePrintedBytes = $builder->renderPdfBytes($recipient);
        self::assertStringStartsWith('%PDF-', $prePrintedBytes);
        self::assertStringContainsString('%%EOF', $prePrintedBytes);
        self::assertGreaterThan(2000, strlen($prePrintedBytes));

        // Full overlay mode (show_award=true, show_date=true)
        $fullOverlayBytes = $builder->renderPdfBytes($recipient, [
            'show_award' => true,
            'show_date' => true,
        ]);
        self::assertStringStartsWith('%PDF-', $fullOverlayBytes);
        self::assertStringContainsString('%%EOF', $fullOverlayBytes);
        self::assertNotSame($prePrintedBytes, $fullOverlayBytes);
        self::assertGreaterThan(strlen($prePrintedBytes), strlen($fullOverlayBytes));
    }

    public function testBuildCalibrationSampleProducesValidPdfWithDebugGridAndOverlayToggles(): void
    {
        $builder = new CertificateBuilder($this->config);

        $sampleWithGrid = $builder->buildCalibrationSample([
            'name_y' => 90.0,
            'qr_x' => 239.0,
            'show_award' => false,
            'show_date' => false,
            'grid' => true,
        ]);
        $sampleWithGridAndOverlays = $builder->buildCalibrationSample([
            'name_y' => 90.0,
            'qr_x' => 239.0,
            'show_award' => true,
            'show_date' => true,
            'grid' => true,
        ]);
        $sampleWithoutGrid = $builder->buildCalibrationSample([
            'name_y' => 90.0,
            'qr_x' => 239.0,
            'show_award' => false,
            'show_date' => false,
            'grid' => false,
        ]);

        self::assertStringStartsWith('%PDF-', $sampleWithGrid);
        self::assertStringContainsString('%%EOF', $sampleWithGrid);
        self::assertGreaterThan(2500, strlen($sampleWithGrid));
        self::assertStringStartsWith('%PDF-', $sampleWithoutGrid);
        self::assertGreaterThan(strlen($sampleWithoutGrid), strlen($sampleWithGrid));
        self::assertNotSame($sampleWithGrid, $sampleWithGridAndOverlays);
    }

    public function testGenerateForRecipientWritesAndReusesCachedFile(): void
    {
        $builder = new CertificateBuilder($this->config);
        $code = 'SAC-2026-UNIT' . strtoupper(bin2hex(random_bytes(3)));

        $recipient = [
            'full_name' => 'José Peñalosa',
            'award_title' => 'Career Ready: Creating Resumes and Application Letters.',
            'event_date' => '2026-08-28',
            'certificate_code' => $code,
        ];

        $firstPath = $builder->generateForRecipient($recipient, false);
        $this->createdFiles[] = $firstPath;

        self::assertFileExists($firstPath);
        self::assertStringStartsWith(
            realpath($this->config->generatedDir()) . DIRECTORY_SEPARATOR,
            (string) realpath($firstPath)
        );

        $raw = file_get_contents($firstPath);
        self::assertIsString($raw);
        self::assertStringStartsWith('%PDF-', $raw);

        // Verify cache reuse by checking sentinel content is preserved when forceRegenerate=false
        $sentinel = '%PDF-1.4-CACHED-SENTINEL';
        file_put_contents($firstPath, $sentinel);

        $cachedPath = $builder->generateForRecipient($recipient, false);
        self::assertSame($firstPath, $cachedPath);
        self::assertSame($sentinel, file_get_contents($cachedPath));

        // Verify forceRegenerate=true overwrites cache with a fresh real PDF
        $regeneratedPath = $builder->generateForRecipient($recipient, true);
        self::assertSame($firstPath, $regeneratedPath);
        $regeneratedBytes = (string) file_get_contents($regeneratedPath);
        self::assertNotSame($sentinel, $regeneratedBytes);
        self::assertStringStartsWith('%PDF-', $regeneratedBytes);
        self::assertStringContainsString('%%EOF', $regeneratedBytes);
    }

    public function testNormalizePdfForFpdiAcceptsValidTemplateAndRejectsInvalidFiles(): void
    {
        $builder = new CertificateBuilder($this->config);
        $templatePath = $this->config->templatePath();

        self::assertSame($templatePath, $builder->normalizePdfForFpdi($templatePath));

        $fakePdf = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'sac_bad_tpl_' . bin2hex(random_bytes(4)) . '.pdf';
        file_put_contents($fakePdf, 'Plain text, not a PDF');
        $this->createdFiles[] = $fakePdf;

        $this->expectException(RuntimeException::class);
        $builder->normalizePdfForFpdi($fakePdf);
    }

    public function testRenderForCustomTemplateStampsNameWithOptionalVerificationFooter(): void
    {
        $builder = new CertificateBuilder($this->config);
        $templatePath = $this->config->templatePath();
        $recipient = [
            'full_name' => 'Jhon Estrabo',
            'award_title' => 'Career Ready: Creating Resumes and Application Letters.',
            'event_date' => '2026-08-28',
            'certificate_code' => 'SAC-2026-PREVIEW',
        ];

        $withoutFooter = $builder->renderForCustomTemplate($templatePath, $recipient, ['name_y' => 90.0], false);
        $withFooter = $builder->renderForCustomTemplate($templatePath, $recipient, ['name_y' => 90.0], true);

        self::assertStringStartsWith('%PDF-', $withoutFooter);
        self::assertStringContainsString('%%EOF', $withoutFooter);
        self::assertStringStartsWith('%PDF-', $withFooter);
        self::assertStringContainsString('%%EOF', $withFooter);
        self::assertNotSame($withoutFooter, $withFooter);
        self::assertGreaterThan(strlen($withoutFooter), strlen($withFooter));
    }

    public function testConvertImageToPdfConvertsValidJpegAndSupportsStamping(): void
    {
        $builder = new CertificateBuilder($this->config);
        $jpegBytes = base64_decode(
            '/9j/4AAQSkZJRgABAQAAAQABAAD/2wBDAAMCAgMCAgMDAwMEAwMEBQgFBQQEBQoHBwYIDAoMDAsKCwsNDhIQDQ4RDgsLEBYQERMUFRUVDA8XGBYUGBIUFRT/2wBDAQMEBAUEBQkFBQkUDQsNFBQUFBQUFBQUFBQUFBQUFBQUFBQUFBQUFBQUFBQUFBQUFBQUFBQUFBQUFBQUFBQUFBT/wAARCAAeACgDASIAAhEBAxEB/8QAHwAAAQUBAQEBAQEAAAAAAAAAAAECAwQFBgcICQoL/8QAtRAAAgEDAwIEAwUFBAQAAAF9AQIDAAQRBRIhMUEGE1FhByJxFDKBkaEII0KxwRVS0fAkM2JyggkKFhcYGRolJicoKSo0NTY3ODk6Q0RFRkdISUpTVFVWV1hZWmNkZWZnaGlqc3R1dnd4eXqDhIWGh4iJipKTlJWWl5iZmqKjpKWmp6ipqrKztLW2t7i5usLDxMXGx8jJytLT1NXW19jZ2uHi4+Tl5ufo6erx8vP09fb3+Pn6/8QAHwEAAwEBAQEBAQEBAQAAAAAAAAECAwQFBgcICQoL/8QAtREAAgECBAQDBAcFBAQAAQJ3AAECAxEEBSExBhJBUQdhcRMiMoEIFEKRobHBCSMzUvAVYnLRChYkNOEl8RcYGRomJygpKjU2Nzg5OkNERUZHSElKU1RVVldYWVpjZGVmZ2hpanN0dXZ3eHl6goOEhYaHiImKkpOUlZaXmJmaoqOkpaanqKmqsrO0tba3uLm6wsPExcbHyMnK0tPU1dbX2Nna4uPk5ebn6Onq8vP09fb3+Pn6/9oADAMBAAIRAxEAPwD9U6KKKACiiigAooooAKKKKACiiigAooooA//Z',
            true
        );
        self::assertIsString($jpegBytes);

        $tmpJpg = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'sac_test_' . bin2hex(random_bytes(6)) . '.jpg';
        $tmpPdf = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'sac_test_' . bin2hex(random_bytes(6)) . '.pdf';
        file_put_contents($tmpJpg, $jpegBytes);

        try {
            $builder->convertImageToPdf($tmpJpg, $tmpPdf);
            self::assertFileExists($tmpPdf);
            $convertedBytes = (string) file_get_contents($tmpPdf);
            self::assertStringStartsWith('%PDF-', $convertedBytes);
            self::assertStringContainsString('%%EOF', $convertedBytes);

            $stamped = $builder->renderForCustomTemplate(
                $tmpPdf,
                ['full_name' => 'Jhon Estrabo', 'certificate_code' => 'SAC-2026-IMG0001'],
                ['name_y' => 93.0],
                false
            );
            self::assertStringStartsWith('%PDF-', $stamped);
            self::assertStringContainsString('%%EOF', $stamped);
            self::assertGreaterThan(strlen($convertedBytes), strlen($stamped));
        } finally {
            @unlink($tmpJpg);
            @unlink($tmpPdf);
        }
    }

    public function testConvertImageToPdfRejectsInvalidImageFile(): void
    {
        $builder = new CertificateBuilder($this->config);
        $fakeJpg = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'sac_fake_' . bin2hex(random_bytes(6)) . '.jpg';
        $tmpPdf = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'sac_fake_' . bin2hex(random_bytes(6)) . '.pdf';
        file_put_contents($fakeJpg, 'not a real jpeg');

        try {
            $this->expectException(\RuntimeException::class);
            $builder->convertImageToPdf($fakeJpg, $tmpPdf);
        } finally {
            @unlink($fakeJpg);
            @unlink($tmpPdf);
        }
    }
}
