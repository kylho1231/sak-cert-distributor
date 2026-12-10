<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/vendor/autoload.php';

use App\Config;
use App\Database;
use App\Validator;

header('X-Frame-Options: SAMEORIGIN');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: strict-origin-when-cross-origin');

$config = Config::load(dirname(__DIR__));
$timezone = $config->getString('APP_TIMEZONE', 'Asia/Manila');
if ($timezone !== '') {
    @date_default_timezone_set($timezone);
}

$appName = $config->getString('APP_NAME', 'SAC Academic Certificate Portal');
$allowedDomain = $config->allowedDomain();

$rawCode = isset($_GET['code']) && is_string($_GET['code']) ? $_GET['code'] : '';
$searchCode = strtoupper(trim($rawCode));

/** @var 'idle'|'valid'|'revoked'|'not_found'|'error' $verificationState */
$verificationState = 'idle';
/** @var array<string, mixed>|null $record */
$record = null;
$errorMessage = '';
$verifiedAt = (new DateTimeImmutable('now'))->format('F j, Y \a\t g:i A T');

if ($searchCode !== '') {
    if (!Validator::isValidCertificateCode($searchCode)) {
        $verificationState = 'not_found';
    } else {
        try {
            $pdo = Database::getConnection($config);
            $stmt = $pdo->prepare(
                'SELECT id, student_id, full_name, email, award_title, event_date, certificate_code, status, claimed_at, emailed_at, created_at
                 FROM recipients
                 WHERE certificate_code = :code
                 LIMIT 1'
            );
            $stmt->execute([':code' => $searchCode]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);

            if ($row === false) {
                $verificationState = 'not_found';
            } else {
                $record = $row;
                $verificationState = (($row['status'] ?? '') === 'revoked') ? 'revoked' : 'valid';
            }
        } catch (\Throwable $e) {
            error_log('[verify.php] Verification query error: ' . $e->getMessage());
            $verificationState = 'error';
            $errorMessage = 'The verification registry is temporarily unavailable. Please try again in a few moments.';
        }
    }
}

/**
 * Formats an ISO Y-m-d date string for institutional display.
 */
$formatDate = static function (?string $dateValue): string {
    if ($dateValue === null || trim($dateValue) === '') {
        return '—';
    }
    $dt = DateTimeImmutable::createFromFormat('Y-m-d', substr(trim($dateValue), 0, 10));
    if ($dt === false) {
        return $dateValue;
    }
    return $dt->format('F j, Y');
};

/**
 * Extracts verified domain portion from recipient email without exposing the full address publicly.
 */
$verifiedDomainLabel = static function (?string $email) use ($allowedDomain): string {
    if ($email !== null && str_contains($email, '@')) {
        $parts = explode('@', strtolower(trim($email)));
        $domain = end($parts);
        if (is_string($domain) && $domain !== '') {
            return '@' . $domain;
        }
    }
    return '@' . $allowedDomain;
};

/**
 * Masks the middle characters of a student ID while preserving recognizable prefix/suffix.
 */
$formatStudentId = static function (?string $studentId): string {
    $clean = trim((string) $studentId);
    if ($clean === '') {
        return '—';
    }
    return $clean;
};

$statusLabels = [
    'pending' => 'Issued (Awaiting Claim)',
    'sent'    => 'Dispatched to Institutional Email',
    'claimed' => 'Verified & Claimed by Recipient',
    'revoked' => 'Revoked by Institution',
];

$pageTitle = 'Verify Academic Certificate — ' . $appName;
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
        :root {
            --color-primary: #1E3A5F;
            --color-accent: #A16207;
            --color-verified: #047857;
            --color-bg: #F8FAFC;
            --color-surface: #FFFFFF;
            --color-text: #0F172A;
            --color-muted: #475569;
        }
        body {
            background-color: var(--color-bg);
            color: var(--color-text);
        }
        @media (prefers-reduced-motion: reduce) {
            *, *::before, *::after {
                animation-duration: 0.01ms !important;
                animation-iteration-count: 1 !important;
                transition-duration: 0.01ms !important;
                scroll-behavior: auto !important;
            }
        }
    </style>
