<?php

declare(strict_types=1);

namespace Tests;

use App\Config;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class ConfigTest extends TestCase
{
    protected function tearDown(): void
    {
        Config::reset();
        parent::tearDown();
    }

    public function testTypedEnvGettersAndDefaults(): void
    {
        $config = Config::fromArray([
            'APP_NAME' => 'SAC Portal',
            'OTP_EXPIRY_MINUTES' => '15',
            'BAD_INT' => 'not-a-number',
            'PDF_NAME_Y' => '98.5',
            'BAD_FLOAT' => 'abc',
            'FLAG_TRUE_1' => 'true',
            'FLAG_TRUE_2' => '1',
            'FLAG_TRUE_3' => 'yes',
            'FLAG_TRUE_4' => 'ON',
            'FLAG_FALSE_1' => 'false',
            'FLAG_FALSE_2' => '0',
            'FLAG_FALSE_3' => 'no',
            'FLAG_FALSE_4' => 'off',
            'APP_URL' => 'https://certs.sac.edu.ph///',
            'ALLOWED_EMAIL_DOMAIN' => 'SAC.EDU.PH',
            'PDF_TEMPLATE_PATH' => 'templates/certificate_base.pdf',
        ], dirname(__DIR__));

        self::assertSame('SAC Portal', $config->getString('APP_NAME', 'Fallback'));
        self::assertSame('Fallback', $config->getString('MISSING_STR', 'Fallback'));

        self::assertSame(15, $config->getInt('OTP_EXPIRY_MINUTES', 10));
        self::assertSame(10, $config->getInt('BAD_INT', 10));
        self::assertSame(7, $config->getInt('MISSING_INT', 7));

        self::assertSame(98.5, $config->getFloat('PDF_NAME_Y', 90.0));
        self::assertSame(90.0, $config->getFloat('BAD_FLOAT', 90.0));
        self::assertSame(12.25, $config->getFloat('MISSING_FLOAT', 12.25));

        self::assertTrue($config->getBool('FLAG_TRUE_1'));
        self::assertTrue($config->getBool('FLAG_TRUE_2'));
        self::assertTrue($config->getBool('FLAG_TRUE_3'));
        self::assertTrue($config->getBool('FLAG_TRUE_4'));
        self::assertFalse($config->getBool('FLAG_FALSE_1', true));
        self::assertFalse($config->getBool('FLAG_FALSE_2', true));
        self::assertFalse($config->getBool('FLAG_FALSE_3', true));
        self::assertFalse($config->getBool('FLAG_FALSE_4', true));
        self::assertTrue($config->getBool('MISSING_BOOL', true));

        self::assertSame('https://certs.sac.edu.ph', $config->appUrl());
        self::assertSame('sac.edu.ph', $config->allowedDomain());
        self::assertSame(dirname(__DIR__), $config->rootDir());
        self::assertStringEndsWith('certificate_base.pdf', $config->templatePath());
        self::assertSame(
            dirname(__DIR__) . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'generated',
            $config->generatedDir()
        );

        // Default domain when ALLOWED_EMAIL_DOMAIN is omitted
        $defaultConfig = Config::fromArray([], dirname(__DIR__));
        self::assertSame('sac.edu.ph', $defaultConfig->allowedDomain());
    }

    public function testGetRgbParsesClampsAndFallsBackToDefault(): void
    {
        $config = Config::fromArray([
            'COLOR_VALID' => '15, 23, 42',
            'COLOR_CLAMP' => '-25, 300, 128',
            'COLOR_SHORT' => '15,23',
            'COLOR_BAD' => 'red,green,blue',
        ], dirname(__DIR__));

        self::assertSame([15, 23, 42], $config->getRgb('COLOR_VALID'));
        self::assertSame([0, 255, 128], $config->getRgb('COLOR_CLAMP'));
        self::assertSame([1, 2, 3], $config->getRgb('COLOR_SHORT', [1, 2, 3]));
        self::assertSame([4, 5, 6], $config->getRgb('COLOR_BAD', [4, 5, 6]));
        self::assertSame([7, 8, 9], $config->getRgb('COLOR_MISSING', [7, 8, 9]));
    }

    public function testPdfLayoutDefaultsMatchCalibratedSacTemplate(): void
    {
        $config = Config::fromArray([], dirname(__DIR__));
        $layout = $config->pdfLayout();

        self::assertFalse($layout['debug_grid']);
        self::assertFalse($layout['show_award']);
        self::assertFalse($layout['show_date']);
        self::assertSame('Times', $layout['font_family']);
        self::assertSame(93.0, $layout['name_y']);
        self::assertSame(28.0, $layout['name_font_size']);
        self::assertSame([11, 46, 89], $layout['name_color']);
        self::assertSame(126.0, $layout['award_y']);
        self::assertSame(16.0, $layout['award_font_size']);
        self::assertSame([30, 58, 138], $layout['award_color']);
        self::assertSame(146.0, $layout['date_y']);
        self::assertSame(12.0, $layout['date_font_size']);
        self::assertSame([71, 85, 105], $layout['date_color']);
        self::assertSame(214.0, $layout['code_x']);
        self::assertSame(201.0, $layout['code_y']);
        self::assertSame(8.5, $layout['code_font_size']);
        self::assertSame([71, 85, 105], $layout['code_color']);
        self::assertSame(239.0, $layout['qr_x']);
        self::assertSame(172.0, $layout['qr_y']);
        self::assertSame(26.0, $layout['qr_size']);
    }

    public function testPdfLayoutRespectsCustomEnvOverridesIncludingShowAwardAndShowDate(): void
    {
        $config = Config::fromArray([
            'PDF_DEBUG_GRID' => 'true',
            'PDF_SHOW_AWARD' => 'true',
            'PDF_SHOW_DATE' => 'true',
            'PDF_FONT_FAMILY' => 'Helvetica',
            'PDF_NAME_Y' => '101.5',
            'PDF_NAME_FONT_SIZE' => '30',
            'PDF_NAME_COLOR' => '10,20,30',
            'PDF_AWARD_Y' => '130',
            'PDF_AWARD_FONT_SIZE' => '18',
            'PDF_AWARD_COLOR' => '40,50,60',
            'PDF_DATE_Y' => '150',
            'PDF_DATE_FONT_SIZE' => '13',
            'PDF_DATE_COLOR' => '70,80,90',
            'PDF_CODE_X' => '22',
            'PDF_CODE_Y' => '190',
            'PDF_CODE_FONT_SIZE' => '10',
            'PDF_CODE_COLOR' => '100,110,120',
            'PDF_QR_X' => '250',
            'PDF_QR_Y' => '158',
            'PDF_QR_SIZE' => '28',
        ], dirname(__DIR__));

        $layout = $config->pdfLayout();

        self::assertTrue($layout['debug_grid']);
        self::assertTrue($layout['show_award']);
        self::assertTrue($layout['show_date']);
        self::assertSame('Helvetica', $layout['font_family']);
        self::assertSame(101.5, $layout['name_y']);
        self::assertSame(30.0, $layout['name_font_size']);
        self::assertSame([10, 20, 30], $layout['name_color']);
        self::assertSame(130.0, $layout['award_y']);
        self::assertSame(18.0, $layout['award_font_size']);
        self::assertSame([40, 50, 60], $layout['award_color']);
        self::assertSame(150.0, $layout['date_y']);
        self::assertSame(13.0, $layout['date_font_size']);
        self::assertSame([70, 80, 90], $layout['date_color']);
        self::assertSame(22.0, $layout['code_x']);
        self::assertSame(190.0, $layout['code_y']);
        self::assertSame(10.0, $layout['code_font_size']);
        self::assertSame([100, 110, 120], $layout['code_color']);
        self::assertSame(250.0, $layout['qr_x']);
        self::assertSame(158.0, $layout['qr_y']);
        self::assertSame(28.0, $layout['qr_size']);
    }

    public function testAppSecretThrowsWhenEmpty(): void
    {
        $config = Config::fromArray(['APP_SECRET' => '   '], dirname(__DIR__));

        $this->expectException(RuntimeException::class);
        $config->appSecret();
    }

    public function testAppSecretReturnsConfiguredSecret(): void
    {
        $secret = '0123456789abcdef0123456789abcdef';
        $config = Config::fromArray(['APP_SECRET' => $secret], dirname(__DIR__));

        self::assertSame($secret, $config->appSecret());
    }
}
