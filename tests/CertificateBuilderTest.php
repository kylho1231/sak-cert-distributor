<?php

declare(strict_types=1);

namespace Tests;

use App\CertificateBuilder;
use App\Config;
use PHPUnit\Framework\TestCase;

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
            'PDF_FONT_FAMILY' => 'Helvetica',
            'PDF_NAME_Y' => '98',
            'PDF_NAME_FONT_SIZE' => '28',
            'PDF_NAME_COLOR' => '15,23,42',
            'PDF_AWARD_Y' => '126',
            'PDF_AWARD_FONT_SIZE' => '16',
            'PDF_AWARD_COLOR' => '30,58,138',
            'PDF_DATE_Y' => '146',
            'PDF_DATE_FONT_SIZE' => '12',
            'PDF_DATE_COLOR' => '71,85,105',
            'PDF_CODE_X' => '20',
            'PDF_CODE_Y' => '188',
            'PDF_CODE_FONT_SIZE' => '9',
            'PDF_CODE_COLOR' => '100,116,139',
            'PDF_QR_X' => '252',
            'PDF_QR_Y' => '160',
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

    public function testRenderPdfBytesProducesValidPdfWithQrWithoutGd(): void
    {
        $builder = new CertificateBuilder($this->config);

        $bytes = $builder->renderPdfBytes([
            'full_name' => 'Ma. Peñalosa Niño-Dela Cruz',
            'award_title' => 'Certificate of Academic Excellence in Information Technology',
            'event_date' => '2026-12-10',
            'certificate_code' => 'SAC-2026-TEST0001',
        ]);

        self::assertStringStartsWith('%PDF-', $bytes);
        self::assertStringContainsString('%%EOF', $bytes);
        self::assertGreaterThan(2000, strlen($bytes));
    }

    public function testBuildCalibrationSampleProducesValidPdfWithDebugGrid(): void
    {
        $builder = new CertificateBuilder($this->config);

        $sampleWithGrid = $builder->buildCalibrationSample([
            'name_y' => 100.0,
            'qr_x' => 250.0,
            'grid' => true,
        ]);
        $sampleWithoutGrid = $builder->buildCalibrationSample([
            'name_y' => 100.0,
            'qr_x' => 250.0,
            'grid' => false,
        ]);

        self::assertStringStartsWith('%PDF-', $sampleWithGrid);
        self::assertStringContainsString('%%EOF', $sampleWithGrid);
        self::assertGreaterThan(2500, strlen($sampleWithGrid));
        self::assertStringStartsWith('%PDF-', $sampleWithoutGrid);
        self::assertGreaterThan(strlen($sampleWithoutGrid), strlen($sampleWithGrid));
    }

    public function testGenerateForRecipientWritesAndReusesCachedFile(): void
    {
        $builder = new CertificateBuilder($this->config);
        $code = 'SAC-2026-UNIT' . strtoupper(bin2hex(random_bytes(3)));

        $recipient = [
            'full_name' => 'José Peñalosa',
            'award_title' => 'Dean Lister Award',
            'event_date' => '2026-12-10',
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
}
