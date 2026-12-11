<?php

declare(strict_types=1);

namespace App;

use Dotenv\Dotenv;
use RuntimeException;

final class Config
{
    private static ?self $instance = null;

    /**
     * @param array<string, string> $values
     */
    private function __construct(
        private readonly array $values,
        private readonly string $rootDir,
    ) {
    }

    public static function load(?string $rootDir = null): self
    {
        $resolvedRoot = self::normalizeRootDir($rootDir ?? dirname(__DIR__));

        if (self::$instance !== null && self::$instance->rootDir === $resolvedRoot) {
            return self::$instance;
        }

        $loaded = [];
        if (is_dir($resolvedRoot) && class_exists(Dotenv::class)) {
            $loaded = Dotenv::createImmutable($resolvedRoot)->safeLoad();
        }

        $values = self::collectEnvironmentValues($loaded);
        $instance = new self($values, $resolvedRoot);

        $timezone = $instance->getString('APP_TIMEZONE', '');
        if ($timezone !== '' && in_array($timezone, \DateTimeZone::listIdentifiers(), true)) {
            date_default_timezone_set($timezone);
        }

        self::$instance = $instance;

        return $instance;
    }

    /**
     * @param array<string, mixed> $values
     */
    public static function fromArray(array $values, string $rootDir): self
    {
        $normalized = [];
        foreach ($values as $key => $value) {
            $stringKey = (string) $key;
            $normalized[$stringKey] = self::stringifyValue($value);
        }

        return new self($normalized, self::normalizeRootDir($rootDir));
    }

    public static function reset(): void
    {
        self::$instance = null;
    }

    public function getString(string $key, string $default = ''): string
    {
        if (!array_key_exists($key, $this->values)) {
            return $default;
        }

        $trimmed = trim($this->values[$key]);

        return $trimmed === '' ? $default : $trimmed;
    }

    public function getInt(string $key, int $default = 0): int
    {
        if (!array_key_exists($key, $this->values)) {
            return $default;
        }

        $raw = trim($this->values[$key]);
        if ($raw === '') {
            return $default;
        }

        $parsed = filter_var($raw, FILTER_VALIDATE_INT);

        return $parsed === false ? $default : $parsed;
    }

    public function getFloat(string $key, float $default = 0.0): float
    {
        if (!array_key_exists($key, $this->values)) {
            return $default;
        }

        $raw = trim($this->values[$key]);
        if ($raw === '') {
            return $default;
        }

        $parsed = filter_var($raw, FILTER_VALIDATE_FLOAT);

        return $parsed === false ? $default : (float) $parsed;
    }

    public function getBool(string $key, bool $default = false): bool
    {
        if (!array_key_exists($key, $this->values)) {
            return $default;
        }

        $normalized = strtolower(trim($this->values[$key]));
        if ($normalized === '') {
            return $default;
        }

        return match ($normalized) {
            '1', 'true', 'yes', 'on' => true,
            '0', 'false', 'no', 'off' => false,
            default => $default,
        };
    }

    /**
     * @param array<int, int> $default
     * @return array{0: int, 1: int, 2: int}
     */
    public function getRgb(string $key, array $default = [15, 23, 42]): array
    {
        $fallback = self::normalizeRgbTriplet($default);

        if (!array_key_exists($key, $this->values)) {
            return $fallback;
        }

        $raw = trim($this->values[$key]);
        if ($raw === '') {
            return $fallback;
        }

        $parts = array_map('trim', explode(',', $raw));
        if (count($parts) !== 3) {
            return $fallback;
        }

        $channels = [];
        foreach ($parts as $part) {
            $parsed = filter_var($part, FILTER_VALIDATE_INT);
            if ($parsed === false) {
                return $fallback;
            }
            $channels[] = self::clampRgbChannel($parsed);
        }

        return [$channels[0], $channels[1], $channels[2]];
    }

    public function rootDir(): string
    {
        return $this->rootDir;
    }

    public function templatePath(): string
    {
        $configured = $this->getString('PDF_TEMPLATE_PATH', 'templates/certificate_base.pdf');

        if (self::isAbsolutePath($configured)) {
            return $configured;
        }

        $relative = str_replace(['/', '\\'], DIRECTORY_SEPARATOR, ltrim($configured, '/\\'));

        return $this->rootDir . DIRECTORY_SEPARATOR . $relative;
    }

    public function generatedDir(): string
    {
        return $this->rootDir . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'generated';
    }

    public function appUrl(): string
    {
        return rtrim($this->getString('APP_URL', 'http://localhost:8000'), '/');
    }

    public function appSecret(): string
    {
        $secret = $this->getString('APP_SECRET', '');
        if ($secret === '') {
            throw new RuntimeException('APP_SECRET environment variable is required and cannot be empty.');
        }

        return $secret;
    }

