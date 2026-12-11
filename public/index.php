<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/vendor/autoload.php';

use App\Config;
use App\Validator;

header('X-Frame-Options: SAMEORIGIN');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: strict-origin-when-cross-origin');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

Validator::startSecureSession();

$config = Config::load(dirname(__DIR__));
$appName = $config->getString('APP_NAME', 'SAC Academic Certificate Portal');
$layout = $config->pdfLayout();
$defaultNameY = (float) ($layout['name_y'] ?? 90.0);
$defaultSmtpHost = $config->getString('SMTP_HOST', 'smtp.gmail.com');
$defaultSmtpPort = $config->getInt('SMTP_PORT', 587);
$defaultSmtpEncryption = strtolower($config->getString('SMTP_ENCRYPTION', 'tls'));
if (!in_array($defaultSmtpEncryption, ['tls', 'ssl', 'none'], true)) {
    $defaultSmtpEncryption = 'tls';
}
$defaultSenderEmail = $config->getString('SMTP_FROM_EMAIL', 'estrabojhon@sac.edu.ph');
if (in_array(strtolower($defaultSenderEmail), ['', 'certificates@sak.edu.ph', 'certificates@sac.edu.ph'], true)) {
    $defaultSenderEmail = 'estrabojhon@sac.edu.ph';
}

$serverSmtpConfigured = $config->getString('SMTP_HOST', '') !== ''
    && $config->getString('SMTP_USERNAME', '') !== ''
    && $config->getString('SMTP_PASSWORD', '') !== '';

