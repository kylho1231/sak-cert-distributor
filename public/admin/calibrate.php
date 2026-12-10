<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/vendor/autoload.php';

use App\CertificateBuilder;
use App\Config;
use App\Validator;

Validator::requireAdminAuth(false);

$config = Config::load(dirname(__DIR__, 2));
$timezone = $config->getString('APP_TIMEZONE', 'Asia/Manila');
if ($timezone !== '') {
    @date_default_timezone_set($timezone);
}

/**
 * Parses and clamps a numeric GET override parameter.
 */
$readFloatParam = static function (string $key, float $min, float $max): ?float {
    if (!isset($_GET[$key]) || !is_scalar($_GET[$key])) {
        return null;
    }
    $raw = trim((string) $_GET[$key]);
    if ($raw === '') {
        return null;
    }
    $parsed = filter_var($raw, FILTER_VALIDATE_FLOAT);
    if ($parsed === false || !is_finite((float) $parsed)) {
        return null;
    }
    return max($min, min($max, (float) $parsed));
};

/**
 * Parses an RGB triplet ("R,G,B") or hex color ("#RRGGBB") GET parameter into "R,G,B".
 */
$readColorParam = static function (string $key): ?string {
    if (!isset($_GET[$key]) || !is_string($_GET[$key])) {
        return null;
    }
    $raw = trim($_GET[$key]);
    if ($raw === '') {
        return null;
    }
    if (preg_match('/^#?([0-9a-fA-F]{6})$/', $raw, $m) === 1) {
        $hex = $m[1];
        return sprintf(
            '%d,%d,%d',
            hexdec(substr($hex, 0, 2)),
            hexdec(substr($hex, 2, 2)),
            hexdec(substr($hex, 4, 2))
        );
    }
    $parts = array_map('trim', explode(',', $raw));
    if (count($parts) !== 3) {
        return null;
    }
    $channels = [];
    foreach ($parts as $part) {
        $val = filter_var($part, FILTER_VALIDATE_INT);
        if ($val === false) {
            return null;
        }
        $channels[] = max(0, min(255, $val));
    }
    return implode(',', $channels);
};

// PDF Streaming Mode
if (isset($_GET['render']) && $_GET['render'] === 'pdf') {
    $overrides = [];

    $floatBounds = [
        'name_y'          => [0.0, 400.0],
        'name_font_size'  => [8.0, 72.0],
        'award_y'         => [0.0, 400.0],
        'award_font_size' => [8.0, 60.0],
        'date_y'          => [0.0, 400.0],
        'date_font_size'  => [6.0, 48.0],
        'code_x'          => [0.0, 400.0],
        'code_y'          => [0.0, 400.0],
        'code_font_size'  => [6.0, 32.0],
        'qr_x'            => [0.0, 400.0],
        'qr_y'            => [0.0, 400.0],
        'qr_size'         => [10.0, 120.0],
    ];

    foreach ($floatBounds as $paramKey => [$minVal, $maxVal]) {
        $val = $readFloatParam($paramKey, $minVal, $maxVal);
        if ($val !== null) {
            $overrides[$paramKey] = $val;
        }
    }

    foreach (['name_color', 'award_color', 'date_color', 'code_color'] as $colorKey) {
        $colorVal = $readColorParam($colorKey);
        if ($colorVal !== null) {
            $overrides[$colorKey] = $colorVal;
        }
    }

    if (isset($_GET['font_family']) && is_string($_GET['font_family'])) {
        $fontCandidate = trim($_GET['font_family']);
        if (in_array(strtolower($fontCandidate), ['helvetica', 'arial', 'times', 'courier'], true)) {
            $overrides['font_family'] = $fontCandidate;
        }
    }

    if (isset($_GET['sample_name']) && is_string($_GET['sample_name'])) {
        $cleanName = Validator::sanitizeText($_GET['sample_name'], 160);
        if ($cleanName !== '') {
            $overrides['sample_name'] = $cleanName;
        }
    }

    if (isset($_GET['sample_award']) && is_string($_GET['sample_award'])) {
        $cleanAward = Validator::sanitizeText($_GET['sample_award'], 180);
        if ($cleanAward !== '') {
            $overrides['sample_award'] = $cleanAward;
        }
    }

    if (isset($_GET['sample_date']) && is_string($_GET['sample_date'])) {
        $cleanDate = Validator::sanitizeText($_GET['sample_date'], 40);
        if ($cleanDate !== '') {
            $overrides['sample_date'] = $cleanDate;
        }
    }

    $gridEnabled = true;
    if (isset($_GET['grid']) && is_scalar($_GET['grid'])) {
        $gridRaw = strtolower(trim((string) $_GET['grid']));
        $gridEnabled = !in_array($gridRaw, ['0', 'false', 'off', 'no'], true);
    }
    $overrides['grid'] = $gridEnabled;

    if (isset($_GET['show_award']) && is_scalar($_GET['show_award'])) {
        $awardRaw = strtolower(trim((string) $_GET['show_award']));
        if (in_array($awardRaw, ['1', 'true', 'on', 'yes'], true)) {
            $overrides['show_award'] = true;
        } elseif (in_array($awardRaw, ['0', 'false', 'off', 'no'], true)) {
            $overrides['show_award'] = false;
        }
    }

    if (isset($_GET['show_date']) && is_scalar($_GET['show_date'])) {
        $dateRaw = strtolower(trim((string) $_GET['show_date']));
        if (in_array($dateRaw, ['1', 'true', 'on', 'yes'], true)) {
            $overrides['show_date'] = true;
        } elseif (in_array($dateRaw, ['0', 'false', 'off', 'no'], true)) {
            $overrides['show_date'] = false;
        }
    }

    try {
        $builder = new CertificateBuilder($config);
        $pdfBytes = $builder->buildCalibrationSample($overrides);

        header('Content-Type: application/pdf');
        header('Content-Disposition: inline; filename="SAC-Calibration-Preview.pdf"');
        header('Content-Length: ' . strlen($pdfBytes));
        header('X-Content-Type-Options: nosniff');
        header('X-Frame-Options: SAMEORIGIN');
        header('Cache-Control: private, no-store, no-cache, must-revalidate, max-age=0');
        echo $pdfBytes;
        exit;
    } catch (\Throwable $e) {
        error_log('[admin/calibrate.php] Calibration PDF render failed: ' . $e->getMessage());
        http_response_code(500);
        header('Content-Type: text/plain; charset=utf-8');
        header('Cache-Control: no-store');
        echo 'Unable to render calibration PDF preview. Verify templates/certificate_base.pdf exists and is readable.';
        exit;
    }
}