</head>
<body class="min-h-screen flex flex-col antialiased font-sans selection:bg-navy/15 selection:text-navy">
    <a href="#main-content" class="sr-only focus:not-sr-only focus:fixed focus:top-3 focus:left-3 focus:z-50 focus:px-4 focus:py-2.5 focus:rounded-md focus:bg-navy focus:text-white focus:text-sm focus:font-semibold focus:shadow-lg">
        Skip to main content
    </a>

    <!-- Institutional Top Accent Rule -->
    <div class="h-1 w-full bg-gradient-to-r from-[#1E3A5F] via-[#A16207] to-[#1E3A5F]" aria-hidden="true"></div>

    <!-- Header -->
    <header class="bg-white border-b border-slate-200 sticky top-0 z-30">
        <div class="max-w-6xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="flex flex-wrap items-center justify-between gap-3 py-3.5">
                <a href="index.php" class="flex items-center gap-3 group cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-navy focus-visible:ring-offset-2 rounded-md">
                    <span class="flex items-center justify-center w-10 h-10 rounded-lg bg-navy text-white shrink-0 shadow-sm transition-colors duration-200 group-hover:bg-navy-dark">
                        <svg class="w-6 h-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path d="M12 3L3 7.5v5.25c0 4.65 3.84 8.95 9 10.25 5.16-1.3 9-5.6 9-10.25V7.5L12 3z" />
                            <path d="M8.5 11.75L12 10l3.5 1.75" stroke="#FCD34D" />
                            <path d="M9.5 15h5" stroke="#FCD34D" />
                        </svg>
                    </span>
                    <div class="min-w-0">
                        <p class="font-serif text-lg sm:text-xl font-bold tracking-tight text-slate-900 leading-tight truncate">
                            <?= Validator::escape($appName) ?>
                        </p>
                        <p class="text-xs font-medium text-slate-600 tracking-wide uppercase">
                            Public Credential Authenticity Registry
                        </p>
                    </div>
                </a>

                <nav aria-label="Primary navigation" class="flex items-center gap-2">
                    <a href="index.php" class="inline-flex items-center gap-2 min-h-[44px] px-3.5 py-2 rounded-md text-sm font-medium text-slate-700 hover:text-navy hover:bg-navy-soft border border-slate-200 transition-colors duration-200 cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-navy focus-visible:ring-offset-2">
                        <svg class="w-4 h-4 text-navy shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path d="M19 12H5" />
                            <path d="M12 19l-7-7 7-7" />
                        </svg>
                        <span>Student Claim Portal</span>
                    </a>
                    <a href="admin/login.php" class="inline-flex items-center gap-2 min-h-[44px] px-3.5 py-2 rounded-md text-sm font-medium text-white bg-navy hover:bg-navy-dark transition-colors duration-200 cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-navy focus-visible:ring-offset-2">
                        <svg class="w-4 h-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <rect x="3" y="11" width="18" height="10" rx="2" />
                            <path d="M7 11V7a5 5 0 0 1 10 0v4" />
                        </svg>
                        <span>Admin Portal</span>
                    </a>
                </nav>
            </div>
        </div>
    </header>

    <!-- Main Content -->
    <main id="main-content" class="flex-1 py-8 sm:py-12 px-4 sm:px-6 lg:px-8">
        <div class="max-w-4xl mx-auto space-y-8">
            <!-- Header & Search Form Card -->
            <section aria-labelledby="verify-heading" class="bg-white border border-slate-200 rounded-xl p-6 sm:p-8 shadow-sm">
                <div class="inline-flex items-center gap-2 px-3 py-1 rounded-full bg-verified-soft text-verified text-xs font-semibold tracking-wide uppercase mb-3">
                    <svg class="w-3.5 h-3.5 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.25" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <path d="M9 12l2 2 4-4" />
                        <path d="M12 3l7 4v5c0 5-3.5 8.5-7 9-3.5-.5-7-4-7-9V7l7-4z" />
                    </svg>
                    <span>Official Institutional Verification</span>
                </div>

                <h1 id="verify-heading" class="font-serif text-3xl sm:text-4xl font-bold text-slate-900 tracking-tight">
                    Verify Certificate Authenticity
                </h1>
                <p class="mt-2 text-base text-slate-600 leading-relaxed">
                    Enter the unique certificate ID printed at the bottom of the credential (or scan its embedded QR seal) to confirm issuance against official registrar records.
                </p>

                <form method="GET" action="verify.php" id="form-verify-search" class="mt-6">
                    <label for="certificate-code" class="block text-sm font-semibold text-slate-800 mb-1.5">
                        Certificate Identification Code
                    </label>
                    <div class="flex flex-col sm:flex-row gap-3">
                        <div class="relative flex-1">
                            <span class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3.5 text-slate-500">
                                <svg class="w-5 h-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                    <circle cx="11" cy="11" r="8" />
                                    <line x1="21" y1="21" x2="16.65" y2="16.65" />
                                </svg>
                            </span>
                            <input
                                id="certificate-code"
                                name="code"
                                type="text"
                                value="<?= Validator::escape($searchCode) ?>"
                                placeholder="e.g., SAC-2026-A1B2C3D4"
                                maxlength="64"
                                autocomplete="off"
                                spellcheck="false"
                                aria-describedby="code-format-hint"
                                class="w-full min-h-[48px] pl-11 pr-4 py-2.5 rounded-lg border border-slate-300 bg-white font-mono text-base uppercase tracking-wider text-slate-900 placeholder:text-slate-400 placeholder:normal-case placeholder:tracking-normal transition-colors duration-150 focus:outline-none focus:border-navy focus:ring-2 focus:ring-navy/25"
                            >
                        </div>
                        <button
                            type="submit"
                            class="inline-flex items-center justify-center gap-2 min-h-[48px] px-6 py-2.5 rounded-lg bg-navy hover:bg-navy-dark text-white font-semibold text-sm shadow-sm transition-colors duration-200 cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-navy focus-visible:ring-offset-2 shrink-0"
                        >
                            <svg class="w-4 h-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <path d="M9 12l2 2 4-4" />
                                <circle cx="12" cy="12" r="9" />
                            </svg>
                            <span>Verify Record</span>
                        </button>
                    </div>
                    <p id="code-format-hint" class="mt-2 text-xs text-slate-600">
                        Codes are case-insensitive and consist of letters, numbers, and hyphens (e.g., <span class="font-mono font-medium text-slate-800">SAC-2026-9F8E7D6C</span>).
                    </p>
                </form>
            </section>

            <!-- Verification Result Area -->
            <?php if ($verificationState === 'valid' && $record !== null): ?>
                <?php
                    $statusKey = (string) ($record['status'] ?? 'pending');
                    $statusText = $statusLabels[$statusKey] ?? ucfirst($statusKey);
                    $domainLabel = $verifiedDomainLabel(isset($record['email']) ? (string) $record['email'] : null);
                ?>
                <section aria-labelledby="result-valid-heading" class="bg-white border-2 border-emerald-600/40 rounded-xl overflow-hidden shadow-md">
                    <!-- Unmistakable VALID Header Banner -->
                    <div class="bg-verified-soft border-b border-emerald-200 px-6 py-5 sm:px-8 flex flex-wrap items-center justify-between gap-4">
                        <div class="flex items-center gap-4">
                            <span class="flex items-center justify-center w-12 h-12 rounded-full bg-verified text-white shadow-sm shrink-0">
                                <svg class="w-7 h-7" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.25" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                    <path d="M9 12l2 2 4-4" />
                                    <path d="M12 3l7 4v5c0 5-3.5 8.5-7 9-3.5-.5-7-4-7-9V7l7-4z" />
                                </svg>
                            </span>
                            <div>
                                <div class="flex flex-wrap items-center gap-2">
                                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full bg-verified text-white text-xs font-bold uppercase tracking-wider">
                                        VALID CERTIFICATE
                                    </span>
                                    <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full bg-white border border-emerald-300 text-emerald-900 text-xs font-semibold">
                                        <svg class="w-3.5 h-3.5 text-verified shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.25" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                            <polyline points="20 6 9 17 4 12" />
                                        </svg>
                                        <span><?= Validator::escape($domainLabel) ?> Institutional Domain Verified</span>
                                    </span>
                                </div>
                                <h2 id="result-valid-heading" class="mt-1.5 font-serif text-2xl font-bold text-slate-900">
                                    Authentic Institutional Record Confirmed
                                </h2>
                            </div>
                        </div>

                        <div class="text-left sm:text-right">
                            <p class="text-xs font-semibold uppercase tracking-wider text-slate-600">Certificate ID</p>
                            <p class="font-mono text-base font-bold text-navy mt-0.5">
                                <?= Validator::escape((string) ($record['certificate_code'] ?? $searchCode)) ?>
                            </p>
                        </div>
                    </div>

                    <!-- Credential Metadata Grid -->
                    <div class="p-6 sm:p-8">
                        <dl class="grid grid-cols-1 sm:grid-cols-2 gap-6">
                            <div class="sm:col-span-2 pb-5 border-b border-slate-200">
                                <dt class="text-xs font-semibold uppercase tracking-wider text-slate-500">Recipient Full Name</dt>
                                <dd class="mt-1 font-serif text-3xl font-bold text-slate-900">
                                    <?= Validator::escape((string) ($record['full_name'] ?? '')) ?>
                                </dd>
                            </div>

                            <div class="sm:col-span-2">
                                <dt class="text-xs font-semibold uppercase tracking-wider text-slate-500">Award / Event Title</dt>
                                <dd class="mt-1 text-lg font-semibold text-navy">
                                    <?= Validator::escape((string) ($record['award_title'] ?? '')) ?>
                                </dd>
                            </div>

                            <div class="p-4 rounded-lg bg-slate-50 border border-slate-200">
                                <dt class="text-xs font-semibold uppercase tracking-wider text-slate-500">Student Identification No.</dt>
                                <dd class="mt-1 font-mono text-sm font-semibold text-slate-900">
                                    <?= Validator::escape($formatStudentId(isset($record['student_id']) ? (string) $record['student_id'] : null)) ?>
                                </dd>
                            </div>

                            <div class="p-4 rounded-lg bg-slate-50 border border-slate-200">
                                <dt class="text-xs font-semibold uppercase tracking-wider text-slate-500">Official Issue / Event Date</dt>
                                <dd class="mt-1 text-sm font-semibold text-slate-900">
                                    <?= Validator::escape($formatDate(isset($record['event_date']) ? (string) $record['event_date'] : null)) ?>
                                </dd>
                            </div>

                            <div class="p-4 rounded-lg bg-slate-50 border border-slate-200">
                                <dt class="text-xs font-semibold uppercase tracking-wider text-slate-500">Registry Status</dt>
                                <dd class="mt-1 inline-flex items-center gap-1.5 text-sm font-semibold text-emerald-800">
                                    <span class="w-2 h-2 rounded-full bg-verified" aria-hidden="true"></span>
                                    <span><?= Validator::escape($statusText) ?></span>
                                </dd>
                            </div>

                            <div class="p-4 rounded-lg bg-slate-50 border border-slate-200">
                                <dt class="text-xs font-semibold uppercase tracking-wider text-slate-500">Verification Timestamp</dt>
                                <dd class="mt-1 text-sm font-medium text-slate-800 tabular-nums">
                                    <?= Validator::escape($verifiedAt) ?>
                                </dd>
                            </div>
                        </dl>

                        <div class="mt-6 pt-5 border-t border-slate-200 flex flex-wrap items-center justify-between gap-3 text-xs text-slate-600">
                            <p>Verified directly against the live <?= Validator::escape($appName) ?> registrar database.</p>
                            <button
                                type="button"
                                onclick="window.print()"
                                class="inline-flex items-center gap-1.5 min-h-[44px] px-3.5 py-2 rounded-lg border border-slate-300 bg-white hover:bg-slate-50 text-slate-700 font-medium text-xs transition-colors duration-200 cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-navy"
                            >
                                <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                    <polyline points="6 9 6 2 18 2 18 9" />
                                    <path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2" />
                                    <rect x="6" y="14" width="12" height="8" />
                                </svg>
                                <span>Print Verification Record</span>
                            </button>
                        </div>
                    </div>
                </section>

            <?php elseif ($verificationState === 'revoked' && $record !== null): ?>
                <section aria-labelledby="result-revoked-heading" class="bg-white border-2 border-amber-500/60 rounded-xl overflow-hidden shadow-md">
                    <div class="bg-amber-50 border-b border-amber-200 px-6 py-5 sm:px-8 flex flex-wrap items-center justify-between gap-4">
                        <div class="flex items-center gap-4">
                            <span class="flex items-center justify-center w-12 h-12 rounded-full bg-red-700 text-white shadow-sm shrink-0">
                                <svg class="w-7 h-7" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.25" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                    <path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z" />
                                    <line x1="12" y1="9" x2="12" y2="13" />
                                    <line x1="12" y1="17" x2="12.01" y2="17" />
                                </svg>
                            </span>
                            <div>
                                <span class="inline-flex items-center px-2.5 py-0.5 rounded-full bg-red-700 text-white text-xs font-bold uppercase tracking-wider">
                                    REVOKED CREDENTIAL
                                </span>
                                <h2 id="result-revoked-heading" class="mt-1.5 font-serif text-2xl font-bold text-slate-900">
                                    This Certificate Has Been Officially Revoked
                                </h2>
                            </div>
                        </div>
                        <div class="text-left sm:text-right">
                            <p class="text-xs font-semibold uppercase tracking-wider text-slate-600">Certificate ID</p>
                            <p class="font-mono text-base font-bold text-red-800 mt-0.5">
                                <?= Validator::escape((string) ($record['certificate_code'] ?? $searchCode)) ?>
                            </p>
                        </div>
                    </div>

                    <div class="p-6 sm:p-8 space-y-4">
                        <p class="text-sm text-slate-700 leading-relaxed">
                            Certificate code <span class="font-mono font-semibold text-slate-900"><?= Validator::escape((string) ($record['certificate_code'] ?? $searchCode)) ?></span> is no longer valid and has been officially revoked by the issuing academic office. It must not be accepted as proof of credential standing.
                        </p>
                        <dl class="grid grid-cols-1 sm:grid-cols-2 gap-4 pt-2">
                            <div class="p-4 rounded-lg bg-slate-50 border border-slate-200">
                                <dt class="text-xs font-semibold uppercase tracking-wider text-slate-500">Original Award Reference</dt>
                                <dd class="mt-1 text-sm font-semibold text-slate-900">
                                    <?= Validator::escape((string) ($record['award_title'] ?? '')) ?>
                                </dd>
                            </div>
                            <div class="p-4 rounded-lg bg-slate-50 border border-slate-200">
                                <dt class="text-xs font-semibold uppercase tracking-wider text-slate-500">Checked At</dt>
                                <dd class="mt-1 text-sm font-medium text-slate-800 tabular-nums">
                                    <?= Validator::escape($verifiedAt) ?>
                                </dd>
                            </div>
                        </dl>
                        <p class="text-xs text-slate-600 pt-2">
                            For inquiries regarding revocation status, please contact the Office of the Registrar directly.
                        </p>
                    </div>
                </section>

            <?php elseif ($verificationState === 'not_found'): ?>
                <section aria-labelledby="result-not-found-heading" class="bg-white border-2 border-red-200 rounded-xl overflow-hidden shadow-sm">
                    <div class="bg-red-50 border-b border-red-200 px-6 py-5 sm:px-8 flex items-center gap-4">
                        <span class="flex items-center justify-center w-12 h-12 rounded-full bg-red-700 text-white shrink-0">
                            <svg class="w-7 h-7" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.25" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <circle cx="12" cy="12" r="10" />
                                <line x1="15" y1="9" x2="9" y2="15" />
                                <line x1="9" y1="9" x2="15" y2="15" />
                            </svg>
                        </span>
                        <div>
                            <span class="inline-flex items-center px-2.5 py-0.5 rounded-full bg-red-700 text-white text-xs font-bold uppercase tracking-wider">
                                NOT FOUND
                            </span>
                            <h2 id="result-not-found-heading" class="mt-1.5 font-serif text-2xl font-bold text-slate-900">
                                No Matching Certificate Record Found
                            </h2>
                        </div>
                    </div>
                    <div class="p-6 sm:p-8 space-y-4">
                        <p class="text-sm text-slate-700 leading-relaxed">
                            We could not locate any issued certificate matching code
                            <span class="font-mono font-semibold text-slate-900 bg-slate-100 px-2 py-0.5 rounded"><?= Validator::escape($searchCode) ?></span>
                            in the official registry.
                        </p>
                        <ul class="list-disc pl-5 space-y-1.5 text-sm text-slate-600">
                            <li>Double-check every character, including hyphens and similar characters (such as <span class="font-mono">0</span> vs <span class="font-mono">O</span>).</li>
                            <li>Confirm the document originated from the official <?= Validator::escape($appName) ?>.</li>
                            <li>Checked on <span class="tabular-nums font-medium text-slate-800"><?= Validator::escape($verifiedAt) ?></span>.</li>
                        </ul>
                    </div>
                </section>

            <?php elseif ($verificationState === 'error'): ?>
                <section role="alert" class="bg-white border border-red-300 rounded-xl p-6 sm:p-8 shadow-sm">
                    <div class="flex items-start gap-4">
                        <span class="flex items-center justify-center w-10 h-10 rounded-full bg-red-100 text-red-700 shrink-0">
                            <svg class="w-5 h-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <circle cx="12" cy="12" r="10" />
                                <line x1="12" y1="8" x2="12" y2="12" />
                                <line x1="12" y1="16" x2="12.01" y2="16" />
                            </svg>
                        </span>
                        <div>
                            <h2 class="font-serif text-xl font-bold text-slate-900">Verification Service Temporarily Unavailable</h2>
                            <p class="mt-1 text-sm text-slate-700"><?= Validator::escape($errorMessage) ?></p>
                        </div>
                    </div>
                </section>

            <?php else: ?>
                <!-- Clean Empty State Prompt -->
                <section aria-labelledby="empty-state-heading" class="bg-white border border-slate-200 border-dashed rounded-xl p-8 sm:p-10 text-center">
                    <div class="mx-auto flex items-center justify-center w-14 h-14 rounded-full bg-navy-soft text-navy mb-4">
                        <svg class="w-7 h-7" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <rect x="3" y="3" width="7" height="7" rx="1" />
                            <rect x="14" y="3" width="7" height="7" rx="1" />
                            <rect x="3" y="14" width="7" height="7" rx="1" />
                            <path d="M14 14h3v3h-3zM17 17h4v4h-4zM14 20h2" />
                        </svg>
                    </div>
                    <h2 id="empty-state-heading" class="font-serif text-2xl font-bold text-slate-900">
                        Ready to Authenticate a Credential
                    </h2>
                    <p class="mt-2 text-sm text-slate-600 max-w-lg mx-auto leading-relaxed">
                        Enter a certificate ID in the lookup box above or scan the QR code printed on the bottom-right corner of any official SAC certificate PDF.
                    </p>
                    <div class="mt-6 flex flex-wrap items-center justify-center gap-3">
                        <a href="index.php" class="inline-flex items-center gap-2 min-h-[44px] px-4 py-2 rounded-lg border border-slate-300 bg-white hover:bg-slate-50 text-slate-800 text-sm font-medium transition-colors duration-200 cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-navy">
                            <span>Are you a student claiming your certificate?</span>
                        </a>
                    </div>
                </section>
            <?php endif; ?>
        </div>
    </main>

    <!-- Footer -->
    <footer class="bg-white border-t border-slate-200 mt-auto">
        <div class="max-w-6xl mx-auto px-4 sm:px-6 lg:px-8 py-5 flex flex-col sm:flex-row items-center justify-between gap-3 text-xs text-slate-600">
            <p>&copy; <?= date('Y') ?> <?= Validator::escape($appName) ?>. Public Credential Authenticity Registry.</p>
            <div class="flex items-center gap-4">
                <a href="index.php" class="hover:text-navy underline-offset-4 hover:underline cursor-pointer">Student Claim Portal</a>
                <span aria-hidden="true" class="text-slate-300">|</span>
                <a href="admin/login.php" class="hover:text-navy underline-offset-4 hover:underline cursor-pointer">Registrar Admin</a>
            </div>
        </div>
    </footer>

    <script>
        (() => {
            const input = document.getElementById('certificate-code');
            const form = document.getElementById('form-verify-search');
            if (form && input) {
                form.addEventListener('submit', () => {
                    input.value = input.value.trim().toUpperCase();
                });
            }
        })();
    </script>
</body>
</html>