$csrfToken = Validator::csrfToken();
$pageTitle = 'Career Ready Seminar — Certificate Sender | ' . $appName;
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
            --color-border: #CBD5E1;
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
        Skip to certificate sender
    </a>

    <!-- Institutional Top Accent Rule -->
    <div class="h-1 w-full bg-gradient-to-r from-[#1E3A5F] via-[#A16207] to-[#1E3A5F]" aria-hidden="true"></div>

    <!-- Focused Header -->
    <header class="bg-white border-b border-slate-200 sticky top-0 z-30">
        <div class="max-w-5xl mx-auto px-4 sm:px-6 lg:px-8 py-3.5 flex flex-wrap items-center justify-between gap-3">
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
                        Career Ready Seminar &mdash; Certificate Sender
                    </p>
                    <p class="text-xs font-medium text-slate-600 tracking-wide uppercase">
                        St. Anthony&rsquo;s College &middot; Bulk PDF &amp; Email Dispatcher
                    </p>
                </div>
            </a>

            <div class="flex items-center gap-2">
                <button
                    id="btn-header-preview"
                    type="button"
                    class="inline-flex items-center gap-2 min-h-[44px] px-3.5 py-2 rounded-lg text-sm font-semibold text-navy bg-navy-soft hover:bg-navy hover:text-white border border-navy/25 transition-colors duration-200 cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-navy focus-visible:ring-offset-2"
                >
                    <svg class="w-4 h-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z" />
                        <circle cx="12" cy="12" r="3" />
                    </svg>
                    <span>Preview PDF</span>
                </button>
            </div>
        </div>
    </header>

    <!-- Toast Notification Container -->
    <div id="toast-container" aria-live="polite" aria-atomic="true" class="fixed top-20 right-4 z-50 w-full max-w-sm space-y-2 pointer-events-none"></div>

    <!-- Main Single-Page Workflow -->
    <main id="main-content" class="flex-1 py-8 sm:py-10 px-4 sm:px-6 lg:px-8">
        <div class="max-w-5xl mx-auto space-y-8">
            <!-- Hero Intro -->
            <div class="border-b border-slate-200 pb-6">
                <div class="inline-flex items-center gap-2 px-3 py-1 rounded-full bg-verified-soft text-verified text-xs font-semibold tracking-wide uppercase mb-3 border border-emerald-200">
                    <svg class="w-3.5 h-3.5 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.25" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <polyline points="20 6 9 17 4 12" />
                    </svg>
                    <span>Ready to Send &middot; Powered by Composer, PHPMailer &amp; FPDI</span>
                </div>
                <h1 class="font-serif text-3xl sm:text-4xl font-bold text-slate-900 tracking-tight">
                    Send Career Ready Seminar Certificates to Your Classmates
                </h1>
                <p class="mt-2 text-base text-slate-600 max-w-3xl leading-relaxed">
                    Use the pre-loaded <strong class="font-semibold text-slate-900">St. Anthony&rsquo;s College Career Ready Certificate</strong> or upload your own PDF, paste or import <strong class="font-semibold text-slate-900">up to 100 recipients per send</strong> (Gmail or <span class="font-mono text-sm text-navy">@sac.edu.ph</span>), preview the output, and send everyone&rsquo;s certificate attachment in one click.
                </p>
            </div>

            <!-- STEP 1: Certificate PDF & Mode -->
            <section aria-labelledby="heading-step-1" class="bg-white border border-slate-200 rounded-xl shadow-sm overflow-hidden">
                <div class="px-6 py-4 bg-slate-50/80 border-b border-slate-200 flex flex-wrap items-center justify-between gap-3">
                    <div class="flex items-center gap-3">
                        <span class="flex items-center justify-center w-8 h-8 rounded-lg bg-navy text-white font-mono text-xs font-bold shrink-0">01</span>
                        <div>
                            <h2 id="heading-step-1" class="font-serif text-xl sm:text-2xl font-bold text-slate-900 leading-tight">
                                Certificate PDF &amp; Mode
                            </h2>
                            <p class="text-xs text-slate-600">Choose whether to personalize each classmate&rsquo;s name or attach a finished PDF as-is.</p>
                        </div>
                    </div>
                    <span id="pdf-status-pill" class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-semibold bg-verified-soft text-emerald-900 border border-emerald-200">
                        <svg class="w-3.5 h-3.5 text-verified shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.25" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <polyline points="20 6 9 17 4 12" />
                        </svg>
                        <span>Pre-loaded SAC Certificate Ready</span>
                    </span>
                </div>

                <div class="p-6 space-y-6">
                    <!-- Mode Selection Cards -->
                    <fieldset>
                        <legend class="block text-sm font-semibold text-slate-800 mb-3">
                            Certificate Delivery Mode
                        </legend>
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                            <label id="mode-card-stamp" for="mode-stamp" class="relative flex items-start gap-3.5 p-4 rounded-xl border-2 border-navy bg-navy-soft/40 cursor-pointer transition-colors duration-200">
                                <input
                                    id="mode-stamp"
                                    name="send_mode"
                                    type="radio"
                                    value="stamp"
                                    checked
                                    class="mt-1 h-4 w-4 text-navy border-slate-300 cursor-pointer focus:ring-2 focus:ring-navy"
                                >
                                <div class="min-w-0">
                                    <div class="flex flex-wrap items-center gap-2">
                                        <span class="text-sm font-bold text-slate-900">Stamp Each Classmate&rsquo;s Name onto Blank Certificate</span>
                                        <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-semibold bg-gold-soft text-gold border border-amber-200">Recommended for up to 100 Recipients</span>
                                    </div>
                                    <p class="mt-1 text-xs text-slate-600 leading-relaxed">
                                        Pre-loaded with your <strong class="text-slate-800">St. Anthony&rsquo;s College Career Ready Certificate</strong> (or upload a custom blank PDF). Each classmate receives a PDF personalized with their full name.
                                    </p>
                                </div>
                            </label>

                            <label id="mode-card-direct" for="mode-direct" class="relative flex items-start gap-3.5 p-4 rounded-xl border-2 border-slate-200 bg-white hover:border-slate-300 cursor-pointer transition-colors duration-200">
                                <input
                                    id="mode-direct"
                                    name="send_mode"
                                    type="radio"
                                    value="direct"
                                    class="mt-1 h-4 w-4 text-navy border-slate-300 cursor-pointer focus:ring-2 focus:ring-navy"
                                >
                                <div class="min-w-0">
                                    <span class="text-sm font-bold text-slate-900 block">Attach Uploaded PDF Directly (As-Is, Zero Parser Errors)</span>
                                    <p class="mt-1 text-xs text-slate-600 leading-relaxed">
                                        Upload any finished PDF (including any Canva/Illustrator version) and attach it untouched to every classmate&rsquo;s email.
                                    </p>
                                </div>
                            </label>
                        </div>
                    </fieldset>

                    <!-- PDF Uploader + Status -->
                    <div class="grid grid-cols-1 lg:grid-cols-12 gap-5 items-start">
                        <div class="lg:col-span-7 space-y-3">
                            <div class="flex items-center justify-between gap-2">
                                <label for="pdf-file-input" class="block text-sm font-semibold text-slate-800">
                                    Upload Custom Certificate (PDF, JPG, or PNG) <span id="pdf-optional-tag" class="font-normal text-slate-500">(Optional &mdash; SAC template already loaded)</span>
                                </label>
                                <button
                                    id="btn-reset-default-pdf"
                                    type="button"
                                    class="hidden text-xs font-semibold text-navy hover:underline cursor-pointer min-h-[32px] px-1 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-navy rounded"
                                >
                                    Revert to Pre-loaded SAC PDF
                                </button>
                            </div>

                            <div
                                id="pdf-dropzone"
                                tabindex="0"
                                role="button"
                                aria-label="Upload a certificate PDF file"
                                class="rounded-xl border-2 border-dashed border-slate-300 hover:border-navy bg-slate-50/70 hover:bg-navy-soft/30 p-5 text-center transition-colors duration-200 cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-navy focus-visible:ring-offset-2"
                            >
                                <input
                                    id="pdf-file-input"
                                    name="pdf_file"
                                    type="file"
                                    accept=".pdf,.jpg,.jpeg,.png,application/pdf,image/jpeg,image/png"
                                    class="sr-only"
                                >
                                <div class="flex flex-col items-center">
                                    <span class="flex items-center justify-center w-10 h-10 rounded-full bg-navy-soft text-navy mb-2">
                                        <svg id="pdf-upload-icon" class="w-5 h-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                            <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4" />
                                            <polyline points="17 8 12 3 7 8" />
                                            <line x1="12" y1="3" x2="12" y2="15" />
                                        </svg>
                                        <svg id="pdf-upload-spinner" class="hidden w-5 h-5 animate-spin" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                                            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v4a4 4 0 00-4 4H4z"></path>
                                        </svg>
                                    </span>
                                    <p id="pdf-dropzone-title" class="text-sm font-semibold text-slate-800">
                                        Drop your <span class="font-mono">.pdf</span>, <span class="font-mono">.jpg</span>, or <span class="font-mono">.png</span> here or <span class="text-navy underline underline-offset-2">browse files</span>
                                    </p>
                                    <p id="pdf-dropzone-meta" class="mt-1 text-xs text-slate-600">
                                        Supports PDF, JPG, JPEG, and PNG up to 15 MB &middot; Pictures auto-convert to crisp PDF for stamping or direct sending
                                    </p>
                                </div>
                            </div>

                            <!-- Inline PDF Upload Feedback / Warning -->
                            <div id="pdf-upload-feedback" role="status" aria-live="polite" class="hidden rounded-lg border px-4 py-3 text-sm"></div>
                        </div>

                        <!-- Right Sub-panel: Stamp Positioning & Preview Action -->
                        <div class="lg:col-span-5 rounded-xl border border-slate-200 bg-slate-50/80 p-4 space-y-4">
                            <div id="stamp-options-group" class="space-y-3.5">
                                <div>
                                    <label for="sample-name" class="block text-xs font-semibold uppercase tracking-wider text-slate-700 mb-1">
                                        Sample Name <span class="font-normal normal-case text-slate-500">(Preview Only &mdash; real names come from Step 2)</span>
                                    </label>
                                    <input
                                        id="sample-name"
                                        type="text"
                                        value="Jhon Estrabo"
                                        placeholder="Jhon Estrabo"
                                        class="w-full min-h-[42px] px-3 py-2 rounded-lg border border-slate-300 bg-white text-sm text-slate-900 focus:outline-none focus:border-navy focus:ring-2 focus:ring-navy/25"
                                    >
                                </div>

                                <div>
                                    <label for="name-y" class="block text-xs font-semibold uppercase tracking-wider text-slate-700 mb-1">
                                        Name Vertical Position (mm)
                                    </label>
                                    <div class="flex items-center gap-2">
                                        <input
                                            id="name-y"
                                            type="number"
                                            step="0.5"
                                            min="0"
                                            max="300"
                                            value="<?= Validator::escape((string) $defaultNameY) ?>"
                                            class="w-28 min-h-[42px] px-3 py-2 rounded-lg border border-slate-300 bg-white font-mono text-sm text-slate-900 focus:outline-none focus:border-navy focus:ring-2 focus:ring-navy/25"
                                        >
                                        <span class="text-xs text-slate-600">Default <span class="font-mono font-semibold"><?= Validator::escape((string) $defaultNameY) ?> mm</span> sits cleanly above the SAC name line.</span>
                                    </div>
                                </div>

                                <label for="include-qr" class="flex items-start gap-2.5 pt-1 cursor-pointer select-none">
                                    <input
                                        id="include-qr"
                                        type="checkbox"
                                        class="mt-0.5 h-4 w-4 rounded border-slate-300 text-navy cursor-pointer focus:ring-2 focus:ring-navy"
                                    >
                                    <span class="text-xs text-slate-700 leading-snug">
                                        <strong class="font-semibold text-slate-900 block">Include QR &amp; Certificate ID footer</strong>
                                        Leave unchecked to keep your pre-printed certificate clean.
                                    </span>
                                </label>
                            </div>

                            <div class="pt-1 flex flex-col gap-2">
                                <button
                                    id="btn-preview-pdf"
                                    type="button"
                                    class="w-full inline-flex items-center justify-center gap-2 min-h-[46px] px-4 py-2.5 rounded-lg bg-navy hover:bg-navy-dark text-white font-semibold text-sm shadow-sm transition-colors duration-200 cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-navy focus-visible:ring-offset-2"
                                >
                                    <svg class="w-4 h-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                        <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z" />
                                        <circle cx="12" cy="12" r="3" />
                                    </svg>
                                    <span>Preview Certificate PDF</span>
                                </button>
                                <p class="text-[11px] text-slate-600 text-center">
                                    Verify alignment &amp; verify zero PDF errors before sending to classmates.
                                </p>
                            </div>
                        </div>
                    </div>
                </div>
            </section>

            <!-- STEP 2: Classmate Recipients (Up to 100 Recipients per Send) -->
            <section aria-labelledby="heading-step-2" class="bg-white border border-slate-200 rounded-xl shadow-sm overflow-hidden">
                <div class="px-6 py-4 bg-slate-50/80 border-b border-slate-200 flex flex-wrap items-center justify-between gap-3">
                    <div class="flex items-center gap-3">
                        <span class="flex items-center justify-center w-8 h-8 rounded-lg bg-navy text-white font-mono text-xs font-bold shrink-0">02</span>
                        <div>
                            <h2 id="heading-step-2" class="font-serif text-xl sm:text-2xl font-bold text-slate-900 leading-tight">
                                Classmate Recipients
                            </h2>
                            <p class="text-xs text-slate-600">Paste or import up to 100 Gmail or <span class="font-mono">@sac.edu.ph</span> emails &mdash; one click sends everyone&rsquo;s certificate attachment cleanly (up to 100 recipients per send).</p>
                        </div>
                    </div>

                    <div class="flex flex-wrap items-center gap-2">
                        <input id="csv-file-input" type="file" accept=".csv,text/csv" class="sr-only">
                        <button
                            id="btn-load-csv"
                            type="button"
                            class="inline-flex items-center gap-1.5 min-h-[42px] px-3.5 py-2 rounded-lg border border-navy/30 bg-navy-soft/70 hover:bg-navy hover:text-white text-navy text-xs font-semibold transition-colors duration-200 cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-navy"
                        >
                            <svg class="w-4 h-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z" />
                                <polyline points="14 2 14 8 20 8" />
                                <line x1="12" y1="18" x2="12" y2="12" />
                                <polyline points="9 15 12 12 15 15" />
                            </svg>
                            <span>Load from CSV File</span>
                        </button>
                        <button
                            id="btn-download-sample-csv"
                            type="button"
                            class="inline-flex items-center gap-1.5 min-h-[42px] px-3 py-2 rounded-lg border border-slate-300 bg-white hover:bg-slate-50 text-slate-700 text-xs font-semibold transition-colors duration-200 cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-navy"
                        >
                            <svg class="w-3.5 h-3.5 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4" />
                                <polyline points="7 10 12 15 17 10" />
                                <line x1="12" y1="15" x2="12" y2="3" />
                            </svg>
                            <span>Download Sample CSV</span>
                        </button>
                        <button
                            id="btn-clear-recipients"
                            type="button"
                            class="inline-flex items-center gap-1 min-h-[42px] px-3 py-2 rounded-lg border border-slate-200 bg-white hover:bg-red-50 hover:text-red-800 hover:border-red-200 text-slate-600 text-xs font-medium transition-colors duration-200 cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-navy"
                        >
                            <span>Clear</span>
                        </button>
                    </div>
                </div>

                <div class="p-6 space-y-4">
                    <div>
                        <label for="recipients-input" class="block text-sm font-semibold text-slate-800 mb-1.5">
                            Paste Classmates (one per line: <span class="font-mono font-normal text-navy">Full Name, classmate@gmail.com</span> or <span class="font-mono font-normal text-navy">Full Name classmate@gmail.com</span>)
                        </label>
                        <textarea
                            id="recipients-input"
                            rows="8"
                            spellcheck="false"
                            placeholder="Jhon Estrabo, jhon.estrabo@gmail.com&#10;Maria Peñalosa Niño, maria.penalosa@gmail.com&#10;Juan Dela Cruz, juan.delacruz@sac.edu.ph"
                            aria-describedby="recipients-help"
                            class="w-full px-3.5 py-3 rounded-lg border border-slate-300 bg-white font-mono text-sm text-slate-900 placeholder:text-slate-400 leading-relaxed focus:outline-none focus:border-navy focus:ring-2 focus:ring-navy/25"
                        ></textarea>
                        <p id="recipients-help" class="mt-1.5 text-xs text-slate-600">
                            Tip: You can copy two columns (<span class="font-mono">Name</span> and <span class="font-mono">Email</span>) straight from Excel / Google Sheets and paste here, or import a <span class="font-mono">.csv</span> file.
                        </p>
                    </div>

                    <!-- Live Parsed Summary Bar -->
                    <div class="rounded-lg border border-slate-200 bg-slate-50 px-4 py-3 flex flex-wrap items-center justify-between gap-3">
                        <div class="flex flex-wrap items-center gap-2.5">
                            <span id="recipients-valid-badge" class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-bold bg-slate-200 text-slate-800 tabular-nums">
                                0 valid recipients ready
                            </span>
                            <span id="recipients-capacity-badge" class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-mono font-semibold bg-white text-slate-700 border border-slate-300 tabular-nums">
                                0 / 100 recipients
                            </span>
                            <span id="recipients-invalid-badge" class="hidden inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-semibold bg-amber-100 text-amber-900 border border-amber-300 tabular-nums">
                                0 issues
                            </span>
                        </div>
                        <button
                            id="btn-remove-invalid"
                            type="button"
                            class="hidden inline-flex items-center gap-1.5 min-h-[36px] px-3 py-1.5 rounded-lg border border-amber-300 bg-white hover:bg-amber-50 text-amber-900 text-xs font-semibold transition-colors duration-150 cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-gold"
                        >
                            <span>Remove Invalid Lines</span>
                        </button>
                    </div>

                    <!-- Live Name Stamp Preview / Missing-Name Warning -->
                    <div id="recipients-names-preview" aria-live="polite" class="hidden rounded-lg border px-4 py-3 text-xs space-y-1.5"></div>

                    <!-- Over-100 Limit Warning Banner -->
                    <div id="recipients-limit-box" role="alert" aria-live="polite" class="hidden rounded-lg border border-red-300 bg-red-50 px-4 py-3.5 flex flex-wrap items-center justify-between gap-3 text-sm text-red-950">
                        <div class="flex items-start gap-2.5 min-w-0">
                            <svg class="w-5 h-5 text-red-700 shrink-0 mt-0.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <circle cx="12" cy="12" r="10" />
                                <line x1="12" y1="8" x2="12" y2="12" />
                                <line x1="12" y1="16" x2="12.01" y2="16" />
                            </svg>
                            <p id="recipients-limit-text" class="font-medium leading-snug"></p>
                        </div>
                        <button
                            id="btn-keep-first-100"
                            type="button"
                            class="inline-flex items-center justify-center gap-1.5 min-h-[40px] px-3.5 py-2 rounded-lg bg-red-700 hover:bg-red-800 text-white text-xs font-semibold shadow-sm transition-colors duration-150 cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-red-700 focus-visible:ring-offset-2 shrink-0"
                        >
                            <span>Keep First 100 Only</span>
                        </button>
                    </div>

                    <!-- Inline Warning List for Invalid/Duplicate Lines -->
                    <div id="recipients-issues-box" class="hidden rounded-lg border border-amber-300 bg-amber-50 p-4 space-y-2 text-xs text-amber-950">
                        <p class="font-semibold flex items-center gap-1.5">
                            <svg class="w-4 h-4 text-gold shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z" />
                                <line x1="12" y1="9" x2="12" y2="13" />
                                <line x1="12" y1="17" x2="12.01" y2="17" />
                            </svg>
                            <span>Lines skipped from sending (invalid email or duplicate):</span>
                        </p>
                        <ul id="recipients-issues-list" class="max-h-36 overflow-y-auto space-y-1 font-mono pl-5 list-disc"></ul>
                    </div>
                </div>
            </section>

            <!-- STEP 3: Thank-You Email Message -->
            <section aria-labelledby="heading-step-3" class="bg-white border border-slate-200 rounded-xl shadow-sm overflow-hidden">
                <div class="px-6 py-4 bg-slate-50/80 border-b border-slate-200 flex items-center gap-3">
                    <span class="flex items-center justify-center w-8 h-8 rounded-lg bg-navy text-white font-mono text-xs font-bold shrink-0">03</span>
                    <div>
                        <h2 id="heading-step-3" class="font-serif text-xl sm:text-2xl font-bold text-slate-900 leading-tight">
                            Thank-You Email Message
                        </h2>
                        <p class="text-xs text-slate-600">Customize the subject and note sent alongside each classmate&rsquo;s attached PDF certificate.</p>
                    </div>
                </div>

                <div class="p-6 space-y-5">
                    <div>
                        <label for="email-subject" class="block text-sm font-semibold text-slate-800 mb-1.5">
                            Email Subject
                        </label>
                        <input
                            id="email-subject"
                            type="text"
                            maxlength="200"
                            value="Certificate of Participation — Career Ready Seminar"
                            class="w-full min-h-[46px] px-3.5 py-2.5 rounded-lg border border-slate-300 bg-white text-sm text-slate-900 focus:outline-none focus:border-navy focus:ring-2 focus:ring-navy/25"
                        >
                    </div>

                    <div>
                        <div class="flex items-center justify-between gap-2 mb-1.5">
                            <label for="email-message" class="block text-sm font-semibold text-slate-800">
                                Thank-You Message Body
                            </label>
                            <span id="message-char-count" class="text-xs font-mono text-slate-500 tabular-nums">0 / 4000</span>
                        </div>
                        <textarea
                            id="email-message"
                            rows="5"
                            maxlength="4000"
                            class="w-full px-3.5 py-3 rounded-lg border border-slate-300 bg-white text-sm text-slate-900 leading-relaxed focus:outline-none focus:border-navy focus:ring-2 focus:ring-navy/25"
                        >Thank you for attending our seminar on "Career Ready: Creating Resumes and Application Letters."