// Interactive UI Mode
header('X-Frame-Options: SAMEORIGIN');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: strict-origin-when-cross-origin');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

$appName = $config->getString('APP_NAME', 'SAC Academic Certificate Portal');
$csrfToken = Validator::csrfToken();
$adminUsername = isset($_SESSION['admin_username']) && is_string($_SESSION['admin_username'])
    ? $_SESSION['admin_username']
    : 'admin';

$layout = $config->pdfLayout();
$templateDisplayPath = $config->getString('PDF_TEMPLATE_PATH', 'templates/certificate_base.pdf');

/**
 * Converts [R, G, B] to #rrggbb hex string.
 *
 * @param array{0: int, 1: int, 2: int} $rgb
 */
$rgbToHex = static function (array $rgb): string {
    return sprintf('#%02x%02x%02x', $rgb[0], $rgb[1], $rgb[2]);
};

/**
 * Converts [R, G, B] to "R,G,B" CSV string.
 *
 * @param array{0: int, 1: int, 2: int} $rgb
 */
$rgbToCsv = static function (array $rgb): string {
    return implode(',', $rgb);
};

$defaults = [
    'show_award'      => (bool) ($layout['show_award'] ?? false),
    'show_date'       => (bool) ($layout['show_date'] ?? false),
    'font_family'     => (string) $layout['font_family'],
    'name_y'          => (float) $layout['name_y'],
    'name_font_size'  => (float) $layout['name_font_size'],
    'name_color'      => $rgbToCsv($layout['name_color']),
    'name_hex'        => $rgbToHex($layout['name_color']),
    'award_y'         => (float) $layout['award_y'],
    'award_font_size' => (float) $layout['award_font_size'],
    'award_color'     => $rgbToCsv($layout['award_color']),
    'award_hex'       => $rgbToHex($layout['award_color']),
    'date_y'          => (float) $layout['date_y'],
    'date_font_size'  => (float) $layout['date_font_size'],
    'date_color'      => $rgbToCsv($layout['date_color']),
    'date_hex'        => $rgbToHex($layout['date_color']),
    'code_x'          => (float) $layout['code_x'],
    'code_y'          => (float) $layout['code_y'],
    'code_font_size'  => (float) $layout['code_font_size'],
    'code_color'      => $rgbToCsv($layout['code_color']),
    'code_hex'        => $rgbToHex($layout['code_color']),
    'qr_x'            => (float) $layout['qr_x'],
    'qr_y'            => (float) $layout['qr_y'],
    'qr_size'         => (float) $layout['qr_size'],
    'sample_name'     => 'Ma. Peñalosa Niño-Dela Cruz',
    'sample_award'    => 'Career Ready: Creating Resumes and Application Letters.',
    'sample_date'     => '2026-08-28',
    'grid'            => true,
];

$initialQuery = http_build_query([
    'render'          => 'pdf',
    'show_award'      => $defaults['show_award'] ? '1' : '0',
    'show_date'       => $defaults['show_date'] ? '1' : '0',
    'font_family'     => $defaults['font_family'],
    'name_y'          => $defaults['name_y'],
    'name_font_size'  => $defaults['name_font_size'],
    'name_color'      => $defaults['name_color'],
    'award_y'         => $defaults['award_y'],
    'award_font_size' => $defaults['award_font_size'],
    'award_color'     => $defaults['award_color'],
    'date_y'          => $defaults['date_y'],
    'date_font_size'  => $defaults['date_font_size'],
    'date_color'      => $defaults['date_color'],
    'code_x'          => $defaults['code_x'],
    'code_y'          => $defaults['code_y'],
    'code_font_size'  => $defaults['code_font_size'],
    'code_color'      => $defaults['code_color'],
    'qr_x'            => $defaults['qr_x'],
    'qr_y'            => $defaults['qr_y'],
    'qr_size'         => $defaults['qr_size'],
    'sample_name'     => $defaults['sample_name'],
    'sample_award'    => $defaults['sample_award'],
    'sample_date'     => $defaults['sample_date'],
    'grid'            => '1',
]);

$initialPdfUrl = 'calibrate.php?' . $initialQuery;
$pageTitle = 'Visual Coordinate Calibrator — ' . $appName;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= Validator::escape($pageTitle) ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=EB+Garamond:wght@500;600;700&family=Inter:wght@400;500;600;700&family=JetBrains+Mono:wght@400;500;600&display=swap" rel="stylesheet">
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    colors: {
                        navy: {
                            DEFAULT: '#1E3A5F',
                            dark: '#162C49',
                            soft: '#E9EEF5'
                        },
                        gold: {
                            DEFAULT: '#A16207',
                            dark: '#854D0E',
                            soft: '#FEF9E7'
                        },
                        verified: {
                            DEFAULT: '#047857',
                            soft: '#ECFDF5'
                        }
                    },
                    fontFamily: {
                        serif: ['"EB Garamond"', 'Georgia', 'serif'],
                        sans: ['Inter', 'system-ui', '-apple-system', 'sans-serif'],
                        mono: ['"JetBrains Mono"', 'ui-monospace', 'SFMono-Regular', 'monospace']
                    }
                }
            }
        };
    </script>
    <style>
        body {
            background-color: #F8FAFC;
            color: #0F172A;
        }
        @media (prefers-reduced-motion: reduce) {
            *, *::before, *::after {
                animation-duration: 0.01ms !important;
                animation-iteration-count: 1 !important;
                transition-duration: 0.01ms !important;
            }
        }
    </style>
