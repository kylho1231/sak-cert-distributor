<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/vendor/autoload.php';

use App\Config;
use App\Validator;

header('X-Frame-Options: SAMEORIGIN');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: strict-origin-when-cross-origin');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

Validator::requireAdminAuth(false);

$config = Config::load(dirname(__DIR__, 2));
$timezone = $config->getString('APP_TIMEZONE', 'Asia/Manila');
if ($timezone !== '') {
    @date_default_timezone_set($timezone);
}

$appName = $config->getString('APP_NAME', 'SAC Academic Certificate Portal');
$allowedDomain = $config->allowedDomain();
$defaultBatchSize = max(1, min(20, $config->getInt('BULK_BATCH_SIZE', 5)));
$csrfToken = Validator::csrfToken();
$adminUsername = isset($_SESSION['admin_username']) && is_string($_SESSION['admin_username'])
    ? $_SESSION['admin_username']
    : 'admin';

$pageTitle = 'Admin Dashboard — ' . $appName;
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
        Skip to main content
    </a>

    <!-- Institutional Top Accent Rule -->
    <div class="h-1 w-full bg-gradient-to-r from-[#1E3A5F] via-[#A16207] to-[#1E3A5F]" aria-hidden="true"></div>

    <!-- Top Admin Navigation Bar -->
    <header class="bg-white border-b border-slate-200 sticky top-0 z-30">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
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
                            Registrar Admin Console &middot; Signed in as <span class="font-mono text-navy font-semibold"><?= Validator::escape($adminUsername) ?></span>
                        </p>
                    </div>
                </div>

                <nav aria-label="Admin navigation" class="flex flex-wrap items-center gap-2">
                    <a href="dashboard.php" aria-current="page" class="inline-flex items-center gap-2 min-h-[44px] px-3.5 py-2 rounded-lg text-sm font-semibold bg-navy-soft text-navy border border-navy/25 cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-navy">
                        <svg class="w-4 h-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <rect x="3" y="3" width="7" height="9" rx="1" />
                            <rect x="14" y="3" width="7" height="5" rx="1" />
                            <rect x="14" y="12" width="7" height="9" rx="1" />
                            <rect x="3" y="16" width="7" height="5" rx="1" />
                        </svg>
                        <span>Dashboard</span>
                    </a>
                    <a href="calibrate.php" class="inline-flex items-center gap-2 min-h-[44px] px-3.5 py-2 rounded-lg text-sm font-medium text-slate-700 hover:text-navy hover:bg-slate-100 border border-slate-200 transition-colors duration-200 cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-navy">
                        <svg class="w-4 h-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z" />
                            <line x1="3.27" y1="6.96" x2="12" y2="12.01" />
                            <line x1="12" y1="22.08" x2="12" y2="12" />
                            <line x1="20.73" y1="6.96" x2="12" y2="12.01" />
                        </svg>
                        <span>Coordinate Calibrator</span>
                    </a>
                    <a href="../index.php" class="inline-flex items-center gap-2 min-h-[44px] px-3.5 py-2 rounded-lg text-sm font-medium text-slate-700 hover:text-navy hover:bg-slate-100 border border-slate-200 transition-colors duration-200 cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-navy">
                        <svg class="w-4 h-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6" />
                            <polyline points="15 3 21 3 21 9" />
                            <line x1="10" y1="14" x2="21" y2="3" />
                        </svg>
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

    <!-- Toast Notification Container -->
    <div id="toast-container" aria-live="polite" aria-atomic="true" class="fixed top-20 right-4 z-50 w-full max-w-sm space-y-2 pointer-events-none"></div>

    <!-- Main Dashboard Body -->
    <main id="main-content" class="flex-1 py-8 px-4 sm:px-6 lg:px-8">
        <div class="max-w-7xl mx-auto space-y-8">
            <!-- Page Heading -->
            <div class="flex flex-wrap items-end justify-between gap-4 border-b border-slate-200 pb-5">
                <div>
                    <h1 class="font-serif text-3xl sm:text-4xl font-bold text-slate-900 tracking-tight">
                        Certificate Distribution &amp; Roster Control
                    </h1>
                    <p class="mt-1 text-sm text-slate-600">
                        Import institutional <span class="font-mono font-medium text-navy">@<?= Validator::escape($allowedDomain) ?></span> rosters, dispatch batched email PDFs without server timeouts, and manage revocation status.
                    </p>
                </div>
                <button
                    id="btn-refresh-roster"
                    type="button"
                    class="inline-flex items-center gap-2 min-h-[44px] px-4 py-2 rounded-lg border border-slate-300 bg-white hover:bg-slate-50 text-slate-800 font-medium text-sm shadow-sm transition-colors duration-200 cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-navy"
                >
                    <svg id="icon-refresh" class="w-4 h-4 text-navy" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <polyline points="23 4 23 10 17 10" />
                        <polyline points="1 20 1 14 7 14" />
                        <path d="M3.51 9a9 9 0 0 1 14.85-3.36L23 10M1 14l4.64 4.36A9 9 0 0 0 20.49 15" />
                    </svg>
                    <span>Refresh Data</span>
                </button>
            </div>

            <!-- Live KPI Stat Cards -->
            <section aria-label="Roster summary statistics" class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-5 gap-4">
                <div class="bg-white border border-slate-200 rounded-xl p-4 sm:p-5 shadow-sm">
                    <div class="flex items-center justify-between">
                        <span class="text-xs font-semibold uppercase tracking-wider text-slate-500">Total Roster</span>
                        <span class="w-8 h-8 rounded-lg bg-navy-soft text-navy flex items-center justify-center">
                            <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2" />
                                <circle cx="9" cy="7" r="4" />
                                <path d="M23 21v-2a4 4 0 0 0-3-3.87" />
                                <path d="M16 3.13a4 4 0 0 1 0 7.75" />
                            </svg>
                        </span>
                    </div>
                    <p id="stat-total" class="mt-3 font-serif text-3xl font-bold text-slate-900 tabular-nums">0</p>
                </div>

                <div class="bg-white border border-slate-200 rounded-xl p-4 sm:p-5 shadow-sm">
                    <div class="flex items-center justify-between">
                        <span class="text-xs font-semibold uppercase tracking-wider text-amber-800">Pending</span>
                        <span class="w-8 h-8 rounded-lg bg-amber-50 text-gold flex items-center justify-center">
                            <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <circle cx="12" cy="12" r="10" />
                                <polyline points="12 6 12 12 16 14" />
                            </svg>
                        </span>
                    </div>
                    <p id="stat-pending" class="mt-3 font-serif text-3xl font-bold text-slate-900 tabular-nums">0</p>
                </div>

                <div class="bg-white border border-slate-200 rounded-xl p-4 sm:p-5 shadow-sm">
                    <div class="flex items-center justify-between">
                        <span class="text-xs font-semibold uppercase tracking-wider text-blue-800">Sent</span>
                        <span class="w-8 h-8 rounded-lg bg-blue-50 text-blue-700 flex items-center justify-center">
                            <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <line x1="22" y1="2" x2="11" y2="13" />
                                <polygon points="22 2 15 22 11 13 2 9 22 2" />
                            </svg>
                        </span>
                    </div>
                    <p id="stat-sent" class="mt-3 font-serif text-3xl font-bold text-slate-900 tabular-nums">0</p>
                </div>

                <div class="bg-white border border-slate-200 rounded-xl p-4 sm:p-5 shadow-sm">
                    <div class="flex items-center justify-between">
                        <span class="text-xs font-semibold uppercase tracking-wider text-emerald-800">Claimed</span>
                        <span class="w-8 h-8 rounded-lg bg-verified-soft text-verified flex items-center justify-center">
                            <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.25" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <path d="M22 11.08V12a10 10 0 1 1-5.93-9.14" />
                                <polyline points="22 4 12 14.01 9 11.01" />
                            </svg>
                        </span>
                    </div>
                    <p id="stat-claimed" class="mt-3 font-serif text-3xl font-bold text-slate-900 tabular-nums">0</p>
                </div>

                <div class="col-span-2 sm:col-span-1 bg-white border border-slate-200 rounded-xl p-4 sm:p-5 shadow-sm">
                    <div class="flex items-center justify-between">
                        <span class="text-xs font-semibold uppercase tracking-wider text-red-800">Revoked</span>
                        <span class="w-8 h-8 rounded-lg bg-red-50 text-red-700 flex items-center justify-center">
                            <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <circle cx="12" cy="12" r="10" />
                                <line x1="4.93" y1="4.93" x2="19.07" y2="19.07" />
                            </svg>
                        </span>
                    </div>
                    <p id="stat-revoked" class="mt-3 font-serif text-3xl font-bold text-slate-900 tabular-nums">0</p>
                </div>
            </section>

            <!-- Action Panels Grid (CSV Import + Bulk Dispatcher) -->
            <div class="grid grid-cols-1 lg:grid-cols-12 gap-6">
                <!-- CSV Roster Upload Panel (6 cols) -->
                <section aria-labelledby="heading-csv-upload" class="lg:col-span-6 bg-white border border-slate-200 rounded-xl p-6 shadow-sm flex flex-col">
                    <div class="flex flex-wrap items-start justify-between gap-2 mb-4">
                        <div>
                            <h2 id="heading-csv-upload" class="font-serif text-2xl font-bold text-slate-900">
                                CSV Roster Import
                            </h2>
                            <p class="text-sm text-slate-600 mt-0.5">
                                Upload official graduate/participant records (upserts by institutional email).
                            </p>
                        </div>
                        <button
                            id="btn-download-sample-csv"
                            type="button"
                            class="inline-flex items-center gap-1.5 min-h-[44px] px-3 py-1.5 rounded-lg border border-slate-200 bg-slate-50 hover:bg-slate-100 text-xs font-semibold text-navy transition-colors duration-150 cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-navy"
                        >
                            <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4" />
                                <polyline points="7 10 12 15 17 10" />
                                <line x1="12" y1="15" x2="12" y2="3" />
                            </svg>
                            <span>Sample CSV</span>
                        </button>
                    </div>

                    <div class="mb-4 rounded-lg bg-slate-50 border border-slate-200 p-3 text-xs text-slate-700">
                        <p class="font-semibold text-slate-900 mb-1">Required CSV Header Columns:</p>
                        <code class="block font-mono text-navy break-all">student_id, full_name, email, award_title, event_date</code>
                        <p class="mt-1 text-slate-600">
                            Dates must use <span class="font-mono">YYYY-MM-DD</span>. Non-<span class="font-mono">@<?= Validator::escape($allowedDomain) ?></span> rows are skipped and reported below.
                        </p>
                    </div>

                    <form id="form-csv-upload" class="space-y-4 flex-1 flex flex-col">
                        <div>
                            <label for="csv-file-input" class="block text-sm font-semibold text-slate-800 mb-1.5">
                                Roster CSV File (.csv, max 5 MB)
                            </label>
                            <div
                                id="csv-dropzone"
                                class="relative rounded-xl border-2 border-dashed border-slate-300 hover:border-navy bg-slate-50/70 hover:bg-navy-soft/30 p-5 text-center transition-colors duration-200 cursor-pointer"
                            >
                                <input
                                    id="csv-file-input"
                                    name="csv_file"
                                    type="file"
                                    accept=".csv,text/csv"
                                    class="sr-only"
                                >
                                <svg class="mx-auto w-8 h-8 text-navy/80 mb-2" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                    <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4" />
                                    <polyline points="17 8 12 3 7 8" />
                                    <line x1="12" y1="3" x2="12" y2="15" />
                                </svg>
                                <p id="csv-file-label" class="text-sm font-semibold text-slate-800">
                                    Drop CSV file here or <span class="text-navy underline underline-offset-2">browse computer</span>
                                </p>
                                <p id="csv-file-meta" class="mt-1 text-xs text-slate-500">
                                    UTF-8 encoded CSV recommended (preserves Filipino characters such as &Ntilde; / &ntilde;)
                                </p>
                            </div>
                        </div>

                        <div class="flex items-center gap-3">
                            <button
                                id="btn-upload-csv"
                                type="submit"
                                class="inline-flex items-center justify-center gap-2 min-h-[46px] px-5 py-2.5 rounded-lg bg-navy hover:bg-navy-dark text-white font-semibold text-sm shadow-sm transition-colors duration-200 cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-navy focus-visible:ring-offset-2 disabled:opacity-60 disabled:cursor-not-allowed"
                            >
                                <svg id="spinner-csv" class="hidden w-4 h-4 animate-spin" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                                    <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                    <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v4a4 4 0 00-4 4H4z"></path>
                                </svg>
                                <span id="btn-upload-csv-label">Upload &amp; Import Roster</span>
                            </button>
                        </div>

                        <!-- CSV Import Result Summary -->
                        <div id="csv-result-box" class="hidden rounded-lg border border-slate-200 bg-slate-50 p-4 space-y-3 text-sm">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <p id="csv-result-headline" class="font-semibold text-slate-900"></p>
                                <div class="flex flex-wrap items-center gap-2 text-xs font-semibold tabular-nums">
                                    <span id="csv-count-inserted" class="px-2 py-0.5 rounded bg-verified-soft text-emerald-900 border border-emerald-200">0 inserted</span>
                                    <span id="csv-count-updated" class="px-2 py-0.5 rounded bg-blue-50 text-blue-900 border border-blue-200">0 updated</span>
                                    <span id="csv-count-skipped" class="px-2 py-0.5 rounded bg-amber-50 text-amber-900 border border-amber-200">0 skipped</span>
                                </div>
                            </div>

                            <details id="csv-errors-details" class="hidden group">
                                <summary class="cursor-pointer text-xs font-semibold text-red-800 hover:underline select-none py-1">
                                    View rejected CSV rows (<span id="csv-errors-count">0</span>)
                                </summary>
                                <div class="mt-2 max-h-48 overflow-y-auto overflow-x-auto rounded border border-red-200 bg-white">
                                    <table class="min-w-full divide-y divide-slate-200 text-xs">
                                        <thead class="bg-red-50 text-red-900">
                                            <tr>
                                                <th scope="col" class="px-2.5 py-1.5 text-left font-semibold">Row</th>
                                                <th scope="col" class="px-2.5 py-1.5 text-left font-semibold">Email</th>
                                                <th scope="col" class="px-2.5 py-1.5 text-left font-semibold">Reason</th>
                                            </tr>
                                        </thead>
                                        <tbody id="csv-errors-tbody" class="divide-y divide-slate-100"></tbody>
                                    </table>
                                </div>
                            </details>
                        </div>
                    </form>
                </section>

                <!-- Bulk Send Unsent Panel (6 cols) -->
                <section aria-labelledby="heading-bulk-dispatch" class="lg:col-span-6 bg-white border border-slate-200 rounded-xl p-6 shadow-sm flex flex-col">
                    <div class="mb-4">
                        <h2 id="heading-bulk-dispatch" class="font-serif text-2xl font-bold text-slate-900">
                            Bulk Send Unsent Certificates
                        </h2>
                        <p class="text-sm text-slate-600 mt-0.5">
                            Generates PDFs and dispatches emails in controlled batches to prevent PHP execution timeouts and SMTP throttling.
                        </p>
                    </div>

                    <div class="flex flex-wrap items-end gap-4 mb-5">
                        <div class="w-36">
                            <label for="bulk-batch-size" class="block text-sm font-semibold text-slate-800 mb-1.5">
                                Batch Size (1–20)
                            </label>
                            <input
                                id="bulk-batch-size"
                                type="number"
                                min="1"
                                max="20"
                                value="<?= (int) $defaultBatchSize ?>"
                                class="w-full min-h-[46px] px-3.5 py-2 rounded-lg border border-slate-300 bg-white font-mono text-sm text-slate-900 focus:outline-none focus:border-navy focus:ring-2 focus:ring-navy/25"
                            >
                        </div>

                        <div class="flex flex-wrap items-center gap-2.5 flex-1">
                            <button
                                id="btn-start-bulk"
                                type="button"
                                class="inline-flex items-center justify-center gap-2 min-h-[46px] px-5 py-2.5 rounded-lg bg-gold hover:bg-gold-dark text-white font-semibold text-sm shadow-sm transition-colors duration-200 cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-gold focus-visible:ring-offset-2 disabled:opacity-60 disabled:cursor-not-allowed"
                            >
                                <svg id="spinner-bulk" class="hidden w-4 h-4 animate-spin" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                                    <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                    <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v4a4 4 0 00-4 4H4z"></path>
                                </svg>
                                <svg id="icon-bulk-send" class="w-4 h-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                    <line x1="22" y1="2" x2="11" y2="13" />
                                    <polygon points="22 2 15 22 11 13 2 9 22 2" />
                                </svg>
                                <span id="btn-start-bulk-label">Bulk Send Unsent Certificates</span>
                            </button>

                            <button
                                id="btn-stop-bulk"
                                type="button"
                                class="hidden inline-flex items-center justify-center gap-1.5 min-h-[46px] px-4 py-2.5 rounded-lg border border-red-300 bg-red-50 hover:bg-red-100 text-red-800 font-semibold text-sm transition-colors duration-200 cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-red-700"
                            >
                                <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                    <rect x="6" y="6" width="12" height="12" rx="1" />
                                </svg>
                                <span>Stop Batch</span>
                            </button>
                        </div>
                    </div>

                    <!-- Real-Time Progress Bar & Counters -->
                    <div class="rounded-lg border border-slate-200 bg-slate-50 p-4 space-y-3">
                        <div class="flex items-center justify-between text-xs font-semibold">
                            <span id="bulk-status-text" class="text-slate-700">Idle — ready to dispatch pending certificates</span>
                            <span id="bulk-percent-label" class="font-mono text-navy tabular-nums">0%</span>
                        </div>
                        <div
                            id="bulk-progress-track"
                            role="progressbar"
                            aria-label="Bulk certificate dispatch progress"
                            aria-valuemin="0"
                            aria-valuemax="100"
                            aria-valuenow="0"
                            class="w-full h-2.5 rounded-full bg-slate-200 overflow-hidden"
                        >
                            <div id="bulk-progress-bar" class="h-full bg-navy rounded-full transition-all duration-300" style="width: 0%;"></div>
                        </div>
                        <div class="grid grid-cols-4 gap-2 pt-1 text-center">
                            <div class="rounded bg-white border border-slate-200 py-2 px-1">
                                <p class="text-[11px] font-semibold uppercase tracking-wider text-slate-500">Processed</p>
                                <p id="bulk-count-processed" class="font-mono text-base font-bold text-slate-900 tabular-nums">0</p>
                            </div>
                            <div class="rounded bg-white border border-slate-200 py-2 px-1">
                                <p class="text-[11px] font-semibold uppercase tracking-wider text-emerald-700">Succeeded</p>
                                <p id="bulk-count-succeeded" class="font-mono text-base font-bold text-verified tabular-nums">0</p>
                            </div>
                            <div class="rounded bg-white border border-slate-200 py-2 px-1">
                                <p class="text-[11px] font-semibold uppercase tracking-wider text-red-700">Failed</p>
                                <p id="bulk-count-failed" class="font-mono text-base font-bold text-red-700 tabular-nums">0</p>
                            </div>
                            <div class="rounded bg-white border border-slate-200 py-2 px-1">
                                <p class="text-[11px] font-semibold uppercase tracking-wider text-amber-800">Remaining</p>
                                <p id="bulk-count-remaining" class="font-mono text-base font-bold text-gold tabular-nums">0</p>
                            </div>
                        </div>
                    </div>

                    <!-- Live Batch Activity Log -->
                    <div class="mt-4 flex-1 flex flex-col">
                        <div class="flex items-center justify-between mb-1.5">
                            <span class="text-xs font-semibold uppercase tracking-wider text-slate-600">Live Dispatch Log</span>
                            <button id="btn-clear-bulk-log" type="button" class="text-xs font-medium text-slate-500 hover:text-navy cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-navy rounded px-1">
                                Clear log
                            </button>
                        </div>
                        <div id="bulk-log-list" aria-live="polite" class="h-36 overflow-y-auto rounded-lg border border-slate-200 bg-slate-900 text-slate-100 p-3 font-mono text-xs space-y-1.5">
                            <p class="text-slate-400">Waiting for bulk dispatch run...</p>
                        </div>
                    </div>
                </section>
            </div>

            <!-- Live Recipients Table -->
            <section aria-labelledby="heading-roster-table" class="bg-white border border-slate-200 rounded-xl shadow-sm overflow-hidden">
                <div class="p-6 border-b border-slate-200 space-y-4">
                    <div class="flex flex-wrap items-center justify-between gap-4">
                        <div>
                            <h2 id="heading-roster-table" class="font-serif text-2xl font-bold text-slate-900">
                                Official Recipients Roster
                            </h2>
                            <p id="roster-count-subtitle" class="text-sm text-slate-600 mt-0.5">
                                Loading recipient records...
                            </p>
                        </div>

                        <!-- Search Input -->
                        <div class="w-full sm:w-80">
                            <label for="roster-search" class="sr-only">Search recipients by name, email, student ID, award, or certificate code</label>
                            <div class="relative">
                                <span class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3.5 text-slate-500">
                                    <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                        <circle cx="11" cy="11" r="8" />
                                        <line x1="21" y1="21" x2="16.65" y2="16.65" />
                                    </svg>
                                </span>
                                <input
                                    id="roster-search"
                                    type="search"
                                    placeholder="Search name, @<?= Validator::escape($allowedDomain) ?>, ID, code..."
                                    class="w-full min-h-[44px] pl-10 pr-4 py-2 rounded-lg border border-slate-300 bg-white text-sm text-slate-900 placeholder:text-slate-400 focus:outline-none focus:border-navy focus:ring-2 focus:ring-navy/25"
                                >
                            </div>
                        </div>
                    </div>

                    <!-- Status Filter Pills -->
                    <div role="group" aria-label="Filter recipients by status" class="flex flex-wrap items-center gap-2">
                        <button type="button" data-filter="all" aria-pressed="true" class="filter-pill min-h-[40px] px-3.5 py-1.5 rounded-full text-xs font-semibold border transition-colors duration-150 cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-navy bg-navy text-white border-navy">
                            All
                        </button>
                        <button type="button" data-filter="pending" aria-pressed="false" class="filter-pill min-h-[40px] px-3.5 py-1.5 rounded-full text-xs font-semibold border transition-colors duration-150 cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-navy bg-white text-slate-700 border-slate-300 hover:bg-slate-50">
                            Pending
                        </button>
                        <button type="button" data-filter="sent" aria-pressed="false" class="filter-pill min-h-[40px] px-3.5 py-1.5 rounded-full text-xs font-semibold border transition-colors duration-150 cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-navy bg-white text-slate-700 border-slate-300 hover:bg-slate-50">
                            Sent
                        </button>
                        <button type="button" data-filter="claimed" aria-pressed="false" class="filter-pill min-h-[40px] px-3.5 py-1.5 rounded-full text-xs font-semibold border transition-colors duration-150 cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-navy bg-white text-slate-700 border-slate-300 hover:bg-slate-50">
                            Claimed
                        </button>
                        <button type="button" data-filter="revoked" aria-pressed="false" class="filter-pill min-h-[40px] px-3.5 py-1.5 rounded-full text-xs font-semibold border transition-colors duration-150 cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-navy bg-white text-slate-700 border-slate-300 hover:bg-slate-50">
                            Revoked
                        </button>
                    </div>
                </div>

                <!-- Table Error Banner -->
                <div id="roster-error-banner" role="alert" class="hidden mx-6 my-4 rounded-lg border border-red-300 bg-red-50 px-4 py-3 text-sm font-medium text-red-900"></div>

                <!-- Scrollable Table Container -->
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-slate-200 text-sm">
                        <thead class="bg-slate-50 text-slate-700 text-xs uppercase tracking-wider">
                            <tr>
                                <th scope="col" class="px-4 py-3.5 text-left font-semibold">Student ID</th>
                                <th scope="col" class="px-4 py-3.5 text-left font-semibold">Recipient &amp; Institutional Email</th>
                                <th scope="col" class="px-4 py-3.5 text-left font-semibold">Award &amp; Issue Date</th>
                                <th scope="col" class="px-4 py-3.5 text-left font-semibold">Certificate ID</th>
                                <th scope="col" class="px-4 py-3.5 text-left font-semibold">Status</th>
                                <th scope="col" class="px-4 py-3.5 text-right font-semibold">Actions</th>
                            </tr>
                        </thead>
                        <tbody id="roster-tbody" class="divide-y divide-slate-200 bg-white">
                            <tr>
                                <td colspan="6" class="px-6 py-10 text-center text-slate-500">
                                    Loading recipient roster...
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </section>

            <!-- Recent Audit Activity Feed -->
            <section aria-labelledby="heading-audit-feed" class="bg-white border border-slate-200 rounded-xl shadow-sm overflow-hidden">
                <div class="px-6 py-4 border-b border-slate-200 flex items-center justify-between gap-3">
                    <div>
                        <h2 id="heading-audit-feed" class="font-serif text-2xl font-bold text-slate-900">
                            Recent Audit Activity
                        </h2>
                        <p class="text-xs text-slate-600 mt-0.5">Latest 15 security, import, claim, and dispatch events recorded in the database.</p>
                    </div>
                </div>
                <ul id="audit-feed-list" class="divide-y divide-slate-200">
                    <li class="px-6 py-6 text-sm text-slate-500 text-center">Loading audit trail...</li>
                </ul>
            </section>
        </div>
    </main>

    <!-- Accessible Confirmation Modal (Revoke / Restore) -->
    <div id="confirm-modal" role="dialog" aria-modal="true" aria-labelledby="confirm-modal-title" aria-describedby="confirm-modal-desc" class="hidden fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/50 backdrop-blur-sm">
        <div class="bg-white border border-slate-200 rounded-xl max-w-md w-full p-6 shadow-xl space-y-4">
            <div class="flex items-start gap-3">
                <span id="confirm-modal-icon" class="flex items-center justify-center w-10 h-10 rounded-full bg-red-100 text-red-700 shrink-0">
                    <svg class="w-5 h-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z" />
                        <line x1="12" y1="9" x2="12" y2="13" />
                        <line x1="12" y1="17" x2="12.01" y2="17" />
                    </svg>
                </span>
                <div>
                    <h3 id="confirm-modal-title" class="font-serif text-xl font-bold text-slate-900">Confirm Action</h3>
                    <p id="confirm-modal-desc" class="mt-1 text-sm text-slate-600 leading-relaxed"></p>
                </div>
            </div>
            <div class="flex items-center justify-end gap-2.5 pt-2">
                <button id="btn-modal-cancel" type="button" class="min-h-[44px] px-4 py-2 rounded-lg border border-slate-300 bg-white hover:bg-slate-50 text-slate-800 text-sm font-medium transition-colors duration-150 cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-navy">
                    Cancel
                </button>
                <button id="btn-modal-confirm" type="button" class="min-h-[44px] px-4 py-2 rounded-lg bg-red-700 hover:bg-red-800 text-white text-sm font-semibold transition-colors duration-150 cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-red-700">
                    Confirm
                </button>
            </div>
        </div>
    </div>

    <script>
        (() => {
            const CSRF_TOKEN = <?= json_encode($csrfToken, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) ?>;
            const ALLOWED_DOMAIN = <?= json_encode($allowedDomain, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) ?>;

            const state = {
                statusFilter: 'all',
                searchQuery: '',
                searchDebounceTimer: null,
                stats: { total: 0, pending: 0, sent: 0, claimed: 0, revoked: 0 },
                isBulkRunning: false,
                bulkCancelRequested: false,
                pendingModalAction: null
            };

            const els = {
                toastContainer: document.getElementById('toast-container'),
                btnRefresh: document.getElementById('btn-refresh-roster'),
                iconRefresh: document.getElementById('icon-refresh'),
                statTotal: document.getElementById('stat-total'),
                statPending: document.getElementById('stat-pending'),
                statSent: document.getElementById('stat-sent'),
                statClaimed: document.getElementById('stat-claimed'),
                statRevoked: document.getElementById('stat-revoked'),
                formCsvUpload: document.getElementById('form-csv-upload'),
                csvDropzone: document.getElementById('csv-dropzone'),
                csvFileInput: document.getElementById('csv-file-input'),
                csvFileLabel: document.getElementById('csv-file-label'),
                csvFileMeta: document.getElementById('csv-file-meta'),
                btnUploadCsv: document.getElementById('btn-upload-csv'),
                btnUploadCsvLabel: document.getElementById('btn-upload-csv-label'),
                spinnerCsv: document.getElementById('spinner-csv'),
                btnDownloadSampleCsv: document.getElementById('btn-download-sample-csv'),
                csvResultBox: document.getElementById('csv-result-box'),
                csvResultHeadline: document.getElementById('csv-result-headline'),
                csvCountInserted: document.getElementById('csv-count-inserted'),
                csvCountUpdated: document.getElementById('csv-count-updated'),
                csvCountSkipped: document.getElementById('csv-count-skipped'),
                csvErrorsDetails: document.getElementById('csv-errors-details'),
                csvErrorsCount: document.getElementById('csv-errors-count'),
                csvErrorsTbody: document.getElementById('csv-errors-tbody'),
                bulkBatchSize: document.getElementById('bulk-batch-size'),
                btnStartBulk: document.getElementById('btn-start-bulk'),
                btnStartBulkLabel: document.getElementById('btn-start-bulk-label'),
                spinnerBulk: document.getElementById('spinner-bulk'),
                iconBulkSend: document.getElementById('icon-bulk-send'),
                btnStopBulk: document.getElementById('btn-stop-bulk'),
                bulkStatusText: document.getElementById('bulk-status-text'),
                bulkPercentLabel: document.getElementById('bulk-percent-label'),
                bulkProgressTrack: document.getElementById('bulk-progress-track'),
                bulkProgressBar: document.getElementById('bulk-progress-bar'),
                bulkCountProcessed: document.getElementById('bulk-count-processed'),
                bulkCountSucceeded: document.getElementById('bulk-count-succeeded'),
                bulkCountFailed: document.getElementById('bulk-count-failed'),
                bulkCountRemaining: document.getElementById('bulk-count-remaining'),
                bulkLogList: document.getElementById('bulk-log-list'),
                btnClearBulkLog: document.getElementById('btn-clear-bulk-log'),
                rosterSearch: document.getElementById('roster-search'),
                rosterCountSubtitle: document.getElementById('roster-count-subtitle'),
                rosterErrorBanner: document.getElementById('roster-error-banner'),
                rosterTbody: document.getElementById('roster-tbody'),
                auditFeedList: document.getElementById('audit-feed-list'),
                filterPills: document.querySelectorAll('.filter-pill'),
                confirmModal: document.getElementById('confirm-modal'),
                confirmModalTitle: document.getElementById('confirm-modal-title'),
                confirmModalDesc: document.getElementById('confirm-modal-desc'),
                confirmModalIcon: document.getElementById('confirm-modal-icon'),
                btnModalCancel: document.getElementById('btn-modal-cancel'),
                btnModalConfirm: document.getElementById('btn-modal-confirm')
            };

            function escapeHtml(value) {
                return String(value ?? '')
                    .replace(/&/g, '&amp;')
                    .replace(/</g, '&lt;')
                    .replace(/>/g, '&gt;')
                    .replace(/"/g, '&quot;')
                    .replace(/'/g, '&#39;');
            }

            function formatEventDate(isoDate) {
                if (!isoDate) return '—';
                const parsed = new Date(isoDate + 'T00:00:00');
                if (Number.isNaN(parsed.getTime())) return isoDate;
                return parsed.toLocaleDateString('en-US', { year: 'numeric', month: 'short', day: 'numeric' });
            }

            function showToast(message, type = 'info') {
                const palette = {
                    success: 'bg-verified-soft border-emerald-300 text-emerald-950',
                    error: 'bg-red-50 border-red-300 text-red-950',
                    warning: 'bg-amber-50 border-amber-300 text-amber-950',
                    info: 'bg-white border-navy/30 text-slate-900'
                };
                const toast = document.createElement('div');
                toast.className = 'pointer-events-auto rounded-xl border px-4 py-3 shadow-lg flex items-start justify-between gap-3 text-sm font-medium transition-opacity duration-200 ' + (palette[type] || palette.info);
                toast.innerHTML =
                    '<span class="leading-snug">' + escapeHtml(message) + '</span>' +
                    '<button type="button" aria-label="Dismiss notification" class="shrink-0 p-1 rounded hover:bg-black/5 cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-navy">' +
                        '<svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>' +
                    '</button>';

                toast.querySelector('button').addEventListener('click', () => toast.remove());
                els.toastContainer.appendChild(toast);

                setTimeout(() => {
                    toast.style.opacity = '0';
                    setTimeout(() => toast.remove(), 220);
                }, 5000);
            }

            function statusBadgeHtml(status) {
                const map = {
                    pending: { cls: 'bg-amber-50 text-amber-900 border-amber-200', dot: 'bg-gold', label: 'Pending' },
                    sent: { cls: 'bg-blue-50 text-blue-900 border-blue-200', dot: 'bg-blue-600', label: 'Sent' },
                    claimed: { cls: 'bg-verified-soft text-emerald-900 border-emerald-200', dot: 'bg-verified', label: 'Claimed' },
                    revoked: { cls: 'bg-red-50 text-red-900 border-red-200', dot: 'bg-red-700', label: 'Revoked' }
                };
                const cfg = map[status] || { cls: 'bg-slate-100 text-slate-800 border-slate-200', dot: 'bg-slate-500', label: status };
                return '<span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-xs font-semibold border ' + cfg.cls + '">' +
                    '<span class="w-1.5 h-1.5 rounded-full ' + cfg.dot + '" aria-hidden="true"></span>' +
                    escapeHtml(cfg.label) +
                '</span>';
            }

            function renderStats(stats) {
                state.stats = {
                    total: Number(stats.total || 0),
                    pending: Number(stats.pending || 0),
                    sent: Number(stats.sent || 0),
                    claimed: Number(stats.claimed || 0),
                    revoked: Number(stats.revoked || 0)
                };
                els.statTotal.textContent = String(state.stats.total);
                els.statPending.textContent = String(state.stats.pending);
                els.statSent.textContent = String(state.stats.sent);
                els.statClaimed.textContent = String(state.stats.claimed);
                els.statRevoked.textContent = String(state.stats.revoked);

                if (!state.isBulkRunning) {
                    els.bulkCountRemaining.textContent = String(state.stats.pending);
                }
            }

            function renderRecipientsTable(recipients) {
                const count = Array.isArray(recipients) ? recipients.length : 0;
                els.rosterCountSubtitle.textContent = 'Showing ' + count + ' recipient record' + (count === 1 ? '' : 's') +
                    (state.statusFilter !== 'all' ? ' filtered by "' + state.statusFilter + '"' : '') +
                    (state.searchQuery ? ' matching "' + state.searchQuery + '"' : '') + '.';

                if (count === 0) {
                    els.rosterTbody.innerHTML =
                        '<tr><td colspan="6" class="px-6 py-12 text-center text-slate-500">' +
                            '<p class="font-medium text-slate-700">No recipient records match your current filter.</p>' +
                            '<p class="text-xs text-slate-500 mt-1">Import a CSV roster above or adjust your search query.</p>' +
                        '</td></tr>';
                    return;
                }

                const rowsHtml = recipients.map((rec) => {
                    const id = Number(rec.id);
                    const isRevoked = rec.status === 'revoked';
                    const previewUrl = '../api/download.php?admin_preview=1&recipient_id=' + encodeURIComponent(String(id)) + '&inline=1';
                    const verifyUrl = '../verify.php?code=' + encodeURIComponent(String(rec.certificate_code || ''));

                    return '<tr class="hover:bg-slate-50/80 transition-colors duration-150">' +
                        '<td class="px-4 py-3.5 whitespace-nowrap font-mono text-xs font-semibold text-slate-800">' +
                            escapeHtml(rec.student_id) +
                        '</td>' +
                        '<td class="px-4 py-3.5">' +
                            '<p class="font-semibold text-slate-900">' + escapeHtml(rec.full_name) + '</p>' +
                            '<p class="font-mono text-xs text-slate-600 break-all">' + escapeHtml(rec.email) + '</p>' +
                        '</td>' +
                        '<td class="px-4 py-3.5">' +
                            '<p class="font-medium text-slate-900">' + escapeHtml(rec.award_title) + '</p>' +
                            '<p class="text-xs text-slate-600 mt-0.5">' + escapeHtml(formatEventDate(rec.event_date)) + '</p>' +
                        '</td>' +
                        '<td class="px-4 py-3.5 whitespace-nowrap">' +
                            '<a href="' + verifyUrl + '" target="_blank" rel="noopener noreferrer" class="inline-flex items-center gap-1 font-mono text-xs font-semibold text-navy hover:underline focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-navy rounded px-1 py-0.5">' +
                                '<span>' + escapeHtml(rec.certificate_code) + '</span>' +
                                '<svg class="w-3.5 h-3.5 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"/><polyline points="15 3 21 3 21 9"/><line x1="10" y1="14" x2="21" y2="3"/></svg>' +
                            '</a>' +
                        '</td>' +
                        '<td class="px-4 py-3.5 whitespace-nowrap">' +
                            statusBadgeHtml(rec.status) +
                        '</td>' +
                        '<td class="px-4 py-3.5 whitespace-nowrap text-right">' +
                            '<div class="inline-flex items-center justify-end gap-1.5">' +
                                '<a href="' + previewUrl + '" target="_blank" rel="noopener noreferrer" title="Preview PDF" class="inline-flex items-center gap-1 min-h-[36px] px-2.5 py-1.5 rounded-md border border-slate-300 bg-white hover:bg-slate-50 text-xs font-semibold text-slate-800 transition-colors duration-150 cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-navy">' +
                                    '<svg class="w-3.5 h-3.5 text-navy shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>' +
                                    '<span>Preview</span>' +
                                '</a>' +
                                '<button type="button" data-action="resend" data-id="' + id + '" data-name="' + escapeHtml(rec.full_name) + '" ' + (isRevoked ? 'disabled' : '') + ' class="inline-flex items-center gap-1 min-h-[36px] px-2.5 py-1.5 rounded-md border border-navy/30 bg-navy-soft/70 hover:bg-navy hover:text-white text-xs font-semibold text-navy transition-colors duration-150 cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-navy disabled:opacity-40 disabled:cursor-not-allowed">' +
                                    '<svg class="w-3.5 h-3.5 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><line x1="22" y1="2" x2="11" y2="13"/><polygon points="22 2 15 22 11 13 2 9 22 2"/></svg>' +
                                    '<span>Resend</span>' +
                                '</button>' +
                                '<button type="button" data-action="toggle_revoke" data-id="' + id + '" data-revoked="' + (isRevoked ? '1' : '0') + '" data-name="' + escapeHtml(rec.full_name) + '" data-code="' + escapeHtml(rec.certificate_code) + '" class="inline-flex items-center gap-1 min-h-[36px] px-2.5 py-1.5 rounded-md border text-xs font-semibold transition-colors duration-150 cursor-pointer focus-visible:outline-none focus-visible:ring-2 ' +
                                    (isRevoked
                                        ? 'border-emerald-300 bg-verified-soft hover:bg-verified hover:text-white text-emerald-900 focus-visible:ring-verified'
                                        : 'border-red-200 bg-red-50 hover:bg-red-700 hover:text-white text-red-800 focus-visible:ring-red-700') + '">' +
                                    '<span>' + (isRevoked ? 'Restore' : 'Revoke') + '</span>' +
                                '</button>' +
                            '</div>' +
                        '</td>' +
                    '</tr>';
                }).join('');

                els.rosterTbody.innerHTML = rowsHtml;
            }

            function renderAuditFeed(logs) {
                if (!Array.isArray(logs) || logs.length === 0) {
                    els.auditFeedList.innerHTML = '<li class="px-6 py-8 text-sm text-slate-500 text-center">No audit events recorded yet.</li>';
                    return;
                }

                els.auditFeedList.innerHTML = logs.map((entry) => {
                    const actionLabel = String(entry.action || 'event').replace(/_/g, ' ');
                    const recipientMeta = entry.full_name
                        ? ' &middot; <span class="font-medium text-slate-900">' + escapeHtml(entry.full_name) + '</span>' +
                          (entry.certificate_code ? ' (<span class="font-mono text-xs text-navy">' + escapeHtml(entry.certificate_code) + '</span>)' : '')
                        : '';

                    let badgeStyle = 'bg-slate-100 text-slate-800 border-slate-200';
                    if (String(entry.action).includes('failed') || String(entry.action).includes('revoked')) {
                        badgeStyle = 'bg-red-50 text-red-800 border-red-200';
                    } else if (String(entry.action).includes('claimed') || String(entry.action).includes('sent') || String(entry.action).includes('restored')) {
                        badgeStyle = 'bg-verified-soft text-emerald-900 border-emerald-200';
                    } else if (String(entry.action).includes('csv') || String(entry.action).includes('admin')) {
                        badgeStyle = 'bg-navy-soft text-navy border-navy/20';
                    }

                    return '<li class="px-6 py-3.5 flex flex-col sm:flex-row sm:items-center justify-between gap-2 text-sm">' +
                        '<div class="min-w-0">' +
                            '<div class="flex flex-wrap items-center gap-2">' +
                                '<span class="inline-flex items-center px-2 py-0.5 rounded text-[11px] font-semibold uppercase tracking-wide border ' + badgeStyle + '">' + escapeHtml(actionLabel) + '</span>' +
                                '<span class="text-slate-700">' + escapeHtml(entry.details || '') + '</span>' +
                            '</div>' +
                            (recipientMeta ? '<p class="text-xs text-slate-600 mt-1">' + recipientMeta.replace(/^ &middot; /, '') + '</p>' : '') +
                        '</div>' +
                        '<div class="text-xs text-slate-500 font-mono shrink-0 sm:text-right tabular-nums">' +
                            '<p>' + escapeHtml(entry.created_at || '') + '</p>' +
                            (entry.ip_address ? '<p class="text-[11px] text-slate-400">IP: ' + escapeHtml(entry.ip_address) + '</p>' : '') +
                        '</div>' +
                    '</li>';
                }).join('');
            }

            async function loadRoster() {
                els.rosterErrorBanner.classList.add('hidden');
                els.iconRefresh.classList.add('animate-spin');

                const params = new URLSearchParams();
                params.set('status', state.statusFilter);
                if (state.searchQuery.trim() !== '') {
                    params.set('q', state.searchQuery.trim());
                }

                try {
                    const response = await fetch('../api/bulk-send.php?' + params.toString(), {
                        method: 'GET',
                        headers: { 'Accept': 'application/json' },
                        credentials: 'same-origin'
                    });

                    if (response.status === 401) {
                        window.location.href = 'login.php';
                        return;
                    }

                    const payload = await response.json();
                    if (!response.ok || !payload || !payload.success || !payload.data) {
                        throw new Error((payload && payload.message) ? payload.message : 'Unable to load roster data.');
                    }

                    renderStats(payload.data.stats || {});
                    renderRecipientsTable(payload.data.recipients || []);
                    renderAuditFeed(payload.data.audit_logs || []);
                } catch (err) {
                    const msg = err instanceof Error ? err.message : 'Network error loading dashboard data.';
                    els.rosterErrorBanner.textContent = msg;
                    els.rosterErrorBanner.classList.remove('hidden');
                } finally {
                    els.iconRefresh.classList.remove('animate-spin');
                }
            }

            // Filter Pills
            els.filterPills.forEach((pill) => {
                pill.addEventListener('click', () => {
                    state.statusFilter = pill.dataset.filter || 'all';
                    els.filterPills.forEach((p) => {
                        const active = p === pill;
                        p.setAttribute('aria-pressed', active ? 'true' : 'false');
                        p.className = 'filter-pill min-h-[40px] px-3.5 py-1.5 rounded-full text-xs font-semibold border transition-colors duration-150 cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-navy ' +
                            (active ? 'bg-navy text-white border-navy' : 'bg-white text-slate-700 border-slate-300 hover:bg-slate-50');
                    });
                    loadRoster();
                });
            });

            // Debounced Search
            els.rosterSearch.addEventListener('input', () => {
                if (state.searchDebounceTimer) {
                    clearTimeout(state.searchDebounceTimer);
                }
                state.searchDebounceTimer = setTimeout(() => {
                    state.searchQuery = els.rosterSearch.value;
                    loadRoster();
                }, 300);
            });

            els.btnRefresh.addEventListener('click', () => loadRoster());

            // CSV Dropzone & File Picker
            function updateSelectedFileUi(file) {
                if (!file) {
                    els.csvFileLabel.innerHTML = 'Drop CSV file here or <span class="text-navy underline underline-offset-2">browse computer</span>';
                    els.csvFileMeta.textContent = 'UTF-8 encoded CSV recommended (preserves Filipino characters such as Ñ / ñ)';
                    return;
                }
                const sizeKb = Math.max(1, Math.round(file.size / 1024));
                els.csvFileLabel.textContent = 'Selected: ' + file.name;
                els.csvFileMeta.textContent = sizeKb + ' KB — ready to upload and validate';
            }

            els.csvDropzone.addEventListener('click', () => els.csvFileInput.click());
            els.csvFileInput.addEventListener('change', () => {
                updateSelectedFileUi(els.csvFileInput.files && els.csvFileInput.files[0]);
            });

            ['dragenter', 'dragover'].forEach((evt) => {
                els.csvDropzone.addEventListener(evt, (e) => {
                    e.preventDefault();
                    els.csvDropzone.classList.add('border-navy', 'bg-navy-soft/50');
                });
            });
            ['dragleave', 'drop'].forEach((evt) => {
                els.csvDropzone.addEventListener(evt, (e) => {
                    e.preventDefault();
                    els.csvDropzone.classList.remove('border-navy', 'bg-navy-soft/50');
                });
            });
            els.csvDropzone.addEventListener('drop', (e) => {
                const file = e.dataTransfer && e.dataTransfer.files && e.dataTransfer.files[0];
                if (file) {
                    const dt = new DataTransfer();
                    dt.items.add(file);
                    els.csvFileInput.files = dt.files;
                    updateSelectedFileUi(file);
                }
            });

            // Sample CSV Download Helper
            els.btnDownloadSampleCsv.addEventListener('click', () => {
                const sample = [
                    'student_id,full_name,email,award_title,event_date',
                    '2026-0001,"Ma. Peñalosa Niño-Dela Cruz",ma.penalosa@' + ALLOWED_DOMAIN + ',"Career Ready: Creating Resumes and Application Letters.",2026-08-28',
                    '2026-0002,"Jhon Estrabo",estrabojhon@' + ALLOWED_DOMAIN + ',"Career Ready: Creating Resumes and Application Letters.",2026-08-28'
                ].join('\r\n');
                const blob = new Blob(['\uFEFF' + sample], { type: 'text/csv;charset=utf-8;' });
                const url = URL.createObjectURL(blob);
                const link = document.createElement('a');
                link.href = url;
                link.download = 'sac-roster-template.csv';
                document.body.appendChild(link);
                link.click();
                link.remove();
                URL.revokeObjectURL(url);
            });

            // CSV Upload Form Submit
            els.formCsvUpload.addEventListener('submit', async (event) => {
                event.preventDefault();
                const file = els.csvFileInput.files && els.csvFileInput.files[0];
                if (!file) {
                    showToast('Please select a .csv file before importing.', 'warning');
                    return;
                }

                const formData = new FormData();
                formData.append('csv_file', file);

                els.btnUploadCsv.disabled = true;
                els.spinnerCsv.classList.remove('hidden');
                els.btnUploadCsvLabel.textContent = 'Importing Roster...';

                try {
                    const response = await fetch('../api/upload-csv.php', {
                        method: 'POST',
                        headers: {
                            'X-CSRF-Token': CSRF_TOKEN,
                            'Accept': 'application/json'
                        },
                        body: formData,
                        credentials: 'same-origin'
                    });

                    if (response.status === 401) {
                        window.location.href = 'login.php';
                        return;
                    }

                    const payload = await response.json();
                    if (!response.ok || !payload || !payload.success) {
                        showToast((payload && payload.message) ? payload.message : 'CSV import failed.', 'error');
                        return;
                    }

                    const data = payload.data || {};
                    els.csvResultHeadline.textContent = payload.message || 'CSV import complete.';
                    els.csvCountInserted.textContent = Number(data.inserted || 0) + ' inserted';
                    els.csvCountUpdated.textContent = Number(data.updated || 0) + ' updated';
                    els.csvCountSkipped.textContent = Number(data.skipped || 0) + ' skipped';

                    const errors = Array.isArray(data.errors) ? data.errors : [];
                    if (errors.length > 0) {
                        els.csvErrorsCount.textContent = String(errors.length);
                        els.csvErrorsTbody.innerHTML = errors.map((errItem) =>
                            '<tr>' +
                                '<td class="px-2.5 py-1.5 font-mono text-slate-700">' + escapeHtml(errItem.row) + '</td>' +
                                '<td class="px-2.5 py-1.5 font-mono text-slate-800 break-all">' + escapeHtml(errItem.email || '—') + '</td>' +
                                '<td class="px-2.5 py-1.5 text-red-800">' + escapeHtml(errItem.reason || 'Validation failed') + '</td>' +
                            '</tr>'
                        ).join('');
                        els.csvErrorsDetails.classList.remove('hidden');
                        els.csvErrorsDetails.open = true;
                    } else {
                        els.csvErrorsDetails.classList.add('hidden');
                        els.csvErrorsTbody.innerHTML = '';
                    }

                    els.csvResultBox.classList.remove('hidden');
                    showToast(payload.message || 'CSV roster imported.', errors.length > 0 ? 'warning' : 'success');
                    els.csvFileInput.value = '';
                    updateSelectedFileUi(null);
                    await loadRoster();
                } catch (err) {
                    showToast(err instanceof Error ? err.message : 'Network error during CSV import.', 'error');
                } finally {
                    els.btnUploadCsv.disabled = false;
                    els.spinnerCsv.classList.add('hidden');
                    els.btnUploadCsvLabel.textContent = 'Upload & Import Roster';
                }
            });

            // Bulk Send Helpers
            function appendBulkLog(text, level = 'info') {
                if (els.bulkLogList.dataset.hasEntries !== '1') {
                    els.bulkLogList.innerHTML = '';
                    els.bulkLogList.dataset.hasEntries = '1';
                }
                const colorClass = level === 'success'
                    ? 'text-emerald-300'
                    : level === 'error'
                        ? 'text-red-300'
                        : level === 'warning'
                            ? 'text-amber-300'
                            : 'text-slate-300';
                const p = document.createElement('p');
                p.className = colorClass;
                const time = new Date().toLocaleTimeString('en-US', { hour12: false });
                p.textContent = '[' + time + '] ' + text;
                els.bulkLogList.appendChild(p);
                els.bulkLogList.scrollTop = els.bulkLogList.scrollHeight;
            }

            els.btnClearBulkLog.addEventListener('click', () => {
                els.bulkLogList.innerHTML = '<p class="text-slate-400">Log cleared. Ready for next batch run.</p>';
                els.bulkLogList.dataset.hasEntries = '0';
            });

            function updateBulkProgressUi(processed, succeeded, failed, remaining, initialTotal) {
                els.bulkCountProcessed.textContent = String(processed);
                els.bulkCountSucceeded.textContent = String(succeeded);
                els.bulkCountFailed.textContent = String(failed);
                els.bulkCountRemaining.textContent = String(remaining);

                const denominator = Math.max(initialTotal, processed + remaining, 1);
                const pct = Math.min(100, Math.round((processed / denominator) * 100));
                els.bulkPercentLabel.textContent = pct + '%';
                els.bulkProgressBar.style.width = pct + '%';
                els.bulkProgressTrack.setAttribute('aria-valuenow', String(pct));
            }

            els.btnStopBulk.addEventListener('click', () => {
                state.bulkCancelRequested = true;
                els.btnStopBulk.disabled = true;
                els.bulkStatusText.textContent = 'Stopping after current batch completes...';
                appendBulkLog('Stop requested by administrator; finishing active batch...', 'warning');
            });

            els.btnStartBulk.addEventListener('click', async () => {
                if (state.isBulkRunning) return;

                const parsedSize = parseInt(els.bulkBatchSize.value, 10);
                const batchSize = Number.isNaN(parsedSize) ? <?= (int) $defaultBatchSize ?> : Math.max(1, Math.min(20, parsedSize));
                els.bulkBatchSize.value = String(batchSize);

                state.isBulkRunning = true;
                state.bulkCancelRequested = false;

                els.btnStartBulk.disabled = true;
                els.bulkBatchSize.disabled = true;
                els.spinnerBulk.classList.remove('hidden');
                els.iconBulkSend.classList.add('hidden');
                els.btnStartBulkLabel.textContent = 'Dispatching Batches...';
                els.btnStopBulk.classList.remove('hidden');
                els.btnStopBulk.disabled = false;

                let totalProcessed = 0;
                let totalSucceeded = 0;
                let totalFailed = 0;
                let failedIds = [];
                let initialPending = state.stats.pending;
                let batchIndex = 0;

                updateBulkProgressUi(0, 0, 0, initialPending, initialPending);
                appendBulkLog('Starting bulk certificate dispatch (batch size: ' + batchSize + ')...', 'info');

                try {
                    while (!state.bulkCancelRequested) {
                        batchIndex += 1;
                        els.bulkStatusText.textContent = 'Processing batch #' + batchIndex + '...';

                        const response = await fetch('../api/bulk-send.php', {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/json',
                                'X-CSRF-Token': CSRF_TOKEN,
                                'Accept': 'application/json'
                            },
                            body: JSON.stringify({
                                action: 'bulk_batch',
                                batch_size: batchSize,
                                exclude_ids: failedIds
                            }),
                            credentials: 'same-origin'
                        });

                        if (response.status === 401) {
                            window.location.href = 'login.php';
                            return;
                        }

                        const payload = await response.json();
                        if (!response.ok || !payload || !payload.success || !payload.data) {
                            throw new Error((payload && payload.message) ? payload.message : 'Batch request failed.');
                        }

                        const data = payload.data;
                        const processed = Number(data.processed || 0);
                        const succeeded = Number(data.succeeded || 0);
                        const failed = Number(data.failed || 0);
                        const remaining = Number(data.remaining_pending || 0);

                        totalProcessed += processed;
                        totalSucceeded += succeeded;
                        totalFailed += failed;

                        if (Array.isArray(data.failed_ids)) {
                            for (const fid of data.failed_ids) {
                                const numericId = Number(fid);
                                if (numericId > 0 && !failedIds.includes(numericId)) {
                                    failedIds.push(numericId);
                                }
                            }
                        }

                        if (Array.isArray(data.batch_results)) {
                            for (const item of data.batch_results) {
                                const label = (item.full_name || 'Recipient') + ' <' + (item.email || '') + '> [' + (item.certificate_code || '') + ']';
                                if (item.success) {
                                    appendBulkLog('SENT: ' + label, 'success');
                                } else {
                                    appendBulkLog('FAILED: ' + label + ' — ' + (item.message || 'Send error'), 'error');
                                }
                            }
                        }

                        if (batchIndex === 1 && initialPending === 0) {
                            initialPending = processed + remaining;
                        }
                        updateBulkProgressUi(totalProcessed, totalSucceeded, totalFailed, remaining, initialPending);

                        if (processed === 0 || remaining === 0) {
                            if (totalProcessed === 0) {
                                els.bulkStatusText.textContent = 'No pending certificates found to send.';
                                appendBulkLog('No pending recipients found.', 'info');
                                showToast('No pending certificates require dispatch.', 'info');
                            } else {
                                els.bulkStatusText.textContent = 'Completed — ' + totalSucceeded + ' sent, ' + totalFailed + ' failed.';
                                appendBulkLog('Bulk run finished: ' + totalSucceeded + ' succeeded, ' + totalFailed + ' failed.', totalFailed > 0 ? 'warning' : 'success');
                                showToast('Bulk dispatch complete: ' + totalSucceeded + ' sent, ' + totalFailed + ' failed.', totalFailed > 0 ? 'warning' : 'success');
                            }
                            break;
                        }
                    }

                    if (state.bulkCancelRequested) {
                        els.bulkStatusText.textContent = 'Paused by admin — ' + totalSucceeded + ' sent, ' + totalFailed + ' failed.';
                        appendBulkLog('Bulk dispatch stopped cleanly after batch #' + batchIndex + '.', 'warning');
                        showToast('Bulk dispatch stopped by administrator.', 'info');
                    }
                } catch (err) {
                    const msg = err instanceof Error ? err.message : 'Network error during bulk dispatch.';
                    els.bulkStatusText.textContent = 'Stopped due to error: ' + msg;
                    appendBulkLog('ERROR: ' + msg, 'error');
                    showToast(msg, 'error');
                } finally {
                    state.isBulkRunning = false;
                    state.bulkCancelRequested = false;
                    els.btnStartBulk.disabled = false;
                    els.bulkBatchSize.disabled = false;
                    els.spinnerBulk.classList.add('hidden');
                    els.iconBulkSend.classList.remove('hidden');
                    els.btnStartBulkLabel.textContent = 'Bulk Send Unsent Certificates';
                    els.btnStopBulk.classList.add('hidden');
                    await loadRoster();
                }
            });

            // Confirmation Modal Helpers
            function openConfirmModal({ title, description, confirmLabel, destructive, onConfirm }) {
                state.pendingModalAction = onConfirm;
                els.confirmModalTitle.textContent = title;
                els.confirmModalDesc.textContent = description;
                els.btnModalConfirm.textContent = confirmLabel;

                if (destructive) {
                    els.confirmModalIcon.className = 'flex items-center justify-center w-10 h-10 rounded-full bg-red-100 text-red-700 shrink-0';
                    els.btnModalConfirm.className = 'min-h-[44px] px-4 py-2 rounded-lg bg-red-700 hover:bg-red-800 text-white text-sm font-semibold transition-colors duration-150 cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-red-700';
                } else {
                    els.confirmModalIcon.className = 'flex items-center justify-center w-10 h-10 rounded-full bg-verified-soft text-verified shrink-0';
                    els.btnModalConfirm.className = 'min-h-[44px] px-4 py-2 rounded-lg bg-verified hover:bg-emerald-800 text-white text-sm font-semibold transition-colors duration-150 cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-verified';
                }

                els.confirmModal.classList.remove('hidden');
                els.btnModalConfirm.focus();
            }

            function closeConfirmModal() {
                state.pendingModalAction = null;
                els.confirmModal.classList.add('hidden');
            }

            els.btnModalCancel.addEventListener('click', closeConfirmModal);
            els.confirmModal.addEventListener('click', (e) => {
                if (e.target === els.confirmModal) closeConfirmModal();
            });
            document.addEventListener('keydown', (e) => {
                if (e.key === 'Escape' && !els.confirmModal.classList.contains('hidden')) {
                    closeConfirmModal();
                }
            });
            els.btnModalConfirm.addEventListener('click', async () => {
                const action = state.pendingModalAction;
                closeConfirmModal();
                if (typeof action === 'function') {
                    await action();
                }
            });

            // Delegated Table Row Actions (Resend & Toggle Revoke)
            els.rosterTbody.addEventListener('click', async (event) => {
                const button = event.target.closest('button[data-action]');
                if (!button || button.disabled) return;

                const action = button.dataset.action;
                const recipientId = parseInt(button.dataset.id || '0', 10);
                const recipientName = button.dataset.name || 'this recipient';
                const certCode = button.dataset.code || '';

                if (recipientId <= 0) return;

                if (action === 'resend') {
                    const originalHtml = button.innerHTML;
                    button.disabled = true;
                    button.innerHTML =
                        '<svg class="w-3.5 h-3.5 animate-spin" viewBox="0 0 24 24" fill="none" aria-hidden="true">' +
                            '<circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>' +
                            '<path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v4a4 4 0 00-4 4H4z"></path>' +
                        '</svg><span>Sending...</span>';

                    try {
                        const response = await fetch('../api/bulk-send.php', {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/json',
                                'X-CSRF-Token': CSRF_TOKEN,
                                'Accept': 'application/json'
                            },
                            body: JSON.stringify({ action: 'resend', recipient_id: recipientId }),
                            credentials: 'same-origin'
                        });

                        if (response.status === 401) {
                            window.location.href = 'login.php';
                            return;
                        }

                        const payload = await response.json();
                        if (!response.ok || !payload || !payload.success) {
                            showToast((payload && payload.message) ? payload.message : 'Unable to resend certificate.', 'error');
                            button.disabled = false;
                            button.innerHTML = originalHtml;
                            return;
                        }

                        showToast(payload.message || ('Certificate resent to ' + recipientName + '.'), 'success');
                        await loadRoster();
                    } catch (err) {
                        showToast(err instanceof Error ? err.message : 'Network error while resending certificate.', 'error');
                        button.disabled = false;
                        button.innerHTML = originalHtml;
                    }
                    return;
                }

                if (action === 'toggle_revoke') {
                    const isRevoked = button.dataset.revoked === '1';
                    openConfirmModal({
                        title: isRevoked ? 'Restore Revoked Certificate?' : 'Revoke Official Certificate?',
                        description: isRevoked
                            ? 'Restoring certificate ' + certCode + ' for ' + recipientName + ' will reinstate its VALID status on the public verification page.'
                            : 'Revoking certificate ' + certCode + ' for ' + recipientName + ' will immediately block OTP claims, PDF downloads, and display a REVOKED warning on public verification.',
                        confirmLabel: isRevoked ? 'Restore Certificate' : 'Revoke Certificate',
                        destructive: !isRevoked,
                        onConfirm: async () => {
                            try {
                                const response = await fetch('../api/bulk-send.php', {
                                    method: 'POST',
                                    headers: {
                                        'Content-Type': 'application/json',
                                        'X-CSRF-Token': CSRF_TOKEN,
                                        'Accept': 'application/json'
                                    },
                                    body: JSON.stringify({ action: 'toggle_revoke', recipient_id: recipientId }),
                                    credentials: 'same-origin'
                                });

                                if (response.status === 401) {
                                    window.location.href = 'login.php';
                                    return;
                                }

                                const payload = await response.json();
                                if (!response.ok || !payload || !payload.success) {
                                    showToast((payload && payload.message) ? payload.message : 'Failed to update revocation status.', 'error');
                                    return;
                                }

                                showToast(payload.message || 'Certificate status updated.', 'success');
                                await loadRoster();
                            } catch (err) {
                                showToast(err instanceof Error ? err.message : 'Network error updating status.', 'error');
                            }
                        }
                    });
                }
            });

            // Initial load
            loadRoster();
        })();
    </script>
</body>
</html>