Here is your official Certificate of Participation. Thank you for being part of the seminar, and we wish you every success ahead!</textarea>
                        <p class="mt-1.5 text-xs text-slate-600">
                            Each email automatically addresses the recipient by name (when provided) and attaches their PDF certificate.
                        </p>
                    </div>
                </div>
            </section>

            <!-- STEP 4: Gmail / PHPMailer SMTP & Bulk Dispatch -->
            <section aria-labelledby="heading-step-4" class="bg-white border border-slate-200 rounded-xl shadow-sm overflow-hidden">
                <div class="px-6 py-4 bg-slate-50/80 border-b border-slate-200 flex flex-wrap items-center justify-between gap-3">
                    <div class="flex items-center gap-3">
                        <span class="flex items-center justify-center w-8 h-8 rounded-lg bg-navy text-white font-mono text-xs font-bold shrink-0">04</span>
                        <div>
                            <h2 id="heading-step-4" class="font-serif text-xl sm:text-2xl font-bold text-slate-900 leading-tight">
                                Gmail / PHPMailer SMTP &amp; Bulk Dispatch
                            </h2>
                            <p class="text-xs text-slate-600">Connect Gmail with a Google App Password (or use server `.env` SMTP) and send in batches of 5.</p>
                        </div>
                    </div>
                    <?php if ($serverSmtpConfigured): ?>
                        <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-semibold bg-verified-soft text-emerald-900 border border-emerald-200">
                            <span class="w-2 h-2 rounded-full bg-verified" aria-hidden="true"></span>
                            <span>Server .env SMTP Configured</span>
                        </span>
                    <?php else: ?>
                        <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-semibold bg-navy-soft text-navy border border-navy/20">
                            <span>Enter Gmail + App Password Below</span>
                        </span>
                    <?php endif; ?>
                </div>

                <div class="p-6 space-y-6">
                    <!-- PHPMailer SMTP Settings -->
                    <div class="rounded-xl border border-slate-200 bg-slate-50/70 p-5 space-y-4">
                        <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                            <div>
                                <label for="smtp-username" class="block text-sm font-semibold text-slate-800 mb-1.5">
                                    Sender Gmail / Email
                                </label>
                                <input
                                    id="smtp-username"
                                    type="email"
                                    autocomplete="username"
                                    value="<?= Validator::escape($defaultSenderEmail) ?>"
                                    placeholder="estrabojhon@sac.edu.ph"
                                    class="w-full min-h-[44px] px-3.5 py-2 rounded-lg border border-slate-300 bg-white text-sm text-slate-900 placeholder:text-slate-400 focus:outline-none focus:border-navy focus:ring-2 focus:ring-navy/25"
                                >
                            </div>

                            <div>
                                <label for="smtp-password" class="block text-sm font-semibold text-slate-800 mb-1.5">
                                    Google App Password (16 chars)
                                </label>
                                <div class="relative">
                                    <input
                                        id="smtp-password"
                                        type="password"
                                        autocomplete="current-password"
                                        placeholder="xxxx xxxx xxxx xxxx"
                                        class="w-full min-h-[44px] pl-3.5 pr-11 py-2 rounded-lg border border-slate-300 bg-white font-mono text-sm text-slate-900 placeholder:text-slate-400 focus:outline-none focus:border-navy focus:ring-2 focus:ring-navy/25"
                                    >
                                    <button
                                        id="btn-toggle-smtp-pass"
                                        type="button"
                                        aria-label="Show password"
                                        aria-pressed="false"
                                        class="absolute inset-y-0 right-0 flex items-center justify-center w-11 text-slate-500 hover:text-navy transition-colors duration-150 cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-navy rounded-r-lg"
                                    >
                                        <svg id="icon-pass-show" class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                            <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z" />
                                            <circle cx="12" cy="12" r="3" />
                                        </svg>
                                        <svg id="icon-pass-hide" class="hidden w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                            <path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94" />
                                            <path d="M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19" />
                                            <line x1="1" y1="1" x2="23" y2="23" />
                                        </svg>
                                    </button>
                                </div>
                            </div>

                            <div>
                                <label for="smtp-from-name" class="block text-sm font-semibold text-slate-800 mb-1.5">
                                    Sender Display Name
                                </label>
                                <input
                                    id="smtp-from-name"
                                    type="text"
                                    value="SAC ITE Seminar Committee"
                                    placeholder="SAC ITE Seminar Committee"
                                    class="w-full min-h-[44px] px-3.5 py-2 rounded-lg border border-slate-300 bg-white text-sm text-slate-900 placeholder:text-slate-400 focus:outline-none focus:border-navy focus:ring-2 focus:ring-navy/25"
                                >
                            </div>
                        </div>

                        <!-- Collapsible Advanced SMTP Server Settings -->
                        <details class="group">
                            <summary class="cursor-pointer text-xs font-semibold text-navy hover:underline select-none inline-flex items-center gap-1.5 py-1">
                                <svg class="w-3.5 h-3.5 transition-transform duration-150 group-open:rotate-90" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.25" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                    <polyline points="9 18 15 12 9 6" />
                                </svg>
                                <span>SMTP Server Settings (Default: <?= Validator::escape($defaultSmtpHost) ?>:<?= (int) $defaultSmtpPort ?> / <?= Validator::escape(strtoupper($defaultSmtpEncryption)) ?>)</span>
                            </summary>
                            <div class="mt-3 grid grid-cols-1 sm:grid-cols-3 gap-4 pt-3 border-t border-slate-200">
                                <div>
                                    <label for="smtp-host" class="block text-xs font-semibold uppercase tracking-wider text-slate-700 mb-1">
                                        SMTP Host
                                    </label>
                                    <input
                                        id="smtp-host"
                                        type="text"
                                        value="<?= Validator::escape($defaultSmtpHost) ?>"
                                        class="w-full min-h-[42px] px-3 py-2 rounded-lg border border-slate-300 bg-white font-mono text-xs text-slate-900 focus:outline-none focus:border-navy focus:ring-2 focus:ring-navy/25"
                                    >
                                </div>
                                <div>
                                    <label for="smtp-port" class="block text-xs font-semibold uppercase tracking-wider text-slate-700 mb-1">
                                        SMTP Port
                                    </label>
                                    <input
                                        id="smtp-port"
                                        type="number"
                                        min="1"
                                        max="65535"
                                        value="<?= (int) $defaultSmtpPort ?>"
                                        class="w-full min-h-[42px] px-3 py-2 rounded-lg border border-slate-300 bg-white font-mono text-xs text-slate-900 focus:outline-none focus:border-navy focus:ring-2 focus:ring-navy/25"
                                    >
                                </div>
                                <div>
                                    <label for="smtp-encryption" class="block text-xs font-semibold uppercase tracking-wider text-slate-700 mb-1">
                                        Encryption
                                    </label>
                                    <select
                                        id="smtp-encryption"
                                        class="w-full min-h-[42px] px-3 py-2 rounded-lg border border-slate-300 bg-white text-xs text-slate-900 cursor-pointer focus:outline-none focus:border-navy focus:ring-2 focus:ring-navy/25"
                                    >
                                        <option value="tls" <?= $defaultSmtpEncryption === 'tls' ? 'selected' : '' ?>>STARTTLS (Port 587 &mdash; Gmail Default)</option>
                                        <option value="ssl" <?= $defaultSmtpEncryption === 'ssl' ? 'selected' : '' ?>>SSL / SMTPS (Port 465)</option>
                                        <option value="none" <?= $defaultSmtpEncryption === 'none' ? 'selected' : '' ?>>None (Local Mailpit / Testing)</option>
                                    </select>
                                </div>
                            </div>
                        </details>

                        <p class="text-xs text-slate-600 leading-relaxed">
                            Leave email &amp; password blank to use the server&rsquo;s configured <span class="font-mono">.env</span> SMTP, or enter your Gmail + Google App Password here (sent over HTTPS only, never saved).
                        </p>

                        <!-- Test SMTP Row -->
                        <div class="flex flex-wrap items-center gap-3 pt-1">
                            <button
                                id="btn-test-smtp"
                                type="button"
                                class="inline-flex items-center justify-center gap-2 min-h-[44px] px-4 py-2 rounded-lg border border-slate-300 bg-white hover:bg-slate-100 text-slate-800 font-semibold text-sm transition-colors duration-200 cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-navy disabled:opacity-60 disabled:cursor-not-allowed"
                            >
                                <svg id="spinner-test-smtp" class="hidden w-4 h-4 animate-spin text-navy" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                                    <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                    <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v4a4 4 0 00-4 4H4z"></path>
                                </svg>
                                <svg id="icon-test-smtp" class="w-4 h-4 text-navy shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                    <path d="M22 11.08V12a10 10 0 1 1-5.93-9.14" />
                                    <polyline points="22 4 12 14.01 9 11.01" />
                                </svg>
                                <span id="btn-test-smtp-label">Test SMTP Connection</span>
                            </button>

                            <div id="smtp-test-result" role="status" aria-live="polite" class="hidden text-xs font-semibold px-3 py-2 rounded-lg border"></div>
                        </div>
                    </div>

                    <!-- Primary Dispatch Controls -->
                    <div class="flex flex-wrap items-center gap-3">
                        <button
                            id="btn-send-all"
                            type="button"
                            disabled
                            class="inline-flex items-center justify-center gap-2 min-h-[50px] px-6 py-3 rounded-lg bg-gold hover:bg-gold-dark text-white font-bold text-sm shadow-sm transition-colors duration-200 cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-gold focus-visible:ring-offset-2 disabled:opacity-50 disabled:cursor-not-allowed"
                        >
                            <svg id="spinner-send-all" class="hidden w-4 h-4 animate-spin" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v4a4 4 0 00-4 4H4z"></path>
                            </svg>
                            <svg id="icon-send-all" class="w-4 h-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <line x1="22" y1="2" x2="11" y2="13" />
                                <polygon points="22 2 15 22 11 13 2 9 22 2" />
                            </svg>
                            <span id="btn-send-all-label">Send Certificates to All Recipients</span>
                        </button>

                        <button
                            id="btn-stop-send"
                            type="button"
                            class="hidden inline-flex items-center justify-center gap-2 min-h-[50px] px-4 py-3 rounded-lg border border-red-300 bg-red-50 hover:bg-red-100 text-red-800 font-semibold text-sm transition-colors duration-200 cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-red-700"
                        >
                            <svg class="w-4 h-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <rect x="6" y="6" width="12" height="12" rx="1" />
                            </svg>
                            <span>Stop Sending</span>
                        </button>

                        <button
                            id="btn-retry-failed"
                            type="button"
                            class="hidden inline-flex items-center justify-center gap-2 min-h-[50px] px-4 py-3 rounded-lg border border-amber-300 bg-amber-50 hover:bg-amber-100 text-amber-950 font-semibold text-sm transition-colors duration-200 cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-gold"
                        >
                            <svg class="w-4 h-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <polyline points="23 4 23 10 17 10" />
                                <path d="M20.49 15a9 9 0 1 1-2.12-9.36L23 10" />
                            </svg>
                            <span id="btn-retry-failed-label">Retry Failed Only</span>
                        </button>
                    </div>

                    <!-- Live Progress Bar & Counters -->
                    <div id="dispatch-progress-panel" class="hidden rounded-xl border border-slate-200 bg-slate-50 p-5 space-y-4">
                        <div class="flex flex-wrap items-center justify-between gap-2 text-xs font-semibold">
                            <span id="dispatch-status-text" class="text-slate-800">Preparing batch dispatch...</span>
                            <span id="dispatch-counter-text" class="font-mono text-navy tabular-nums">Sent 0 / 0 (0%)</span>
                        </div>

                        <div
                            id="dispatch-progress-track"
                            role="progressbar"
                            aria-label="Certificate sending progress"
                            aria-valuemin="0"
                            aria-valuemax="100"
                            aria-valuenow="0"
                            class="w-full h-3 rounded-full bg-slate-200 overflow-hidden"
                        >
                            <div id="dispatch-progress-bar" class="h-full bg-verified rounded-full transition-all duration-300" style="width: 0%;"></div>
                        </div>

                        <div class="grid grid-cols-3 gap-3 text-center">
                            <div class="rounded-lg bg-white border border-slate-200 py-2.5 px-2">
                                <p class="text-[11px] font-semibold uppercase tracking-wider text-emerald-800">Sent</p>
                                <p id="count-succeeded" class="font-mono text-xl font-bold text-verified tabular-nums">0</p>
                            </div>
                            <div class="rounded-lg bg-white border border-slate-200 py-2.5 px-2">
                                <p class="text-[11px] font-semibold uppercase tracking-wider text-red-800">Failed</p>
                                <p id="count-failed" class="font-mono text-xl font-bold text-red-700 tabular-nums">0</p>
                            </div>
                            <div class="rounded-lg bg-white border border-slate-200 py-2.5 px-2">
                                <p class="text-[11px] font-semibold uppercase tracking-wider text-slate-600">Remaining</p>
                                <p id="count-remaining" class="font-mono text-xl font-bold text-slate-900 tabular-nums">0</p>
                            </div>
                        </div>

                        <!-- Live Per-Recipient Delivery Results Table -->
                        <div class="rounded-lg border border-slate-200 bg-white overflow-hidden">
                            <div class="max-h-80 overflow-y-auto overflow-x-auto">
                                <table class="min-w-full divide-y divide-slate-200 text-xs">
                                    <thead class="bg-slate-100 text-slate-700 uppercase tracking-wider sticky top-0">
                                        <tr>
                                            <th scope="col" class="px-3 py-2.5 text-left font-semibold">#</th>
                                            <th scope="col" class="px-3 py-2.5 text-left font-semibold">Classmate Name</th>
                                            <th scope="col" class="px-3 py-2.5 text-left font-semibold">Email</th>
                                            <th scope="col" class="px-3 py-2.5 text-left font-semibold">Status</th>
                                            <th scope="col" class="px-3 py-2.5 text-left font-semibold">Details</th>
                                        </tr>
                                    </thead>
                                    <tbody id="delivery-results-tbody" class="divide-y divide-slate-100 bg-white"></tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>
            </section>
        </div>
    </main>

    <!-- Accessible Live PDF Preview Modal -->
    <div id="preview-modal" role="dialog" aria-modal="true" aria-labelledby="preview-modal-title" class="hidden fixed inset-0 z-50 flex items-center justify-center p-3 sm:p-6 bg-slate-900/60 backdrop-blur-sm">
        <div class="bg-white border border-slate-200 rounded-xl w-full max-w-5xl max-h-[92vh] flex flex-col shadow-2xl overflow-hidden">
            <div class="px-5 py-3.5 border-b border-slate-200 bg-slate-50 flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h2 id="preview-modal-title" class="font-serif text-xl font-bold text-slate-900 leading-tight">
                        Live Certificate PDF Preview
                    </h2>
                    <p id="preview-modal-subtitle" class="text-xs text-slate-600 mt-0.5">
                        Inspect exact typography and alignment before dispatching.
                    </p>
                </div>
                <div class="flex items-center gap-2">
                    <a
                        id="btn-modal-open-tab"
                        href="#"
                        target="_blank"
                        rel="noopener noreferrer"
                        class="inline-flex items-center gap-1.5 min-h-[40px] px-3 py-1.5 rounded-lg border border-slate-300 bg-white hover:bg-slate-100 text-slate-800 text-xs font-semibold transition-colors duration-150 cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-navy"
                    >
                        <svg class="w-3.5 h-3.5 text-navy shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6" />
                            <polyline points="15 3 21 3 21 9" />
                            <line x1="10" y1="14" x2="21" y2="3" />
                        </svg>
                        <span>Open in New Tab</span>
                    </a>
                    <button
                        id="btn-close-preview-modal"
                        type="button"
                        aria-label="Close PDF preview"
                        class="inline-flex items-center justify-center w-10 h-10 rounded-lg border border-slate-300 bg-white hover:bg-slate-100 text-slate-700 transition-colors duration-150 cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-navy"
                    >
                        <svg class="w-5 h-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <line x1="18" y1="6" x2="6" y2="18" />
                            <line x1="6" y1="6" x2="18" y2="18" />
                        </svg>
                    </button>
                </div>
            </div>
            <div class="flex-1 bg-slate-200/70 min-h-[460px]">
                <iframe
                    id="preview-pdf-iframe"
                    title="Certificate PDF Preview"
                    src="about:blank"
                    class="w-full h-[72vh] min-h-[460px] border-0 bg-slate-100"
                ></iframe>
            </div>
        </div>
    </div>

    <!-- Subtle Footer with Secondary Links -->
    <footer class="bg-white border-t border-slate-200 mt-auto">
        <div class="max-w-5xl mx-auto px-4 sm:px-6 lg:px-8 py-5 flex flex-col sm:flex-row items-center justify-between gap-3 text-xs text-slate-600">
            <p>&copy; <?= date('Y') ?> <?= Validator::escape($appName) ?> &middot; St. Anthony&rsquo;s College ITE Seminar</p>
            <div class="flex items-center gap-4">
                <a href="verify.php" class="hover:text-navy underline-offset-4 hover:underline cursor-pointer">Verify Certificate</a>
                <span aria-hidden="true" class="text-slate-300">|</span>
                <a href="admin/login.php" class="hover:text-navy underline-offset-4 hover:underline cursor-pointer">Registrar Admin</a>
            </div>
        </div>
    </footer>

    <script>
        (() => {
            const CSRF_TOKEN = <?= json_encode($csrfToken, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) ?>;
            const DEFAULT_NAME_Y = <?= json_encode($defaultNameY) ?>;
            const MAX_RECIPIENTS_PER_SEND = 100;
            const BATCH_SIZE = 5;
            const EMAIL_REGEX = /^[^\s@<>",;]+@[^\s@<>",;]+\.[^\s@<>",;]{2,}$/;

            const state = {
                mode: 'stamp',
                uploadId: 'default',
                uploadedFilename: '',
                uploadedSizeBytes: 0,
                fpdiCompatible: true,
                validRecipients: [],
                invalidLines: [],
                isSending: false,
                stopRequested: false,
                failedRecipients: [],
                deliveryLog: []
            };

            const els = {
                toastContainer: document.getElementById('toast-container'),
                modeStamp: document.getElementById('mode-stamp'),
                modeDirect: document.getElementById('mode-direct'),
                modeCardStamp: document.getElementById('mode-card-stamp'),
                modeCardDirect: document.getElementById('mode-card-direct'),
                stampOptionsGroup: document.getElementById('stamp-options-group'),
                pdfStatusPill: document.getElementById('pdf-status-pill'),
                pdfOptionalTag: document.getElementById('pdf-optional-tag'),
                btnResetDefaultPdf: document.getElementById('btn-reset-default-pdf'),
                pdfDropzone: document.getElementById('pdf-dropzone'),
                pdfFileInput: document.getElementById('pdf-file-input'),
                pdfUploadIcon: document.getElementById('pdf-upload-icon'),
                pdfUploadSpinner: document.getElementById('pdf-upload-spinner'),
                pdfDropzoneTitle: document.getElementById('pdf-dropzone-title'),
                pdfDropzoneMeta: document.getElementById('pdf-dropzone-meta'),
                pdfUploadFeedback: document.getElementById('pdf-upload-feedback'),
                sampleName: document.getElementById('sample-name'),
                nameY: document.getElementById('name-y'),
                includeQr: document.getElementById('include-qr'),
                btnPreviewPdf: document.getElementById('btn-preview-pdf'),
                btnHeaderPreview: document.getElementById('btn-header-preview'),
                csvFileInput: document.getElementById('csv-file-input'),
                btnLoadCsv: document.getElementById('btn-load-csv'),
                btnDownloadSampleCsv: document.getElementById('btn-download-sample-csv'),
                btnClearRecipients: document.getElementById('btn-clear-recipients'),
                recipientsInput: document.getElementById('recipients-input'),
                recipientsValidBadge: document.getElementById('recipients-valid-badge'),
                recipientsCapacityBadge: document.getElementById('recipients-capacity-badge'),
                recipientsInvalidBadge: document.getElementById('recipients-invalid-badge'),
                btnRemoveInvalid: document.getElementById('btn-remove-invalid'),
                recipientsLimitBox: document.getElementById('recipients-limit-box'),
                recipientsLimitText: document.getElementById('recipients-limit-text'),
                btnKeepFirst100: document.getElementById('btn-keep-first-100'),
                recipientsIssuesBox: document.getElementById('recipients-issues-box'),
                recipientsIssuesList: document.getElementById('recipients-issues-list'),
                recipientsNamesPreview: document.getElementById('recipients-names-preview'),
                emailSubject: document.getElementById('email-subject'),
                emailMessage: document.getElementById('email-message'),
                messageCharCount: document.getElementById('message-char-count'),
                smtpUsername: document.getElementById('smtp-username'),
                smtpPassword: document.getElementById('smtp-password'),
                smtpFromName: document.getElementById('smtp-from-name'),
                smtpHost: document.getElementById('smtp-host'),
                smtpPort: document.getElementById('smtp-port'),
                smtpEncryption: document.getElementById('smtp-encryption'),
                btnToggleSmtpPass: document.getElementById('btn-toggle-smtp-pass'),
                iconPassShow: document.getElementById('icon-pass-show'),
                iconPassHide: document.getElementById('icon-pass-hide'),
                btnTestSmtp: document.getElementById('btn-test-smtp'),
                spinnerTestSmtp: document.getElementById('spinner-test-smtp'),
                iconTestSmtp: document.getElementById('icon-test-smtp'),
                btnTestSmtpLabel: document.getElementById('btn-test-smtp-label'),
                smtpTestResult: document.getElementById('smtp-test-result'),
                btnSendAll: document.getElementById('btn-send-all'),
                spinnerSendAll: document.getElementById('spinner-send-all'),
                iconSendAll: document.getElementById('icon-send-all'),
                btnSendAllLabel: document.getElementById('btn-send-all-label'),
                btnStopSend: document.getElementById('btn-stop-send'),
                btnRetryFailed: document.getElementById('btn-retry-failed'),
                btnRetryFailedLabel: document.getElementById('btn-retry-failed-label'),
                dispatchProgressPanel: document.getElementById('dispatch-progress-panel'),
                dispatchStatusText: document.getElementById('dispatch-status-text'),
                dispatchCounterText: document.getElementById('dispatch-counter-text'),
                dispatchProgressTrack: document.getElementById('dispatch-progress-track'),
                dispatchProgressBar: document.getElementById('dispatch-progress-bar'),
                countSucceeded: document.getElementById('count-succeeded'),
                countFailed: document.getElementById('count-failed'),
                countRemaining: document.getElementById('count-remaining'),
                deliveryResultsTbody: document.getElementById('delivery-results-tbody'),
                previewModal: document.getElementById('preview-modal'),
                previewModalSubtitle: document.getElementById('preview-modal-subtitle'),
                previewPdfIframe: document.getElementById('preview-pdf-iframe'),
                btnModalOpenTab: document.getElementById('btn-modal-open-tab'),
                btnClosePreviewModal: document.getElementById('btn-close-preview-modal')
            };

            function escapeHtml(value) {
                return String(value ?? '')
                    .replace(/&/g, '&amp;')
                    .replace(/</g, '&lt;')
                    .replace(/>/g, '&gt;')
                    .replace(/"/g, '&quot;')
                    .replace(/'/g, '&#39;');
            }

            function formatBytes(bytes) {
                const num = Number(bytes || 0);
                if (num < 1024) return num + ' B';
                if (num < 1048576) return (num / 1024).toFixed(1) + ' KB';
                return (num / 1048576).toFixed(2) + ' MB';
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

            // --- STEP 1: Mode & PDF Upload ---
            function updateModeUi() {
                state.mode = els.modeDirect.checked ? 'direct' : 'stamp';
                const isStamp = state.mode === 'stamp';

                els.modeCardStamp.className = isStamp
                    ? 'relative flex items-start gap-3.5 p-4 rounded-xl border-2 border-navy bg-navy-soft/40 cursor-pointer transition-colors duration-200'
                    : 'relative flex items-start gap-3.5 p-4 rounded-xl border-2 border-slate-200 bg-white hover:border-slate-300 cursor-pointer transition-colors duration-200';

                els.modeCardDirect.className = !isStamp
                    ? 'relative flex items-start gap-3.5 p-4 rounded-xl border-2 border-navy bg-navy-soft/40 cursor-pointer transition-colors duration-200'
                    : 'relative flex items-start gap-3.5 p-4 rounded-xl border-2 border-slate-200 bg-white hover:border-slate-300 cursor-pointer transition-colors duration-200';

                els.stampOptionsGroup.classList.toggle('hidden', !isStamp);
                els.pdfOptionalTag.textContent = isStamp
                    ? '(Optional — SAC template already loaded)'
                    : '(Upload your finished PDF, or preview default SAC PDF)';

                refreshPdfStatusPill();
                updateSendButtonState();
            }

            function refreshPdfStatusPill() {
                if (state.uploadId === 'default') {
                    els.pdfStatusPill.className = 'inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-semibold bg-verified-soft text-emerald-900 border border-emerald-200';
                    els.pdfStatusPill.innerHTML =
                        '<svg class="w-3.5 h-3.5 text-verified shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.25" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="20 6 9 17 4 12"/></svg>' +
                        '<span>Pre-loaded SAC Certificate Ready</span>';
                    els.btnResetDefaultPdf.classList.add('hidden');
                    return;
                }

                els.btnResetDefaultPdf.classList.remove('hidden');

                if (state.mode === 'stamp' && !state.fpdiCompatible) {
                    els.pdfStatusPill.className = 'inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-semibold bg-amber-50 text-amber-950 border border-amber-300';
                    els.pdfStatusPill.innerHTML =
                        '<svg class="w-3.5 h-3.5 text-gold shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>' +
                        '<span>Direct Attach Only (Switch Mode)</span>';
                    return;
                }

                els.pdfStatusPill.className = 'inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-semibold bg-verified-soft text-emerald-900 border border-emerald-200';
                els.pdfStatusPill.innerHTML =
                    '<svg class="w-3.5 h-3.5 text-verified shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.25" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="20 6 9 17 4 12"/></svg>' +
                    '<span>PDF Verified &mdash; No Errors</span>';
            }

            function showPdfFeedback(htmlContent, type) {
                const styles = {
                    success: 'rounded-lg border border-emerald-200 bg-verified-soft text-emerald-950 px-4 py-3 text-sm',
                    warning: 'rounded-lg border border-amber-300 bg-amber-50 text-amber-950 px-4 py-3 text-sm',
                    error: 'rounded-lg border border-red-300 bg-red-50 text-red-950 px-4 py-3 text-sm'
                };
                els.pdfUploadFeedback.className = styles[type] || styles.success;
                els.pdfUploadFeedback.innerHTML = htmlContent;
                els.pdfUploadFeedback.classList.remove('hidden');
            }

            async function handlePdfUpload(file) {
                if (!file) return;

                const lowerName = file.name.toLowerCase();
                const isAllowedExt = lowerName.endsWith('.pdf') || lowerName.endsWith('.jpg') || lowerName.endsWith('.jpeg') || lowerName.endsWith('.png');
                const isAllowedMime = ['application/pdf', 'image/jpeg', 'image/png'].includes(file.type);
                if (!isAllowedExt && !isAllowedMime) {
                    showPdfFeedback('<strong>Invalid file type:</strong> Please select a valid <span class="font-mono">.pdf</span>, <span class="font-mono">.jpg</span>, <span class="font-mono">.jpeg</span>, or <span class="font-mono">.png</span> certificate file.', 'error');
                    return;
                }

                if (file.size > 15 * 1024 * 1024) {
                    showPdfFeedback('<strong>File too large:</strong> Maximum allowed upload size is 15 MB.', 'error');
                    return;
                }

                els.pdfUploadIcon.classList.add('hidden');
                els.pdfUploadSpinner.classList.remove('hidden');
                els.pdfDropzoneTitle.textContent = 'Validating & preparing certificate...';

                const formData = new FormData();
                formData.append('action', 'upload_pdf');
                formData.append('mode', state.mode);
                formData.append('pdf_file', file);

                try {
                    const response = await fetch('api/send-direct.php', {
                        method: 'POST',
                        headers: {
                            'X-CSRF-Token': CSRF_TOKEN,
                            'Accept': 'application/json'
                        },
                        body: formData,
                        credentials: 'same-origin'
                    });

                    let payload = null;
                    try {
                        payload = await response.json();
                    } catch (_) {
                        throw new Error('Unexpected response from PDF upload endpoint.');
                    }

                    if (!response.ok || !payload || !payload.success || !payload.data) {
                        const errMsg = (payload && payload.message) ? payload.message : 'PDF upload failed.';
                        showPdfFeedback('<strong>Upload failed:</strong> ' + escapeHtml(errMsg), 'error');
                        els.pdfDropzoneTitle.innerHTML = 'Drop your <span class="font-mono">.pdf</span>, <span class="font-mono">.jpg</span>, or <span class="font-mono">.png</span> here or <span class="text-navy underline underline-offset-2">browse files</span>';
                        return;
                    }

                    const data = payload.data;
                    state.uploadId = String(data.upload_id || 'default');
                    state.uploadedFilename = String(data.original_name || file.name);
                    state.uploadedSizeBytes = Number(data.size_bytes || file.size);
                    state.fpdiCompatible = data.fpdi_compatible !== false;

                    els.pdfDropzoneTitle.textContent = 'Uploaded: ' + state.uploadedFilename;
                    els.pdfDropzoneMeta.textContent = formatBytes(state.uploadedSizeBytes) + ' — click or drop another PDF/JPG/PNG to replace';

                    refreshPdfStatusPill();
                    updateSendButtonState();

                    if (!state.fpdiCompatible) {
                        showPdfFeedback(
                            '<div class="space-y-2">' +
                                '<p><strong>PDF Verified for Direct Attach:</strong> <span class="font-mono">' + escapeHtml(state.uploadedFilename) + '</span> (' + escapeHtml(formatBytes(state.uploadedSizeBytes)) + ') uses PDF features that cannot be name-stamped automatically.</p>' +
                                '<p class="text-xs">Switch to <strong>Direct Attach Mode</strong> to send this exact PDF untouched with zero errors, or re-export as PDF 1.4 for name stamping.</p>' +
                                (state.mode === 'stamp'
                                    ? '<button type="button" id="btn-switch-direct-inline" class="inline-flex items-center px-3 py-1.5 rounded-lg bg-navy text-white text-xs font-semibold hover:bg-navy-dark cursor-pointer">Switch to Direct Attach Mode</button>'
                                    : '') +
                            '</div>',
                            state.mode === 'stamp' ? 'warning' : 'success'
                        );
                        const switchBtn = document.getElementById('btn-switch-direct-inline');
                        if (switchBtn) {
                            switchBtn.addEventListener('click', () => {
                                els.modeDirect.checked = true;
                                updateModeUi();
                                showPdfFeedback(
                                    '<strong>PDF Verified &mdash; Ready for Direct Attach:</strong> <span class="font-mono">' + escapeHtml(state.uploadedFilename) + '</span> (' + escapeHtml(formatBytes(state.uploadedSizeBytes)) + ') will be attached as-is.',
                                    'success'
                                );
                            });
                        }
                    } else if (data.converted_from_image) {
                        showPdfFeedback(
                            '<strong>Picture Converted to PDF &mdash; No Errors:</strong> <span class="font-mono">' + escapeHtml(state.uploadedFilename) + '</span> (' + escapeHtml(formatBytes(state.uploadedSizeBytes)) + ') is ready for name stamping or direct sending.',
                            'success'
                        );
                    } else {
                        const normNote = data.normalized ? ' (auto-normalized for clean name stamping)' : '';
                        showPdfFeedback(
                            '<strong>PDF Verified &mdash; No Errors:</strong> <span class="font-mono">' + escapeHtml(state.uploadedFilename) + '</span> (' + escapeHtml(formatBytes(state.uploadedSizeBytes)) + ')' + escapeHtml(normNote) + '.',
                            'success'
                        );
                    }

                    showToast(data.converted_from_image ? 'Certificate picture converted to PDF and ready.' : 'Certificate PDF uploaded and verified.', 'success');
                } catch (err) {
                    const msg = err instanceof Error ? err.message : 'Network error uploading PDF.';
                    showPdfFeedback('<strong>Upload error:</strong> ' + escapeHtml(msg), 'error');
                    els.pdfDropzoneTitle.innerHTML = 'Drop your <span class="font-mono">.pdf</span> here or <span class="text-navy underline underline-offset-2">browse files</span>';
                } finally {
                    els.pdfUploadIcon.classList.remove('hidden');
                    els.pdfUploadSpinner.classList.add('hidden');
                    els.pdfFileInput.value = '';
                }
            }

            els.modeStamp.addEventListener('change', updateModeUi);
            els.modeDirect.addEventListener('change', updateModeUi);

            els.btnResetDefaultPdf.addEventListener('click', () => {
                state.uploadId = 'default';
                state.uploadedFilename = '';
                state.uploadedSizeBytes = 0;
                state.fpdiCompatible = true;
                els.pdfDropzoneTitle.innerHTML = 'Drop your <span class="font-mono">.pdf</span>, <span class="font-mono">.jpg</span>, or <span class="font-mono">.png</span> here or <span class="text-navy underline underline-offset-2">browse files</span>';
                els.pdfDropzoneMeta.textContent = 'Supports PDF, JPG, JPEG, and PNG up to 15 MB · Pictures auto-convert to crisp PDF for stamping or direct sending';
                els.pdfUploadFeedback.classList.add('hidden');
                refreshPdfStatusPill();
                updateSendButtonState();
                showToast('Reverted to pre-loaded St. Anthony\'s College Career Ready Certificate.', 'info');
            });

            els.pdfDropzone.addEventListener('click', () => els.pdfFileInput.click());
            els.pdfDropzone.addEventListener('keydown', (e) => {
                if (e.key === 'Enter' || e.key === ' ') {
                    e.preventDefault();
                    els.pdfFileInput.click();
                }
            });
            els.pdfFileInput.addEventListener('change', () => {
                if (els.pdfFileInput.files && els.pdfFileInput.files[0]) {
                    handlePdfUpload(els.pdfFileInput.files[0]);
                }
            });
            ['dragenter', 'dragover'].forEach((evt) => {
                els.pdfDropzone.addEventListener(evt, (e) => {
                    e.preventDefault();
                    els.pdfDropzone.classList.add('border-navy', 'bg-navy-soft/50');
                });
            });
            ['dragleave', 'drop'].forEach((evt) => {
                els.pdfDropzone.addEventListener(evt, (e) => {
                    e.preventDefault();
                    els.pdfDropzone.classList.remove('border-navy', 'bg-navy-soft/50');
                });
            });
            els.pdfDropzone.addEventListener('drop', (e) => {
                const file = e.dataTransfer && e.dataTransfer.files && e.dataTransfer.files[0];
                if (file) handlePdfUpload(file);
            });

            // --- Live PDF Preview Modal ---
            function buildPreviewUrl(cacheBust = true) {
                const params = new URLSearchParams();
                params.set('action', 'preview_pdf');
                params.set('upload_id', state.uploadId);
                params.set('mode', state.mode);
                const sampleName = els.sampleName.value.trim() || 'Jhon Estrabo';
                const parsedY = parseFloat(els.nameY.value);
                const nameY = Number.isFinite(parsedY) ? Math.max(0, Math.min(300, parsedY)) : DEFAULT_NAME_Y;
                params.set('sample_name', sampleName);
                params.set('name_y', String(nameY));
                params.set('include_qr', els.includeQr.checked ? '1' : '0');
                if (cacheBust) {
                    params.set('_t', String(Date.now()));
                }
                return 'api/send-direct.php?' + params.toString();
            }

            function openPreviewModal() {
                if (state.mode === 'stamp' && !state.fpdiCompatible) {
                    showToast('This uploaded PDF requires Direct Attach Mode. Switch mode to preview or attach it.', 'warning');
                    return;
                }
                const liveUrl = buildPreviewUrl(true);
                const tabUrl = buildPreviewUrl(false);
                const sampleName = els.sampleName.value.trim() || 'Jhon Estrabo';

                els.previewModalSubtitle.textContent = state.mode === 'stamp'
                    ? 'Name-Stamped Preview ("' + sampleName + '") — Name Y = ' + (els.nameY.value || DEFAULT_NAME_Y) + ' mm'
                    : 'Direct Attachment Preview — ' + (state.uploadedFilename || 'Pre-loaded SAC Career Ready Certificate');

                els.btnModalOpenTab.href = tabUrl;
                els.previewPdfIframe.src = liveUrl;
                els.previewModal.classList.remove('hidden');
                els.btnClosePreviewModal.focus();
            }

            function closePreviewModal() {
                els.previewModal.classList.add('hidden');
                els.previewPdfIframe.src = 'about:blank';
            }

            els.btnPreviewPdf.addEventListener('click', openPreviewModal);
            els.btnHeaderPreview.addEventListener('click', openPreviewModal);
            els.btnClosePreviewModal.addEventListener('click', closePreviewModal);
            els.previewModal.addEventListener('click', (e) => {
                if (e.target === els.previewModal) closePreviewModal();
            });
            document.addEventListener('keydown', (e) => {
                if (e.key === 'Escape' && !els.previewModal.classList.contains('hidden')) {
                    closePreviewModal();
                }
            });

            // --- STEP 2: Recipients Parser & CSV Import ---
            function parseCsvLine(line) {
                const cells = [];
                let current = '';
                let inQuotes = false;
                for (let i = 0; i < line.length; i++) {
                    const ch = line[i];
                    if (ch === '"') {
                        if (inQuotes && line[i + 1] === '"') {
                            current += '"';
                            i += 1;
                        } else {
                            inQuotes = !inQuotes;
                        }
                    } else if (ch === ',' && !inQuotes) {
                        cells.push(current.trim());
                        current = '';
                    } else {
                        current += ch;
                    }
                }
                cells.push(current.trim());
                return cells;
            }

            function extractNameAndEmailFromLine(rawLine) {
                const line = rawLine.trim();
                if (!line) return null;

                // Pattern: Full Name <email@domain.com>
                const angleMatch = /^(.*?)<([^<>@\s]+@[^<>@\s]+\.[^<>@\s]+)>$/.exec(line);
                if (angleMatch) {
                    return {
                        name: angleMatch[1].replace(/^["']|["']$/g, '').trim(),
                        email: angleMatch[2].trim().toLowerCase()
                    };
                }

                // Pattern: CSV or tab/semicolon separated
                let parts = [];
                if (line.includes('\t')) {
                    parts = line.split('\t').map((s) => s.trim());
                } else if (line.includes(',')) {
                    parts = parseCsvLine(line);
                } else if (line.includes(';')) {
                    parts = line.split(';').map((s) => s.trim());
                } else {
                    // Check for space-separated "Full Name email@domain.com" or "email@domain.com Full Name"
                    const tokens = line.split(/\s+/).filter(Boolean);
                    const emailTokenIdx = tokens.findIndex((tok) => EMAIL_REGEX.test(tok));
                    if (emailTokenIdx !== -1 && tokens.length > 1) {
                        const email = tokens[emailTokenIdx].toLowerCase();
                        const nameTokens = tokens.filter((_, idx) => idx !== emailTokenIdx);
                        return { name: nameTokens.join(' ').replace(/^["']|["']$/g, '').trim(), email };
                    }
                    // Single token (just email)
                    return { name: '', email: line.toLowerCase() };
                }

                // Locate email column dynamically among parts
                let emailIdx = -1;
                for (let i = 0; i < parts.length; i++) {
                    if (EMAIL_REGEX.test(parts[i])) {
                        emailIdx = i;
                        break;
                    }
                }

                if (emailIdx === -1) {
                    // Fallback: maybe last column was attempted email
                    const candidateEmail = parts[parts.length - 1] || '';
                    const candidateName = parts.slice(0, -1).join(' ').trim();
                    return { name: candidateName, email: candidateEmail.toLowerCase() };
                }

                const email = parts[emailIdx].toLowerCase();
                // Name is typically the column immediately before email, or first non-email column
                let name = '';
                if (emailIdx > 0) {
                    name = parts[emailIdx - 1].replace(/^["']|["']$/g, '').trim();
                } else if (parts.length > 1) {
                    name = parts[1].replace(/^["']|["']$/g, '').trim();
                }

                return { name, email };
            }

            function parseRecipientsTextarea() {
                const lines = els.recipientsInput.value.split(/\r?\n/);
                const valid = [];
                const issues = [];
                const seenEmails = new Set();

                lines.forEach((rawLine, idx) => {
                    const lineNum = idx + 1;
                    const trimmed = rawLine.trim();
                    if (!trimmed) return;

                    // Silently ignore obvious header lines pasted from spreadsheets
                    if (lineNum === 1 && /^(student_id|name|full_name)\s*[,;\t]/i.test(trimmed) && /email/i.test(trimmed) && !trimmed.includes('@')) {
                        return;
                    }

                    const parsed = extractNameAndEmailFromLine(trimmed);
                    if (!parsed || !EMAIL_REGEX.test(parsed.email)) {
                        issues.push({ lineNum, raw: trimmed, reason: 'Invalid email address' });
                        return;
                    }

                    if (seenEmails.has(parsed.email)) {
                        issues.push({ lineNum, raw: trimmed, reason: 'Duplicate email (' + parsed.email + ')' });
                        return;
                    }

                    seenEmails.add(parsed.email);
                    const hasExplicitName = Boolean(parsed.name && parsed.name.trim() !== '');
                    const displayName = hasExplicitName ? parsed.name.trim() : deriveNameFromEmail(parsed.email);
                    valid.push({ name: displayName, email: parsed.email, derived: !hasExplicitName });
                });

                state.validRecipients = valid;
                state.invalidLines = issues;

                renderRecipientStats();
                updateSendButtonState();
            }

            function deriveNameFromEmail(email) {
                const local = String(email.split('@')[0] || '');
                if (!local) return 'Participant';
                return local
                    .replace(/[._-]+/g, ' ')
                    .replace(/\b\w/g, (c) => c.toUpperCase())
                    .trim();
            }

            function renderRecipientStats() {
                const vCount = state.validRecipients.length;
                const iCount = state.invalidLines.length;
                const isOverLimit = vCount > MAX_RECIPIENTS_PER_SEND;

                els.recipientsValidBadge.textContent = vCount + ' valid recipient' + (vCount === 1 ? '' : 's') + ' ready';
                els.recipientsValidBadge.className = isOverLimit
                    ? 'inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-bold bg-red-100 text-red-900 border border-red-300 tabular-nums'
                    : vCount > 0
                        ? 'inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-bold bg-verified-soft text-emerald-900 border border-emerald-200 tabular-nums'
                        : 'inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-bold bg-slate-200 text-slate-800 tabular-nums';

                els.recipientsCapacityBadge.textContent = vCount + ' / ' + MAX_RECIPIENTS_PER_SEND + ' recipients';
                els.recipientsCapacityBadge.className = isOverLimit
                    ? 'inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-mono font-bold bg-red-50 text-red-900 border border-red-300 tabular-nums'
                    : vCount > 0
                        ? 'inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-mono font-semibold bg-white text-navy border border-navy/25 tabular-nums'
                        : 'inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-mono font-semibold bg-white text-slate-700 border border-slate-300 tabular-nums';

                if (isOverLimit) {
                    els.recipientsLimitText.textContent =
                        'Maximum is ' + MAX_RECIPIENTS_PER_SEND + ' recipients per send (currently ' + vCount + '). Please trim your list to ' + MAX_RECIPIENTS_PER_SEND + ' or fewer before sending.';
                    els.recipientsLimitBox.classList.remove('hidden');
                } else {
                    els.recipientsLimitBox.classList.add('hidden');
                    els.recipientsLimitText.textContent = '';
                }

                if (vCount > 0 && state.mode === 'stamp') {
                    const derivedItems = state.validRecipients.filter((r) => r.derived);
                    const sampleList = state.validRecipients
                        .slice(0, 5)
                        .map((r) => '<span class="inline-flex items-center gap-1 px-2 py-0.5 rounded bg-white border border-slate-200 font-medium text-slate-900">' + escapeHtml(r.name) + ' <span class="text-slate-400 font-mono text-[11px]">&rarr; ' + escapeHtml(r.email) + '</span></span>')
                        .join(' ');
                    const moreNote = vCount > 5 ? ' <span class="text-slate-600">+ ' + (vCount - 5) + ' more</span>' : '';

                    if (derivedItems.length > 0) {
                        const example = derivedItems[0];
                        els.recipientsNamesPreview.className = 'rounded-lg border border-amber-300 bg-amber-50 px-4 py-3 text-xs text-amber-950 space-y-2';
                        els.recipientsNamesPreview.innerHTML =
                            '<p><strong>Heads up &mdash; ' + derivedItems.length + ' email' + (derivedItems.length === 1 ? ' has' : 's have') + ' no full name typed in Step 2:</strong> the name <span class="font-mono font-semibold">' + escapeHtml(example.name) + '</span> was auto-guessed from <span class="font-mono">' + escapeHtml(example.email) + '</span>. To print the exact name with spaces, write <span class="font-mono font-semibold">Full Name, ' + escapeHtml(example.email) + '</span> (or <span class="font-mono font-semibold">Full Name ' + escapeHtml(example.email) + '</span>) in Step 2.</p>' +
                            '<div class="flex flex-wrap items-center gap-1.5"><span class="font-semibold text-amber-900">Will stamp:</span> ' + sampleList + moreNote + '</div>';
                    } else {
                        els.recipientsNamesPreview.className = 'rounded-lg border border-emerald-200 bg-verified-soft/60 px-4 py-3 text-xs text-emerald-950 space-y-1.5';
                        els.recipientsNamesPreview.innerHTML =
                            '<div class="flex flex-wrap items-center gap-1.5"><span class="font-semibold text-emerald-900">Exact names that will stamp on certificates:</span> ' + sampleList + moreNote + '</div>';
                    }
                    els.recipientsNamesPreview.classList.remove('hidden');
                } else {
                    els.recipientsNamesPreview.classList.add('hidden');
                    els.recipientsNamesPreview.innerHTML = '';
                }

                if (iCount > 0) {
                    els.recipientsInvalidBadge.textContent = iCount + ' invalid / duplicate line' + (iCount === 1 ? '' : 's');
                    els.recipientsInvalidBadge.classList.remove('hidden');
                    els.btnRemoveInvalid.classList.remove('hidden');
                    els.recipientsIssuesBox.classList.remove('hidden');
                    els.recipientsIssuesList.innerHTML = state.invalidLines.map((item) =>
                        '<li>Line ' + item.lineNum + ': ' + escapeHtml(item.reason) + ' &mdash; <span class="text-slate-700">' + escapeHtml(item.raw.slice(0, 80)) + '</span></li>'
                    ).join('');
                } else {
                    els.recipientsInvalidBadge.classList.add('hidden');
                    els.btnRemoveInvalid.classList.add('hidden');
                    els.recipientsIssuesBox.classList.add('hidden');
                    els.recipientsIssuesList.innerHTML = '';
                }
            }

            function formatRecipientsAsLines(recipients) {
                return recipients.map((r) => {
                    const needsQuotes = r.name.includes(',');
                    const formattedName = needsQuotes ? '"' + r.name.replace(/"/g, '""') + '"' : r.name;
                    return formattedName + ', ' + r.email;
                }).join('\n');
            }

            els.recipientsInput.addEventListener('input', parseRecipientsTextarea);

            els.btnRemoveInvalid.addEventListener('click', () => {
                els.recipientsInput.value = formatRecipientsAsLines(state.validRecipients);
                parseRecipientsTextarea();
                showToast('Removed invalid and duplicate lines.', 'success');
            });

            els.btnKeepFirst100.addEventListener('click', () => {
                const trimmed = state.validRecipients.slice(0, MAX_RECIPIENTS_PER_SEND);
                els.recipientsInput.value = formatRecipientsAsLines(trimmed);
                parseRecipientsTextarea();
                showToast('Trimmed recipient list to the first ' + trimmed.length + ' valid recipients.', 'success');
            });

            els.btnClearRecipients.addEventListener('click', () => {
                els.recipientsInput.value = '';
                parseRecipientsTextarea();
            });

            // Client-Side CSV File Importer
            els.btnLoadCsv.addEventListener('click', () => els.csvFileInput.click());
            els.csvFileInput.addEventListener('change', async () => {
                const file = els.csvFileInput.files && els.csvFileInput.files[0];
                if (!file) return;

                try {
                    let text = await file.text();
                    // Strip UTF-8 BOM
                    text = text.replace(/^\uFEFF/, '');
                    const rawLines = text.split(/\r?\n/).filter((l) => l.trim() !== '');
                    if (rawLines.length === 0) {
                        showToast('The selected CSV file is empty.', 'warning');
                        return;
                    }

                    const firstRow = parseCsvLine(rawLines[0]);
                    const lowerHeaders = firstRow.map((h) => h.toLowerCase().replace(/\s+/g, '_'));
                    const hasHeader = lowerHeaders.some((h) => ['email', 'email_address', 'full_name', 'name', 'student_id'].includes(h))
                        && !firstRow.some((cell) => EMAIL_REGEX.test(cell));

                    let emailCol = lowerHeaders.findIndex((h) => h === 'email' || h === 'email_address' || h === 'gmail');
                    let nameCol = lowerHeaders.findIndex((h) => h === 'full_name' || h === 'name' || h === 'student_name' || h === 'participant');

                    const dataLines = hasHeader ? rawLines.slice(1) : rawLines;
                    const importedLines = [];

                    for (const line of dataLines) {
                        const cols = parseCsvLine(line);
                        if (cols.every((c) => c === '')) continue;

                        if (hasHeader && emailCol !== -1) {
                            const emailVal = (cols[emailCol] || '').trim();
                            const nameVal = nameCol !== -1 ? (cols[nameCol] || '').trim() : '';
                            if (nameVal) {
                                const safeName = nameVal.includes(',') ? '"' + nameVal.replace(/"/g, '""') + '"' : nameVal;
                                importedLines.push(safeName + ', ' + emailVal);
                            } else {
                                importedLines.push(emailVal);
                            }
                        } else {
                            importedLines.push(line);
                        }
                    }

                    const existing = els.recipientsInput.value.trim();
                    els.recipientsInput.value = existing
                        ? existing + '\n' + importedLines.join('\n')
                        : importedLines.join('\n');

                    parseRecipientsTextarea();
                    showToast('Loaded ' + importedLines.length + ' row(s) from ' + file.name + '.', 'success');
                } catch (_) {
                    showToast('Could not read the selected CSV file.', 'error');
                } finally {
                    els.csvFileInput.value = '';
                }
            });

            // Sample CSV Download
            els.btnDownloadSampleCsv.addEventListener('click', () => {
                const sampleCsv = [
                    'full_name,email',
                    '"Jhon Estrabo",jhon.estrabo@gmail.com',
                    '"Ma. Peñalosa Niño-Dela Cruz",ma.penalosa@gmail.com',
                    '"Juan Dela Cruz",juan.delacruz@sac.edu.ph'
                ].join('\r\n');
                const blob = new Blob(['\uFEFF' + sampleCsv], { type: 'text/csv;charset=utf-8;' });
                const url = URL.createObjectURL(blob);
                const link = document.createElement('a');
                link.href = url;
                link.download = 'career-ready-classmates-sample.csv';
                document.body.appendChild(link);
                link.click();
                link.remove();
                URL.revokeObjectURL(url);
            });

            // --- STEP 3: Message Character Counter ---
            function updateCharCount() {
                els.messageCharCount.textContent = els.emailMessage.value.length + ' / 4000';
            }
            els.emailMessage.addEventListener('input', updateCharCount);
            updateCharCount();

            // --- STEP 4: SMTP & Batched Sending ---
            els.btnToggleSmtpPass.addEventListener('click', () => {
                const isHidden = els.smtpPassword.type === 'password';
                els.smtpPassword.type = isHidden ? 'text' : 'password';
                els.btnToggleSmtpPass.setAttribute('aria-pressed', isHidden ? 'true' : 'false');
                els.btnToggleSmtpPass.setAttribute('aria-label', isHidden ? 'Hide password' : 'Show password');
                els.iconPassShow.classList.toggle('hidden', isHidden);
                els.iconPassHide.classList.toggle('hidden', !isHidden);
            });

            const DEFAULT_SMTP_HOST = <?= json_encode($defaultSmtpHost, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) ?>;
            const DEFAULT_SMTP_PORT = <?= (int) $defaultSmtpPort ?>;
            const DEFAULT_SMTP_ENCRYPTION = <?= json_encode($defaultSmtpEncryption, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) ?>;

            function buildSmtpPayload() {
                const username = els.smtpUsername.value.trim();
                const password = els.smtpPassword.value.trim();
                const fromName = els.smtpFromName.value.trim();
                const host = els.smtpHost.value.trim();
                const port = parseInt(els.smtpPort.value, 10);
                const encryption = els.smtpEncryption.value;

                const validPort = Number.isFinite(port) && port >= 1 && port <= 65535 ? port : DEFAULT_SMTP_PORT;
                const hasCustomServer = (host && host !== DEFAULT_SMTP_HOST)
                    || validPort !== DEFAULT_SMTP_PORT
                    || (encryption && encryption !== DEFAULT_SMTP_ENCRYPTION);

                if (!username && !password && !hasCustomServer) {
                    return fromName ? { from_name: fromName } : null;
                }

                const payload = {
                    host: host || DEFAULT_SMTP_HOST || 'smtp.gmail.com',
                    port: validPort,
                    encryption: encryption || DEFAULT_SMTP_ENCRYPTION || 'tls',
                    from_name: fromName || 'SAC ITE Seminar Committee'
                };
                if (username) payload.username = username;
                if (password) payload.password = password;
                return payload;
            }

            // Test SMTP Connection
            els.btnTestSmtp.addEventListener('click', async () => {
                els.btnTestSmtp.disabled = true;
                els.spinnerTestSmtp.classList.remove('hidden');
                els.iconTestSmtp.classList.add('hidden');
                els.btnTestSmtpLabel.textContent = 'Testing Connection...';
                els.smtpTestResult.classList.add('hidden');

                try {
                    const response = await fetch('api/send-direct.php', {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'X-CSRF-Token': CSRF_TOKEN,
                            'Accept': 'application/json'
                        },
                        body: JSON.stringify({
                            action: 'test_smtp',
                            smtp: buildSmtpPayload()
                        }),
                        credentials: 'same-origin'
                    });

                    const payload = await response.json();
                    if (!response.ok || !payload || !payload.success) {
                        els.smtpTestResult.className = 'text-xs font-semibold px-3 py-2 rounded-lg border border-red-300 bg-red-50 text-red-900';
                        els.smtpTestResult.textContent = (payload && payload.message) ? payload.message : 'SMTP connection failed.';
                        els.smtpTestResult.classList.remove('hidden');
                        return;
                    }

                    els.smtpTestResult.className = 'text-xs font-semibold px-3 py-2 rounded-lg border border-emerald-300 bg-verified-soft text-emerald-950';
                    els.smtpTestResult.textContent = payload.message || 'SMTP connected successfully — ready to send!';
                    els.smtpTestResult.classList.remove('hidden');
                } catch (err) {
                    els.smtpTestResult.className = 'text-xs font-semibold px-3 py-2 rounded-lg border border-red-300 bg-red-50 text-red-900';
                    els.smtpTestResult.textContent = err instanceof Error ? err.message : 'Network error testing SMTP connection.';
                    els.smtpTestResult.classList.remove('hidden');
                } finally {
                    els.btnTestSmtp.disabled = false;
                    els.spinnerTestSmtp.classList.add('hidden');
                    els.iconTestSmtp.classList.remove('hidden');
                    els.btnTestSmtpLabel.textContent = 'Test SMTP Connection';
                }
            });

            function updateSendButtonState() {
                const count = state.validRecipients.length;
                const isOverLimit = count > MAX_RECIPIENTS_PER_SEND;
                const blockedByIncompatiblePdf = state.mode === 'stamp' && !state.fpdiCompatible;
                els.btnSendAll.disabled = state.isSending || count === 0 || isOverLimit || blockedByIncompatiblePdf;

                if (!state.isSending) {
                    if (isOverLimit) {
                        els.btnSendAllLabel.textContent = 'Too Many Recipients (' + count + ' / ' + MAX_RECIPIENTS_PER_SEND + ' Max)';
                    } else if (count > 0) {
                        els.btnSendAllLabel.textContent = 'Send Certificates to All ' + count + ' Recipient' + (count === 1 ? '' : 's');
                    } else {
                        els.btnSendAllLabel.textContent = 'Send Certificates to All Recipients';
                    }
                }
            }

            function renderDeliveryRow(index, item) {
                const tr = document.createElement('tr');
                const badge = item.success
                    ? '<span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full bg-verified-soft text-emerald-900 border border-emerald-200 font-semibold">Sent</span>'
                    : '<span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full bg-red-50 text-red-900 border border-red-200 font-semibold">Failed</span>';

                tr.innerHTML =
                    '<td class="px-3 py-2 font-mono text-slate-500 tabular-nums">' + index + '</td>' +
                    '<td class="px-3 py-2 font-medium text-slate-900">' + escapeHtml(item.name || '—') + '</td>' +
                    '<td class="px-3 py-2 font-mono text-slate-700 break-all">' + escapeHtml(item.email || '') + '</td>' +
                    '<td class="px-3 py-2 whitespace-nowrap">' + badge + '</td>' +
                    '<td class="px-3 py-2 text-slate-600">' + escapeHtml(item.success ? 'Delivered with PDF attachment' : (item.error || 'Delivery failed')) + '</td>';

                els.deliveryResultsTbody.appendChild(tr);
            }

            async function runBatchDispatch(targetRecipients) {
                if (state.isSending || targetRecipients.length === 0) return;

                if (targetRecipients.length > MAX_RECIPIENTS_PER_SEND) {
                    showToast(
                        'Maximum is ' + MAX_RECIPIENTS_PER_SEND + ' recipients per send (currently ' + targetRecipients.length + '). Please trim your list to ' + MAX_RECIPIENTS_PER_SEND + ' or fewer.',
                        'error'
                    );
                    return;
                }

                if (state.mode === 'stamp' && !state.fpdiCompatible) {
                    showToast('Switch to Direct Attach Mode or upload a compatible PDF before sending.', 'warning');
                    return;
                }

                const subject = els.emailSubject.value.trim() || 'Certificate of Participation — Career Ready Seminar';
                const message = els.emailMessage.value.trim() || 'Thank you for attending our seminar, here is your certificate.';
                const parsedY = parseFloat(els.nameY.value);
                const nameY = Number.isFinite(parsedY) ? Math.max(0, Math.min(300, parsedY)) : DEFAULT_NAME_Y;
                const smtp = buildSmtpPayload();

                state.isSending = true;
                state.stopRequested = false;
                state.failedRecipients = [];
                state.deliveryLog = [];

                els.deliveryResultsTbody.innerHTML = '';
                els.dispatchProgressPanel.classList.remove('hidden');
                els.btnStopSend.classList.remove('hidden');
                els.btnStopSend.disabled = false;
                els.btnRetryFailed.classList.add('hidden');
                els.btnSendAll.disabled = true;
                els.spinnerSendAll.classList.remove('hidden');
                els.iconSendAll.classList.add('hidden');
                els.btnSendAllLabel.textContent = 'Sending Certificates...';

                const total = targetRecipients.length;
                let processed = 0;
                let succeeded = 0;
                let failed = 0;

                const updateProgress = (statusMsg) => {
                    const remaining = Math.max(0, total - processed);
                    const pct = total > 0 ? Math.round((processed / total) * 100) : 0;
                    els.dispatchStatusText.textContent = statusMsg;
                    els.dispatchCounterText.textContent = 'Sent ' + processed + ' / ' + total + ' (' + pct + '%)';
                    els.dispatchProgressBar.style.width = pct + '%';
                    els.dispatchProgressTrack.setAttribute('aria-valuenow', String(pct));
                    els.countSucceeded.textContent = String(succeeded);
                    els.countFailed.textContent = String(failed);
                    els.countRemaining.textContent = String(remaining);
                };

                updateProgress('Starting batch dispatch (5 classmates per request)...');

                try {
                    for (let offset = 0; offset < total; offset += BATCH_SIZE) {
                        if (state.stopRequested) {
                            updateProgress('Stopped by user after ' + processed + ' of ' + total + ' recipients.');
                            showToast('Sending stopped cleanly.', 'info');
                            break;
                        }

                        const chunk = targetRecipients.slice(offset, offset + BATCH_SIZE);
                        const batchNum = Math.floor(offset / BATCH_SIZE) + 1;
                        const totalBatches = Math.ceil(total / BATCH_SIZE);
                        updateProgress('Sending batch ' + batchNum + ' of ' + totalBatches + ' (' + chunk.length + ' recipient' + (chunk.length === 1 ? '' : 's') + ')...');

                        const response = await fetch('api/send-direct.php', {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/json',
                                'X-CSRF-Token': CSRF_TOKEN,
                                'Accept': 'application/json'
                            },
                            body: JSON.stringify({
                                action: 'send_batch',
                                mode: state.mode,
                                upload_id: state.uploadId,
                                recipients: chunk,
                                subject,
                                message,
                                include_qr: els.includeQr.checked,
                                name_y: nameY,
                                smtp
                            }),
                            credentials: 'same-origin'
                        });

                        let payload = null;
                        try {
                            payload = await response.json();
                        } catch (_) {
                            throw new Error('Server returned an unexpected response during batch #' + batchNum + '.');
                        }

                        if (!response.ok || !payload || !payload.success || !payload.data) {
                            const errMsg = (payload && payload.message) ? payload.message : 'Batch #' + batchNum + ' failed.';
                            for (const rec of chunk) {
                                processed += 1;
                                failed += 1;
                                state.failedRecipients.push(rec);
                                renderDeliveryRow(processed, {
                                    name: rec.name,
                                    email: rec.email,
                                    success: false,
                                    error: errMsg
                                });
                            }
                            updateProgress('Batch #' + batchNum + ' encountered an error: ' + errMsg);
                            showToast(errMsg, 'error');
                            break;
                        }

                        const results = Array.isArray(payload.data.results) ? payload.data.results : [];
                        for (const res of results) {
                            processed += 1;
                            if (res.success) {
                                succeeded += 1;
                            } else {
                                failed += 1;
                                state.failedRecipients.push({
                                    name: res.name || '',
                                    email: res.email || ''
                                });
                            }
                            renderDeliveryRow(processed, res);
                        }

                        updateProgress(
                            processed >= total
                                ? 'Dispatch complete — ' + succeeded + ' sent, ' + failed + ' failed.'
                                : 'Completed batch ' + batchNum + ' of ' + totalBatches + '...'
                        );
                    }

                    if (!state.stopRequested && processed >= total) {
                        showToast(
                            'Finished sending: ' + succeeded + ' succeeded, ' + failed + ' failed.',
                            failed > 0 ? 'warning' : 'success'
                        );
                    }
                } catch (err) {
                    const msg = err instanceof Error ? err.message : 'Network error during sending.';
                    updateProgress('Interrupted: ' + msg);
                    showToast(msg, 'error');
                } finally {
                    state.isSending = false;
                    state.stopRequested = false;
                    els.spinnerSendAll.classList.add('hidden');
                    els.iconSendAll.classList.remove('hidden');
                    els.btnStopSend.classList.add('hidden');
                    updateSendButtonState();

                    if (state.failedRecipients.length > 0) {
                        els.btnRetryFailedLabel.textContent = 'Retry Failed Only (' + state.failedRecipients.length + ')';
                        els.btnRetryFailed.classList.remove('hidden');
                    } else {
                        els.btnRetryFailed.classList.add('hidden');
                    }
                }
            }

            els.btnSendAll.addEventListener('click', () => {
                runBatchDispatch([...state.validRecipients]);
            });

            els.btnStopSend.addEventListener('click', () => {
                state.stopRequested = true;
                els.btnStopSend.disabled = true;
                els.dispatchStatusText.textContent = 'Stopping after current batch finishes...';
            });

            els.btnRetryFailed.addEventListener('click', () => {
                const retryList = [...state.failedRecipients];
                if (retryList.length > 0) {
                    runBatchDispatch(retryList);
                }
            });

            // Initialize UI state
            updateModeUi();
            parseRecipientsTextarea();
        })();
    </script>
</body>
</html>