</head>
<body class="min-h-screen flex flex-col antialiased font-sans selection:bg-navy/15 selection:text-navy">
    <a href="#main-content" class="sr-only focus:not-sr-only focus:fixed focus:top-3 focus:left-3 focus:z-50 focus:px-4 focus:py-2.5 focus:rounded-md focus:bg-navy focus:text-white focus:text-sm focus:font-semibold focus:shadow-lg">
        Skip to coordinate calibrator
    </a>

    <!-- Institutional Top Accent Rule -->
    <div class="h-1 w-full bg-gradient-to-r from-[#1E3A5F] via-[#A16207] to-[#1E3A5F]" aria-hidden="true"></div>

    <!-- Admin Header -->
    <header class="bg-white border-b border-slate-200 sticky top-0 z-30">
        <div class="max-w-[1440px] mx-auto px-4 sm:px-6 lg:px-8">
            <div class="flex flex-wrap items-center justify-between gap-3 py-3">
                <div class="flex items-center gap-3 min-w-0">
                    <span class="flex items-center justify-center w-10 h-10 rounded-lg bg-navy text-white shrink-0 shadow-sm">
                        <svg class="w-6 h-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path d="M12 3L3 7.5v5.25c0 4.65 3.84 8.95 9 10.25 5.16-1.3 9-5.6 9-10.25V7.5L12 3z" />
                            <path d="M8.5 11.75L12 10l3.5 1.75" stroke="#FCD34D" />
                            <path d="M9.5 15h5" stroke="#FCD34D" />
                        </svg>
                    </span>
                    <div class="min-w-0">
                        <p class="font-serif text-lg sm:text-xl font-bold text-slate-900 leading-tight truncate">
                            <?= Validator::escape($appName) ?>
                        </p>
                        <p class="text-xs font-medium text-slate-600 uppercase tracking-wider">
                            PDF Coordinate Calibrator &middot; Signed in as <span class="font-mono text-navy font-semibold"><?= Validator::escape($adminUsername) ?></span>
                        </p>
                    </div>
                </div>

                <nav aria-label="Admin navigation" class="flex flex-wrap items-center gap-2">
                    <a href="dashboard.php" class="inline-flex items-center gap-2 min-h-[44px] px-3.5 py-2 rounded-lg text-sm font-medium text-slate-700 hover:text-navy hover:bg-slate-100 border border-slate-200 transition-colors duration-200 cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-navy">
                        <svg class="w-4 h-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <rect x="3" y="3" width="7" height="9" rx="1" />
                            <rect x="14" y="3" width="7" height="5" rx="1" />
                            <rect x="14" y="12" width="7" height="9" rx="1" />
                            <rect x="3" y="16" width="7" height="5" rx="1" />
                        </svg>
                        <span>Dashboard</span>
                    </a>
                    <a href="calibrate.php" aria-current="page" class="inline-flex items-center gap-2 min-h-[44px] px-3.5 py-2 rounded-lg text-sm font-semibold bg-navy-soft text-navy border border-navy/25 cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-navy">
                        <svg class="w-4 h-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z" />
                            <line x1="3.27" y1="6.96" x2="12" y2="12.01" />
                            <line x1="12" y1="22.08" x2="12" y2="12" />
                            <line x1="20.73" y1="6.96" x2="12" y2="12.01" />
                        </svg>
                        <span>Coordinate Calibrator</span>
                    </a>
                    <a href="../index.php" class="inline-flex items-center gap-2 min-h-[44px] px-3.5 py-2 rounded-lg text-sm font-medium text-slate-700 hover:text-navy hover:bg-slate-100 border border-slate-200 transition-colors duration-200 cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-navy">
                        <span>Student Portal</span>
                    </a>
                    <form method="POST" action="login.php" class="inline">
                        <input type="hidden" name="csrf_token" value="<?= Validator::escape($csrfToken) ?>">
                        <input type="hidden" name="action" value="logout">
                        <button type="submit" class="inline-flex items-center gap-2 min-h-[44px] px-3.5 py-2 rounded-lg text-sm font-medium text-red-700 hover:text-white hover:bg-red-700 border border-red-200 hover:border-red-700 transition-colors duration-200 cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-red-700">
                            <svg class="w-4 h-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4" />
                                <polyline points="16 17 21 12 16 7" />
                                <line x1="21" y1="12" x2="9" y2="12" />
                            </svg>
                            <span>Sign Out</span>
                        </button>
                    </form>
                </nav>
            </div>
        </div>
    </header>

    <!-- Main Split Workspace -->
    <main id="main-content" class="flex-1 py-6 px-4 sm:px-6 lg:px-8">
        <div class="max-w-[1440px] mx-auto">
            <div class="mb-6 flex flex-wrap items-end justify-between gap-3">
                <div>
                    <h1 class="font-serif text-3xl font-bold text-slate-900 tracking-tight">
                        Visual PDF Coordinate Grid Calibrator
                    </h1>
                    <p class="mt-1 text-sm text-slate-600">
                        Dial in exact millimeter coordinates against <span class="font-mono text-xs font-semibold text-navy bg-navy-soft px-2 py-0.5 rounded"><?= Validator::escape($templateDisplayPath) ?></span>, verify Filipino <span class="font-mono">&Ntilde;/&ntilde;</span> encoding, and copy the resulting <span class="font-mono">.env</span> block.
                    </p>
                </div>
            </div>

            <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">
                <!-- Left Sidebar: Controls & .env Snippet (4 cols) -->
                <section aria-label="Calibration controls" class="lg:col-span-4 space-y-5">
                    <form id="form-calibrate" class="bg-white border border-slate-200 rounded-xl shadow-sm divide-y divide-slate-200">
                        <!-- Sample Data & Grid Toggle -->
                        <div class="p-5 space-y-4">
                            <div class="flex items-center justify-between gap-2">
                                <h2 class="font-serif text-xl font-bold text-slate-900">Sample Data &amp; Grid</h2>
                                <span class="text-[11px] font-mono font-semibold uppercase tracking-wider text-slate-500">Units: mm / pt</span>
                            </div>

                            <div>
                                <label for="sample_name" class="block text-xs font-semibold uppercase tracking-wider text-slate-700 mb-1">
                                    Sample Filipino Name (Tests &Ntilde;/&ntilde;)
                                </label>
                                <input
                                    id="sample_name"
                                    name="sample_name"
                                    type="text"
                                    value="<?= Validator::escape($defaults['sample_name']) ?>"
                                    class="w-full min-h-[42px] px-3 py-2 rounded-lg border border-slate-300 bg-white text-sm text-slate-900 focus:outline-none focus:border-navy focus:ring-2 focus:ring-navy/25"
                                >
                            </div>

                            <div>
                                <label for="sample_award" class="block text-xs font-semibold uppercase tracking-wider text-slate-700 mb-1">
                                    Sample Award Title
                                </label>
                                <input
                                    id="sample_award"
                                    name="sample_award"
                                    type="text"
                                    value="<?= Validator::escape($defaults['sample_award']) ?>"
                                    class="w-full min-h-[42px] px-3 py-2 rounded-lg border border-slate-300 bg-white text-sm text-slate-900 focus:outline-none focus:border-navy focus:ring-2 focus:ring-navy/25"
                                >
                            </div>

                            <div class="grid grid-cols-2 gap-3">
                                <div>
                                    <label for="sample_date" class="block text-xs font-semibold uppercase tracking-wider text-slate-700 mb-1">
                                        Sample Date
                                    </label>
                                    <input
                                        id="sample_date"
                                        name="sample_date"
                                        type="date"
                                        value="<?= Validator::escape($defaults['sample_date']) ?>"
                                        class="w-full min-h-[42px] px-3 py-2 rounded-lg border border-slate-300 bg-white font-mono text-xs text-slate-900 focus:outline-none focus:border-navy focus:ring-2 focus:ring-navy/25"
                                    >
                                </div>
                                <div>
                                    <label for="font_family" class="block text-xs font-semibold uppercase tracking-wider text-slate-700 mb-1">
                                        PDF Core Font
                                    </label>
                                    <select
                                        id="font_family"
                                        name="font_family"
                                        class="w-full min-h-[42px] px-3 py-2 rounded-lg border border-slate-300 bg-white text-sm text-slate-900 cursor-pointer focus:outline-none focus:border-navy focus:ring-2 focus:ring-navy/25"
                                    >
                                        <?php foreach (['Helvetica', 'Times', 'Courier'] as $fontOpt): ?>
                                            <option value="<?= Validator::escape($fontOpt) ?>" <?= strcasecmp($defaults['font_family'], $fontOpt) === 0 ? 'selected' : '' ?>>
                                                <?= Validator::escape($fontOpt) ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                            </div>

                            <div class="rounded-lg border border-slate-200 bg-slate-50 px-3.5 py-2.5">
                                <label for="toggle_grid" class="flex items-center justify-between gap-3 cursor-pointer">
                                    <span class="text-sm font-semibold text-slate-800">Overlay 10mm Ruler Grid &amp; Crosshairs</span>
                                    <input
                                        id="toggle_grid"
                                        name="grid"
                                        type="checkbox"
                                        checked
                                        class="h-4 w-4 rounded border-slate-300 text-navy cursor-pointer focus:ring-2 focus:ring-navy"
                                    >
                                </label>
                            </div>
                        </div>

                        <!-- Recipient Name Layout -->
                        <div class="p-5 space-y-3">
                            <h3 class="text-xs font-bold uppercase tracking-wider text-navy">Recipient Name (Centered)</h3>
                            <div class="grid grid-cols-3 gap-2.5">
                                <div>
                                    <label for="name_y" class="block text-xs font-medium text-slate-700 mb-1">Y (mm)</label>
                                    <input id="name_y" name="name_y" type="number" step="0.5" min="0" max="400" value="<?= Validator::escape((string) $defaults['name_y']) ?>" class="w-full min-h-[40px] px-2.5 py-1.5 rounded-lg border border-slate-300 font-mono text-xs text-slate-900 focus:outline-none focus:border-navy focus:ring-2 focus:ring-navy/25">
                                </div>
                                <div>
                                    <label for="name_font_size" class="block text-xs font-medium text-slate-700 mb-1">Size (pt)</label>
                                    <input id="name_font_size" name="name_font_size" type="number" step="0.5" min="8" max="72" value="<?= Validator::escape((string) $defaults['name_font_size']) ?>" class="w-full min-h-[40px] px-2.5 py-1.5 rounded-lg border border-slate-300 font-mono text-xs text-slate-900 focus:outline-none focus:border-navy focus:ring-2 focus:ring-navy/25">
                                </div>
                                <div>
                                    <label for="name_color" class="block text-xs font-medium text-slate-700 mb-1">RGB Color</label>
                                    <div class="flex items-center gap-1.5">
                                        <input id="name_color_picker" type="color" value="<?= Validator::escape($defaults['name_hex']) ?>" aria-label="Pick recipient name color" data-rgb-target="name_color" class="h-[40px] w-9 p-0.5 rounded border border-slate-300 bg-white cursor-pointer shrink-0">
                                        <input id="name_color" name="name_color" type="text" value="<?= Validator::escape($defaults['name_color']) ?>" data-picker-target="name_color_picker" class="w-full min-h-[40px] px-2 py-1.5 rounded-lg border border-slate-300 font-mono text-[11px] text-slate-900 focus:outline-none focus:border-navy focus:ring-2 focus:ring-navy/25">
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Award Title Layout -->
                        <div class="p-5 space-y-3">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <h3 class="text-xs font-bold uppercase tracking-wider text-navy">Award Title (Centered)</h3>
                                <label for="toggle_show_award" class="inline-flex items-center gap-2 text-xs font-semibold text-slate-700 cursor-pointer select-none">
                                    <input
                                        id="toggle_show_award"
                                        name="show_award"
                                        type="checkbox"
                                        <?= $defaults['show_award'] ? 'checked' : '' ?>
                                        class="h-4 w-4 rounded border-slate-300 text-navy cursor-pointer focus:ring-2 focus:ring-navy"
                                    >
                                    <span>Stamp Award Title Overlay</span>
                                </label>
                            </div>
                            <div id="award-controls-grid" class="grid grid-cols-3 gap-2.5 transition-opacity duration-200 <?= $defaults['show_award'] ? '' : 'opacity-60' ?>">
                                <div>
                                    <label for="award_y" class="block text-xs font-medium text-slate-700 mb-1">Y (mm)</label>
                                    <input id="award_y" name="award_y" type="number" step="0.5" min="0" max="400" value="<?= Validator::escape((string) $defaults['award_y']) ?>" class="w-full min-h-[40px] px-2.5 py-1.5 rounded-lg border border-slate-300 font-mono text-xs text-slate-900 focus:outline-none focus:border-navy focus:ring-2 focus:ring-navy/25">
                                </div>
                                <div>
                                    <label for="award_font_size" class="block text-xs font-medium text-slate-700 mb-1">Size (pt)</label>
                                    <input id="award_font_size" name="award_font_size" type="number" step="0.5" min="8" max="60" value="<?= Validator::escape((string) $defaults['award_font_size']) ?>" class="w-full min-h-[40px] px-2.5 py-1.5 rounded-lg border border-slate-300 font-mono text-xs text-slate-900 focus:outline-none focus:border-navy focus:ring-2 focus:ring-navy/25">
                                </div>
                                <div>
                                    <label for="award_color" class="block text-xs font-medium text-slate-700 mb-1">RGB Color</label>
                                    <div class="flex items-center gap-1.5">
                                        <input id="award_color_picker" type="color" value="<?= Validator::escape($defaults['award_hex']) ?>" aria-label="Pick award title color" data-rgb-target="award_color" class="h-[40px] w-9 p-0.5 rounded border border-slate-300 bg-white cursor-pointer shrink-0">
                                        <input id="award_color" name="award_color" type="text" value="<?= Validator::escape($defaults['award_color']) ?>" data-picker-target="award_color_picker" class="w-full min-h-[40px] px-2 py-1.5 rounded-lg border border-slate-300 font-mono text-[11px] text-slate-900 focus:outline-none focus:border-navy focus:ring-2 focus:ring-navy/25">
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Issue Date Layout -->
                        <div class="p-5 space-y-3">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <h3 class="text-xs font-bold uppercase tracking-wider text-navy">Issue / Event Date (Centered)</h3>
                                <label for="toggle_show_date" class="inline-flex items-center gap-2 text-xs font-semibold text-slate-700 cursor-pointer select-none">
                                    <input
                                        id="toggle_show_date"
                                        name="show_date"
                                        type="checkbox"
                                        <?= $defaults['show_date'] ? 'checked' : '' ?>
                                        class="h-4 w-4 rounded border-slate-300 text-navy cursor-pointer focus:ring-2 focus:ring-navy"
                                    >
                                    <span>Stamp Issue Date Overlay</span>
                                </label>
                            </div>
                            <div id="date-controls-grid" class="grid grid-cols-3 gap-2.5 transition-opacity duration-200 <?= $defaults['show_date'] ? '' : 'opacity-60' ?>">
                                <div>
                                    <label for="date_y" class="block text-xs font-medium text-slate-700 mb-1">Y (mm)</label>
                                    <input id="date_y" name="date_y" type="number" step="0.5" min="0" max="400" value="<?= Validator::escape((string) $defaults['date_y']) ?>" class="w-full min-h-[40px] px-2.5 py-1.5 rounded-lg border border-slate-300 font-mono text-xs text-slate-900 focus:outline-none focus:border-navy focus:ring-2 focus:ring-navy/25">
                                </div>
                                <div>
                                    <label for="date_font_size" class="block text-xs font-medium text-slate-700 mb-1">Size (pt)</label>
                                    <input id="date_font_size" name="date_font_size" type="number" step="0.5" min="6" max="48" value="<?= Validator::escape((string) $defaults['date_font_size']) ?>" class="w-full min-h-[40px] px-2.5 py-1.5 rounded-lg border border-slate-300 font-mono text-xs text-slate-900 focus:outline-none focus:border-navy focus:ring-2 focus:ring-navy/25">
                                </div>
                                <div>
                                    <label for="date_color" class="block text-xs font-medium text-slate-700 mb-1">RGB Color</label>
                                    <div class="flex items-center gap-1.5">
                                        <input id="date_color_picker" type="color" value="<?= Validator::escape($defaults['date_hex']) ?>" aria-label="Pick issue date color" data-rgb-target="date_color" class="h-[40px] w-9 p-0.5 rounded border border-slate-300 bg-white cursor-pointer shrink-0">
                                        <input id="date_color" name="date_color" type="text" value="<?= Validator::escape($defaults['date_color']) ?>" data-picker-target="date_color_picker" class="w-full min-h-[40px] px-2 py-1.5 rounded-lg border border-slate-300 font-mono text-[11px] text-slate-900 focus:outline-none focus:border-navy focus:ring-2 focus:ring-navy/25">
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Certificate Code Layout -->
                        <div class="p-5 space-y-3">
                            <h3 class="text-xs font-bold uppercase tracking-wider text-navy">Certificate Code (Left-Aligned)</h3>
                            <div class="grid grid-cols-2 gap-2.5">
                                <div>
                                    <label for="code_x" class="block text-xs font-medium text-slate-700 mb-1">X (mm)</label>
                                    <input id="code_x" name="code_x" type="number" step="0.5" min="0" max="400" value="<?= Validator::escape((string) $defaults['code_x']) ?>" class="w-full min-h-[40px] px-2.5 py-1.5 rounded-lg border border-slate-300 font-mono text-xs text-slate-900 focus:outline-none focus:border-navy focus:ring-2 focus:ring-navy/25">
                                </div>
                                <div>
                                    <label for="code_y" class="block text-xs font-medium text-slate-700 mb-1">Y (mm)</label>
                                    <input id="code_y" name="code_y" type="number" step="0.5" min="0" max="400" value="<?= Validator::escape((string) $defaults['code_y']) ?>" class="w-full min-h-[40px] px-2.5 py-1.5 rounded-lg border border-slate-300 font-mono text-xs text-slate-900 focus:outline-none focus:border-navy focus:ring-2 focus:ring-navy/25">
                                </div>
                                <div>
                                    <label for="code_font_size" class="block text-xs font-medium text-slate-700 mb-1">Size (pt)</label>
                                    <input id="code_font_size" name="code_font_size" type="number" step="0.5" min="6" max="32" value="<?= Validator::escape((string) $defaults['code_font_size']) ?>" class="w-full min-h-[40px] px-2.5 py-1.5 rounded-lg border border-slate-300 font-mono text-xs text-slate-900 focus:outline-none focus:border-navy focus:ring-2 focus:ring-navy/25">
                                </div>
                                <div>
                                    <label for="code_color" class="block text-xs font-medium text-slate-700 mb-1">RGB Color</label>
                                    <div class="flex items-center gap-1.5">
                                        <input id="code_color_picker" type="color" value="<?= Validator::escape($defaults['code_hex']) ?>" aria-label="Pick certificate code color" data-rgb-target="code_color" class="h-[40px] w-9 p-0.5 rounded border border-slate-300 bg-white cursor-pointer shrink-0">
                                        <input id="code_color" name="code_color" type="text" value="<?= Validator::escape($defaults['code_color']) ?>" data-picker-target="code_color_picker" class="w-full min-h-[40px] px-2 py-1.5 rounded-lg border border-slate-300 font-mono text-[11px] text-slate-900 focus:outline-none focus:border-navy focus:ring-2 focus:ring-navy/25">
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- QR Code Seal Layout -->
                        <div class="p-5 space-y-3">
                            <h3 class="text-xs font-bold uppercase tracking-wider text-navy">Verification QR Seal</h3>
                            <div class="grid grid-cols-3 gap-2.5">
                                <div>
                                    <label for="qr_x" class="block text-xs font-medium text-slate-700 mb-1">X (mm)</label>
                                    <input id="qr_x" name="qr_x" type="number" step="0.5" min="0" max="400" value="<?= Validator::escape((string) $defaults['qr_x']) ?>" class="w-full min-h-[40px] px-2.5 py-1.5 rounded-lg border border-slate-300 font-mono text-xs text-slate-900 focus:outline-none focus:border-navy focus:ring-2 focus:ring-navy/25">
                                </div>
                                <div>
                                    <label for="qr_y" class="block text-xs font-medium text-slate-700 mb-1">Y (mm)</label>
                                    <input id="qr_y" name="qr_y" type="number" step="0.5" min="0" max="400" value="<?= Validator::escape((string) $defaults['qr_y']) ?>" class="w-full min-h-[40px] px-2.5 py-1.5 rounded-lg border border-slate-300 font-mono text-xs text-slate-900 focus:outline-none focus:border-navy focus:ring-2 focus:ring-navy/25">
                                </div>
                                <div>
                                    <label for="qr_size" class="block text-xs font-medium text-slate-700 mb-1">Size (mm)</label>
                                    <input id="qr_size" name="qr_size" type="number" step="0.5" min="10" max="120" value="<?= Validator::escape((string) $defaults['qr_size']) ?>" class="w-full min-h-[40px] px-2.5 py-1.5 rounded-lg border border-slate-300 font-mono text-xs text-slate-900 focus:outline-none focus:border-navy focus:ring-2 focus:ring-navy/25">
                                </div>
                            </div>
                        </div>

                        <!-- Action Buttons -->
                        <div class="p-5 flex flex-wrap items-center gap-2.5 bg-slate-50/70 rounded-b-xl">
                            <button
                                id="btn-refresh-preview"
                                type="submit"
                                class="flex-1 inline-flex items-center justify-center gap-2 min-h-[44px] px-4 py-2 rounded-lg bg-navy hover:bg-navy-dark text-white font-semibold text-sm shadow-sm transition-colors duration-200 cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-navy focus-visible:ring-offset-2"
                            >
                                <svg class="w-4 h-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                    <polyline points="23 4 23 10 17 10" />
                                    <polyline points="1 20 1 14 7 14" />
                                    <path d="M3.51 9a9 9 0 0 1 14.85-3.36L23 10M1 14l4.64 4.36A9 9 0 0 0 20.49 15" />
                                </svg>
                                <span>Refresh Preview</span>
                            </button>

                            <button
                                id="btn-reset-defaults"
                                type="button"
                                class="inline-flex items-center justify-center gap-1.5 min-h-[44px] px-3.5 py-2 rounded-lg border border-slate-300 bg-white hover:bg-slate-50 text-slate-800 font-medium text-sm transition-colors duration-200 cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-navy"
                            >
                                <span>Reset to .env Defaults</span>
                            </button>
                        </div>
                    </form>

                    <!-- Live .env Calibration Snippet Card -->
                    <div class="bg-white border border-slate-200 rounded-xl shadow-sm overflow-hidden">
                        <div class="px-5 py-3.5 border-b border-slate-200 flex items-center justify-between gap-2">
                            <div>
                                <h2 class="font-serif text-lg font-bold text-slate-900">.env Calibration Snippet</h2>
                                <p class="text-xs text-slate-600">Paste into your <span class="font-mono">.env</span> once alignment looks exact.</p>
                            </div>
                            <button
                                id="btn-copy-env"
                                type="button"
                                class="inline-flex items-center gap-1.5 min-h-[40px] px-3 py-1.5 rounded-lg bg-gold hover:bg-gold-dark text-white text-xs font-semibold transition-colors duration-200 cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-gold focus-visible:ring-offset-2 shrink-0"
                            >
                                <svg class="w-3.5 h-3.5 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                    <rect x="9" y="9" width="13" height="13" rx="2" ry="2" />
                                    <path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1" />
                                </svg>
                                <span id="btn-copy-env-label">Copy Snippet</span>
                            </button>
                        </div>
                        <div class="p-4 bg-slate-900">
                            <pre id="env-snippet" class="font-mono text-xs text-slate-100 leading-relaxed overflow-x-auto select-all"></pre>
                        </div>
                        <div id="copy-status" role="status" aria-live="polite" class="sr-only"></div>
                    </div>
                </section>

                <!-- Right Pane: Live Embedded PDF Preview (8 cols) -->
                <section aria-label="Live PDF certificate preview" class="lg:col-span-8 bg-white border border-slate-200 rounded-xl shadow-sm overflow-hidden flex flex-col">
                    <div class="px-5 py-3.5 border-b border-slate-200 flex flex-wrap items-center justify-between gap-3 bg-slate-50/80">
                        <div class="flex items-center gap-2.5">
                            <span class="flex items-center justify-center w-8 h-8 rounded-lg bg-navy text-white shrink-0">
                                <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                    <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z" />
                                    <polyline points="14 2 14 8 20 8" />
                                </svg>
                            </span>
                            <div>
                                <h2 class="text-sm font-bold text-slate-900">Live Stamped PDF Preview</h2>
                                <p id="preview-status-text" class="text-xs text-slate-600">Rendering 10mm ruler grid overlay...</p>
                            </div>
                        </div>

                        <div class="flex items-center gap-2">
                            <span id="grid-status-pill" class="inline-flex items-center px-2.5 py-1 rounded-full text-xs font-semibold bg-verified-soft text-emerald-900 border border-emerald-200">
                                10mm Grid ON
                            </span>
                            <a
                                id="btn-open-pdf-tab"
                                href="<?= Validator::escape($initialPdfUrl) ?>"
                                target="_blank"
                                rel="noopener noreferrer"
                                class="inline-flex items-center gap-1.5 min-h-[42px] px-3.5 py-2 rounded-lg border border-slate-300 bg-white hover:bg-slate-50 text-slate-800 text-xs font-semibold transition-colors duration-150 cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-navy"
                            >
                                <svg class="w-3.5 h-3.5 text-navy shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                    <path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6" />
                                    <polyline points="15 3 21 3 21 9" />
                                    <line x1="10" y1="14" x2="21" y2="3" />
                                </svg>
                                <span>Open PDF in New Tab</span>
                            </a>
                        </div>
                    </div>

                    <div class="relative bg-slate-200/70">
                        <iframe
                            id="pdf-preview-frame"
                            title="Live Certificate Calibration PDF Preview"
                            src="<?= Validator::escape($initialPdfUrl) ?>"
                            class="w-full h-[640px] lg:h-[calc(100vh-14rem)] min-h-[560px] border-0 bg-slate-100"
                        ></iframe>
                    </div>

                    <div class="px-5 py-3 border-t border-slate-200 bg-slate-50 text-xs text-slate-600 flex flex-wrap items-center justify-between gap-2">
                        <div class="flex flex-wrap items-center gap-4">
                            <span class="inline-flex items-center gap-1.5">
                                <span class="w-2.5 h-2.5 rounded-full bg-red-600" aria-hidden="true"></span>
                                <span>50mm Major Axis Lines</span>
                            </span>
                            <span class="inline-flex items-center gap-1.5">
                                <span class="w-2.5 h-2.5 rounded-full bg-slate-400" aria-hidden="true"></span>
                                <span>10mm Minor Grid</span>
                            </span>
                            <span class="inline-flex items-center gap-1.5">
                                <span class="w-2.5 h-2.5 rounded-full bg-fuchsia-600" aria-hidden="true"></span>
                                <span>Field Anchor Crosshairs &amp; QR Bounds</span>
                            </span>
                        </div>
                        <span class="font-mono text-[11px] text-slate-500">US Letter Landscape: 279.4 &times; 215.9 mm</span>
                    </div>
                </section>
            </div>
        </div>
    </main>

    <script>
        (() => {
            const DEFAULTS = <?= json_encode($defaults, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) ?>;

            const form = document.getElementById('form-calibrate');
            const iframe = document.getElementById('pdf-preview-frame');
            const openTabBtn = document.getElementById('btn-open-pdf-tab');
            const envSnippetEl = document.getElementById('env-snippet');
            const copyBtn = document.getElementById('btn-copy-env');
            const copyBtnLabel = document.getElementById('btn-copy-env-label');
            const copyStatusEl = document.getElementById('copy-status');
            const resetBtn = document.getElementById('btn-reset-defaults');
            const gridToggle = document.getElementById('toggle_grid');
            const showAwardToggle = document.getElementById('toggle_show_award');
            const showDateToggle = document.getElementById('toggle_show_date');
            const awardControlsGrid = document.getElementById('award-controls-grid');
            const dateControlsGrid = document.getElementById('date-controls-grid');
            const gridStatusPill = document.getElementById('grid-status-pill');
            const previewStatusText = document.getElementById('preview-status-text');

            let debounceTimer = null;

            function syncOptionalOverlayStyles() {
                if (awardControlsGrid) {
                    awardControlsGrid.classList.toggle('opacity-60', !showAwardToggle.checked);
                }
                if (dateControlsGrid) {
                    dateControlsGrid.classList.toggle('opacity-60', !showDateToggle.checked);
                }
            }

            function rgbCsvToHex(csv) {
                const parts = String(csv || '').split(',').map((s) => parseInt(s.trim(), 10));
                if (parts.length !== 3 || parts.some((n) => Number.isNaN(n))) return null;
                const clamp = (n) => Math.max(0, Math.min(255, n)).toString(16).padStart(2, '0');
                return '#' + clamp(parts[0]) + clamp(parts[1]) + clamp(parts[2]);
            }

            function hexToRgbCsv(hex) {
                const match = /^#?([0-9a-fA-F]{6})$/.exec(String(hex || '').trim());
                if (!match) return null;
                const clean = match[1];
                return [
                    parseInt(clean.slice(0, 2), 16),
                    parseInt(clean.slice(2, 4), 16),
                    parseInt(clean.slice(4, 6), 16)
                ].join(',');
            }

            function getFieldValues() {
                const val = (id) => document.getElementById(id).value.trim();
                return {
                    show_award: showAwardToggle.checked ? '1' : '0',
                    show_date: showDateToggle.checked ? '1' : '0',
                    font_family: val('font_family') || DEFAULTS.font_family,
                    name_y: val('name_y') || String(DEFAULTS.name_y),
                    name_font_size: val('name_font_size') || String(DEFAULTS.name_font_size),
                    name_color: val('name_color') || DEFAULTS.name_color,
                    award_y: val('award_y') || String(DEFAULTS.award_y),
                    award_font_size: val('award_font_size') || String(DEFAULTS.award_font_size),
                    award_color: val('award_color') || DEFAULTS.award_color,
                    date_y: val('date_y') || String(DEFAULTS.date_y),
                    date_font_size: val('date_font_size') || String(DEFAULTS.date_font_size),
                    date_color: val('date_color') || DEFAULTS.date_color,
                    code_x: val('code_x') || String(DEFAULTS.code_x),
                    code_y: val('code_y') || String(DEFAULTS.code_y),
                    code_font_size: val('code_font_size') || String(DEFAULTS.code_font_size),
                    code_color: val('code_color') || DEFAULTS.code_color,
                    qr_x: val('qr_x') || String(DEFAULTS.qr_x),
                    qr_y: val('qr_y') || String(DEFAULTS.qr_y),
                    qr_size: val('qr_size') || String(DEFAULTS.qr_size),
                    sample_name: val('sample_name') || DEFAULTS.sample_name,
                    sample_award: val('sample_award') || DEFAULTS.sample_award,
                    sample_date: val('sample_date') || DEFAULTS.sample_date,
                    grid: gridToggle.checked ? '1' : '0'
                };
            }

            function updateEnvSnippet(values) {
                const lines = [
                    'PDF_DEBUG_GRID=false',
                    'PDF_SHOW_AWARD=' + (values.show_award === '1' ? 'true' : 'false'),
                    'PDF_SHOW_DATE=' + (values.show_date === '1' ? 'true' : 'false'),
                    'PDF_FONT_FAMILY=' + values.font_family,
                    'PDF_NAME_Y=' + values.name_y,
                    'PDF_NAME_FONT_SIZE=' + values.name_font_size,
                    'PDF_NAME_COLOR=' + values.name_color,
                    'PDF_AWARD_Y=' + values.award_y,
                    'PDF_AWARD_FONT_SIZE=' + values.award_font_size,
                    'PDF_AWARD_COLOR=' + values.award_color,
                    'PDF_DATE_Y=' + values.date_y,
                    'PDF_DATE_FONT_SIZE=' + values.date_font_size,
                    'PDF_DATE_COLOR=' + values.date_color,
                    'PDF_CODE_X=' + values.code_x,
                    'PDF_CODE_Y=' + values.code_y,
                    'PDF_CODE_FONT_SIZE=' + values.code_font_size,
                    'PDF_CODE_COLOR=' + values.code_color,
                    'PDF_QR_X=' + values.qr_x,
                    'PDF_QR_Y=' + values.qr_y,
                    'PDF_QR_SIZE=' + values.qr_size
                ];
                envSnippetEl.textContent = lines.join('\n');
            }

            function buildPdfUrl(values, includeCacheBust = true) {
                const params = new URLSearchParams();
                params.set('render', 'pdf');
                for (const [k, v] of Object.entries(values)) {
                    params.set(k, v);
                }
                if (includeCacheBust) {
                    params.set('_t', String(Date.now()));
                }
                return 'calibrate.php?' + params.toString();
            }

            function refreshPreview() {
                const values = getFieldValues();
                updateEnvSnippet(values);

                const gridOn = values.grid === '1';
                gridStatusPill.textContent = gridOn ? '10mm Grid ON' : '10mm Grid OFF';
                gridStatusPill.className = gridOn
                    ? 'inline-flex items-center px-2.5 py-1 rounded-full text-xs font-semibold bg-verified-soft text-emerald-900 border border-emerald-200'
                    : 'inline-flex items-center px-2.5 py-1 rounded-full text-xs font-semibold bg-slate-100 text-slate-700 border border-slate-200';

                const previewUrl = buildPdfUrl(values, true);
                const cleanTabUrl = buildPdfUrl(values, false);
                previewStatusText.textContent = 'Updating live PDF preview...';
                iframe.src = previewUrl;
                openTabBtn.href = cleanTabUrl;
            }

            iframe.addEventListener('load', () => {
                previewStatusText.textContent = gridToggle.checked
                    ? 'Live preview loaded with 10mm calibration grid'
                    : 'Live preview loaded (clean print preview)';
            });

            // Sync color pickers <-> RGB inputs
            document.querySelectorAll('input[type="color"][data-rgb-target]').forEach((picker) => {
                picker.addEventListener('input', () => {
                    const target = document.getElementById(picker.dataset.rgbTarget);
                    const rgb = hexToRgbCsv(picker.value);
                    if (target && rgb) {
                        target.value = rgb;
                        scheduleRefresh();
                    }
                });
            });

            document.querySelectorAll('input[data-picker-target]').forEach((rgbInput) => {
                rgbInput.addEventListener('input', () => {
                    const picker = document.getElementById(rgbInput.dataset.pickerTarget);
                    const hex = rgbCsvToHex(rgbInput.value);
                    if (picker && hex) {
                        picker.value = hex;
                    }
                });
            });

            function scheduleRefresh() {
                syncOptionalOverlayStyles();
                updateEnvSnippet(getFieldValues());
                if (debounceTimer) clearTimeout(debounceTimer);
                debounceTimer = setTimeout(refreshPreview, 450);
            }

            form.addEventListener('input', scheduleRefresh);
            form.addEventListener('change', scheduleRefresh);
            form.addEventListener('submit', (e) => {
                e.preventDefault();
                if (debounceTimer) clearTimeout(debounceTimer);
                refreshPreview();
            });

            resetBtn.addEventListener('click', () => {
                document.getElementById('font_family').value = DEFAULTS.font_family;
                document.getElementById('name_y').value = String(DEFAULTS.name_y);
                document.getElementById('name_font_size').value = String(DEFAULTS.name_font_size);
                document.getElementById('name_color').value = DEFAULTS.name_color;
                document.getElementById('name_color_picker').value = DEFAULTS.name_hex;
                document.getElementById('award_y').value = String(DEFAULTS.award_y);
                document.getElementById('award_font_size').value = String(DEFAULTS.award_font_size);
                document.getElementById('award_color').value = DEFAULTS.award_color;
                document.getElementById('award_color_picker').value = DEFAULTS.award_hex;
                document.getElementById('date_y').value = String(DEFAULTS.date_y);
                document.getElementById('date_font_size').value = String(DEFAULTS.date_font_size);
                document.getElementById('date_color').value = DEFAULTS.date_color;
                document.getElementById('date_color_picker').value = DEFAULTS.date_hex;
                document.getElementById('code_x').value = String(DEFAULTS.code_x);
                document.getElementById('code_y').value = String(DEFAULTS.code_y);
                document.getElementById('code_font_size').value = String(DEFAULTS.code_font_size);
                document.getElementById('code_color').value = DEFAULTS.code_color;
                document.getElementById('code_color_picker').value = DEFAULTS.code_hex;
                document.getElementById('qr_x').value = String(DEFAULTS.qr_x);
                document.getElementById('qr_y').value = String(DEFAULTS.qr_y);
                document.getElementById('qr_size').value = String(DEFAULTS.qr_size);
                document.getElementById('sample_name').value = DEFAULTS.sample_name;
                document.getElementById('sample_award').value = DEFAULTS.sample_award;
                document.getElementById('sample_date').value = DEFAULTS.sample_date;
                showAwardToggle.checked = Boolean(DEFAULTS.show_award);
                showDateToggle.checked = Boolean(DEFAULTS.show_date);
                gridToggle.checked = true;
                syncOptionalOverlayStyles();
                if (debounceTimer) clearTimeout(debounceTimer);
                refreshPreview();
            });

            copyBtn.addEventListener('click', async () => {
                const text = envSnippetEl.textContent || '';
                try {
                    if (navigator.clipboard && navigator.clipboard.writeText) {
                        await navigator.clipboard.writeText(text);
                    } else {
                        const ta = document.createElement('textarea');
                        ta.value = text;
                        ta.style.position = 'fixed';
                        ta.style.opacity = '0';
                        document.body.appendChild(ta);
                        ta.select();
                        document.execCommand('copy');
                        ta.remove();
                    }
                    copyBtnLabel.textContent = 'Copied!';
                    copyStatusEl.textContent = 'Copied .env calibration snippet to clipboard.';
                    setTimeout(() => {
                        copyBtnLabel.textContent = 'Copy Snippet';
                    }, 2000);
                } catch (_) {
                    copyBtnLabel.textContent = 'Select & Copy';
                    setTimeout(() => {
                        copyBtnLabel.textContent = 'Copy Snippet';
                    }, 2000);
                }
            });

            // Initialize snippet & overlay styles on load
            syncOptionalOverlayStyles();
            updateEnvSnippet(getFieldValues());
        })();
    </script>
</body>
</html>