    public function allowedDomain(): string
    {
        $domain = strtolower(ltrim($this->getString('ALLOWED_EMAIL_DOMAIN', Validator::ALLOWED_DOMAIN), '@'));

        return $domain === '' ? Validator::ALLOWED_DOMAIN : $domain;
    }

    /**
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
    public function pdfLayout(): array
    {
        return [
            'debug_grid' => $this->getBool('PDF_DEBUG_GRID', false),
            'show_award' => $this->getBool('PDF_SHOW_AWARD', false),
            'show_date' => $this->getBool('PDF_SHOW_DATE', false),
            'font_family' => $this->getString('PDF_FONT_FAMILY', 'Times'),
            'name_y' => $this->getFloat('PDF_NAME_Y', 93.0),
            'name_font_size' => $this->getFloat('PDF_NAME_FONT_SIZE', 28.0),
            'name_color' => $this->getRgb('PDF_NAME_COLOR', [11, 46, 89]),
            'award_y' => $this->getFloat('PDF_AWARD_Y', 126.0),
            'award_font_size' => $this->getFloat('PDF_AWARD_FONT_SIZE', 16.0),
            'award_color' => $this->getRgb('PDF_AWARD_COLOR', [30, 58, 138]),
            'date_y' => $this->getFloat('PDF_DATE_Y', 146.0),
            'date_font_size' => $this->getFloat('PDF_DATE_FONT_SIZE', 12.0),
            'date_color' => $this->getRgb('PDF_DATE_COLOR', [71, 85, 105]),
            'code_x' => $this->getFloat('PDF_CODE_X', 214.0),
            'code_y' => $this->getFloat('PDF_CODE_Y', 201.0),
            'code_font_size' => $this->getFloat('PDF_CODE_FONT_SIZE', 8.5),
            'code_color' => $this->getRgb('PDF_CODE_COLOR', [71, 85, 105]),
            'qr_x' => $this->getFloat('PDF_QR_X', 239.0),
            'qr_y' => $this->getFloat('PDF_QR_Y', 172.0),
            'qr_size' => $this->getFloat('PDF_QR_SIZE', 26.0),
        ];
    }

    /**
     * @param array<string, mixed> $loaded
     * @return array<string, string>
     */
    private static function collectEnvironmentValues(array $loaded): array
    {
        $values = [];

        $processEnv = getenv();
        if (is_array($processEnv)) {
            foreach ($processEnv as $key => $value) {
                $values[(string) $key] = (string) $value;
            }
        }

        foreach ($_SERVER as $key => $value) {
            if (is_scalar($value)) {
                $values[(string) $key] = (string) $value;
            }
        }

        foreach ($_ENV as $key => $value) {
            if (is_scalar($value)) {
                $values[(string) $key] = (string) $value;
            }
        }

        foreach ($loaded as $key => $value) {
            $stringKey = (string) $key;
            if (!array_key_exists($stringKey, $values)) {
                $values[$stringKey] = self::stringifyValue($value);
            }
        }

        return $values;
    }

    private static function stringifyValue(mixed $value): string
    {
        if (is_bool($value)) {
            return $value ? 'true' : 'false';
        }

        if (is_scalar($value)) {
            return (string) $value;
        }

        if (is_array($value)) {
            $scalars = array_filter($value, static fn (mixed $item): bool => is_scalar($item));
            if (count($scalars) === count($value)) {
                return implode(',', array_map(static fn (mixed $item): string => (string) $item, $scalars));
            }
        }

        return '';
    }

    private static function normalizeRootDir(string $rootDir): string
    {
        $trimmed = rtrim($rootDir, '/\\');

        return $trimmed === '' ? $rootDir : $trimmed;
    }

    private static function isAbsolutePath(string $path): bool
    {
        if ($path === '') {
            return false;
        }

        if ($path[0] === '/' || $path[0] === '\\') {
            return true;
        }

        return preg_match('/^[A-Za-z]:[\/\\\\]/', $path) === 1;
    }

    private static function clampRgbChannel(int $value): int
    {
        return max(0, min(255, $value));
    }

    /**
     * @param array<int, int> $rgb
     * @return array{0: int, 1: int, 2: int}
     */
    private static function normalizeRgbTriplet(array $rgb): array
    {
        $r = isset($rgb[0]) ? self::clampRgbChannel((int) $rgb[0]) : 15;
        $g = isset($rgb[1]) ? self::clampRgbChannel((int) $rgb[1]) : 23;
        $b = isset($rgb[2]) ? self::clampRgbChannel((int) $rgb[2]) : 42;

        return [$r, $g, $b];
    }
}
