<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/vendor/autoload.php';

use App\Config;
use App\Validator;

header('X-Frame-Options: SAMEORIGIN');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: strict-origin-when-cross-origin');

$config = Config::load(dirname(__DIR__));
$appName = $config->getString('APP_NAME', 'SAK Academic Certificate Portal');
$allowedDomain = $config->allowedDomain();
$otpExpiryMinutes = $config->getInt('OTP_EXPIRY_MINUTES', 10);
$emailPattern = '^[a-zA-Z0-9._%+\-]+@' . str_replace('.', '\.', $allowedDomain) . '$';
$pageTitle = 'Claim Your Official Certificate — ' . $appName;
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
        Skip to main content
    </a>

    <!-- Institutional Top Accent Rule -->
    <div class="h-1 w-full bg-gradient-to-r from-[#1E3A5F] via-[#A16207] to-[#1E3A5F]" aria-hidden="true"></div>

    <!-- Header -->
    <header class="bg-white border-b border-slate-200 sticky top-0 z-30">
        <div class="max-w-6xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="flex flex-wrap items-center justify-between gap-3 py-3.5">
                <a href="index.php" class="flex items-center gap-3 group cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-navy focus-visible:ring-offset-2 rounded-md">
                    <!-- Institutional Crest SVG -->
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
                            Office of the Registrar &amp; Academic Credentials
                        </p>
                    </div>
                </a>

                <nav aria-label="Primary navigation" class="flex items-center gap-2">
                    <a href="verify.php" class="inline-flex items-center gap-2 min-h-[44px] px-3.5 py-2 rounded-md text-sm font-medium text-slate-700 hover:text-navy hover:bg-navy-soft border border-slate-200 transition-colors duration-200 cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-navy focus-visible:ring-offset-2">
                        <svg class="w-4 h-4 text-verified shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path d="M9 12l2 2 4-4" />
                            <path d="M12 3l7 4v5c0 5-3.5 8.5-7 9-3.5-.5-7-4-7-9V7l7-4z" />
                        </svg>
                        <span>Verify Certificate</span>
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
        <div class="max-w-5xl mx-auto">
            <!-- Institutional Intro Banner -->
            <div class="mb-8 pb-6 border-b border-slate-200">
                <div class="inline-flex items-center gap-2 px-3 py-1 rounded-full bg-navy-soft text-navy text-xs font-semibold tracking-wide uppercase mb-3">
                    <svg class="w-3.5 h-3.5 text-gold shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <circle cx="12" cy="8" r="5" />
                        <path d="M8.5 13.5L7 22l5-2.5L17 22l-1.5-8.5" />
                    </svg>
                    <span>Official Student Self-Service Portal</span>
                </div>
                <h1 class="font-serif text-3xl sm:text-4xl font-bold text-slate-900 tracking-tight">
                    Claim Your Verified Academic Certificate
                </h1>
                <p class="mt-2 text-base text-slate-600 max-w-2xl leading-relaxed">
                    Authenticate with your institutional <span class="font-mono font-medium text-navy">@<?= Validator::escape($allowedDomain) ?></span> email address to receive a one-time security code and download your signed, QR-verifiable PDF credential.
                </p>
            </div>

            <!-- 12-Column Swiss Modernism Grid -->
            <div class="grid grid-cols-1 lg:grid-cols-12 gap-8 items-start">
                <!-- Left Column: Stepper + Interactive Claim Card (8 cols) -->
                <div class="lg:col-span-8 space-y-6">
                    <!-- Visual 3-Step Stepper -->
                    <nav aria-label="Certificate claim progress" class="bg-white border border-slate-200 rounded-xl p-4 sm:p-5 shadow-sm">
                        <ol class="grid grid-cols-1 sm:grid-cols-3 gap-3 sm:gap-4">
                            <li id="stepper-item-1" data-step="1" aria-current="step" class="flex items-center gap-3 p-2.5 rounded-lg border border-navy/30 bg-navy-soft/60 transition-colors duration-200">
                                <span id="stepper-badge-1" class="flex items-center justify-center w-8 h-8 rounded-full bg-navy text-white text-sm font-semibold shrink-0 tabular-nums">1</span>
                                <div class="min-w-0">
                                    <p class="text-xs font-semibold uppercase tracking-wider text-navy">Step 1</p>
                                    <p class="text-sm font-semibold text-slate-900 truncate">Institutional Email</p>
                                </div>
                            </li>
                            <li id="stepper-item-2" data-step="2" class="flex items-center gap-3 p-2.5 rounded-lg border border-slate-200 bg-slate-50/70 transition-colors duration-200">
                                <span id="stepper-badge-2" class="flex items-center justify-center w-8 h-8 rounded-full bg-slate-200 text-slate-700 text-sm font-semibold shrink-0 tabular-nums">2</span>
                                <div class="min-w-0">
                                    <p class="text-xs font-semibold uppercase tracking-wider text-slate-500">Step 2</p>
                                    <p class="text-sm font-semibold text-slate-700 truncate">6-Digit OTP</p>
                                </div>
                            </li>
                            <li id="stepper-item-3" data-step="3" class="flex items-center gap-3 p-2.5 rounded-lg border border-slate-200 bg-slate-50/70 transition-colors duration-200">
                                <span id="stepper-badge-3" class="flex items-center justify-center w-8 h-8 rounded-full bg-slate-200 text-slate-700 text-sm font-semibold shrink-0 tabular-nums">3</span>
                                <div class="min-w-0">
                                    <p class="text-xs font-semibold uppercase tracking-wider text-slate-500">Step 3</p>
                                    <p class="text-sm font-semibold text-slate-700 truncate">Download Certificate</p>
                                </div>
                            </li>
                        </ol>
                    </nav>

                    <!-- Global Live Region Banner (for announcements / errors) -->
                    <div id="global-alert" role="alert" aria-live="polite" class="hidden rounded-xl border p-4 text-sm font-medium"></div>

                    <!-- STEP 1 PANEL: Institutional Email -->
                    <section id="panel-step-1" aria-labelledby="heading-step-1" class="bg-white border border-slate-200 rounded-xl p-6 sm:p-8 shadow-sm">
                        <div class="mb-6">
                            <h2 id="heading-step-1" class="font-serif text-2xl font-bold text-slate-900">
                                Verify Your Institutional Email
                            </h2>
                            <p class="mt-1 text-sm text-slate-600">
                                Only registered <strong class="font-semibold text-slate-900">@<?= Validator::escape($allowedDomain) ?></strong> accounts listed in the official registrar roster can request an OTP.
                            </p>
                        </div>

                        <form id="form-request-otp" novalidate class="space-y-5">
                            <div>
                                <label for="student-email" class="block text-sm font-semibold text-slate-800 mb-1.5">
                                    Institutional Email Address <span class="text-red-700" aria-hidden="true">*</span>
                                </label>
                                <div class="relative">
                                    <span class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3.5 text-slate-500">
                                        <svg class="w-5 h-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                            <rect x="2" y="4" width="20" height="16" rx="2" />
                                            <path d="M22 6l-10 7L2 6" />
                                        </svg>
                                    </span>
                                    <input
                                        id="student-email"
                                        name="email"
                                        type="email"
                                        required
                                        autocomplete="email"
                                        inputmode="email"
                                        pattern="<?= Validator::escape($emailPattern) ?>"
                                        placeholder="juan.delacruz@<?= Validator::escape($allowedDomain) ?>"
                                        aria-describedby="email-hint email-error"
                                        class="w-full min-h-[46px] pl-11 pr-4 py-2.5 rounded-lg border border-slate-300 bg-white text-slate-900 placeholder:text-slate-400 text-base transition-colors duration-150 focus:outline-none focus:border-navy focus:ring-2 focus:ring-navy/25"
                                    >
                                </div>
                                <p id="email-hint" class="mt-1.5 text-xs text-slate-600">
                                    Personal providers (such as <span class="font-mono">@gmail.com</span> or <span class="font-mono">@yahoo.com</span>) are automatically blocked.
                                </p>
                                <p id="email-error" role="alert" class="hidden mt-2 text-sm font-medium text-red-700 flex items-start gap-1.5"></p>
                            </div>

                            <div class="pt-1">
                                <button
                                    id="btn-request-otp"
                                    type="submit"
                                    class="w-full sm:w-auto inline-flex items-center justify-center gap-2 min-h-[46px] px-6 py-2.5 rounded-lg bg-navy hover:bg-navy-dark text-white font-semibold text-sm shadow-sm transition-colors duration-200 cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-navy focus-visible:ring-offset-2 disabled:opacity-60 disabled:cursor-not-allowed"
                                >
                                    <svg id="spinner-step-1" class="hidden w-4 h-4 animate-spin" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                                        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                        <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v4a4 4 0 00-4 4H4z"></path>
                                    </svg>
                                    <span id="btn-request-otp-label">Send 6-Digit Verification Code</span>
                                    <svg class="w-4 h-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                        <path d="M5 12h14" />
                                        <path d="M13 5l7 7-7 7" />
                                    </svg>
                                </button>
                            </div>
                        </form>
                    </section>

                    <!-- STEP 2 PANEL: 6-Digit OTP Verification -->
                    <section id="panel-step-2" aria-labelledby="heading-step-2" class="hidden bg-white border border-slate-200 rounded-xl p-6 sm:p-8 shadow-sm">
                        <div class="flex flex-wrap items-start justify-between gap-3 mb-6">
                            <div>
                                <h2 id="heading-step-2" class="font-serif text-2xl font-bold text-slate-900">
                                    Enter 6-Digit Security Code
                                </h2>
                                <p class="mt-1 text-sm text-slate-600">
                                    We dispatched a one-time code to
                                    <span id="otp-target-email" class="font-mono font-semibold text-navy break-all"></span>.
                                    Expires in <span id="otp-expiry-display" class="font-semibold text-slate-900 tabular-nums"><?= (int) $otpExpiryMinutes ?></span> minutes.
                                </p>
                            </div>
                            <button
                                id="btn-back-step-1"
                                type="button"
                                class="inline-flex items-center gap-1.5 min-h-[44px] px-3 py-2 rounded-lg text-sm font-medium text-slate-700 hover:text-navy hover:bg-slate-100 border border-slate-200 transition-colors duration-200 cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-navy focus-visible:ring-offset-2"
                            >
                                <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                    <path d="M19 12H5" />
                                    <path d="M11 19l-7-7 7-7" />
                                </svg>
                                <span>Change Email</span>
                            </button>
                        </div>

                        <form id="form-verify-otp" novalidate class="space-y-5">
                            <div>
                                <label for="otp-code" class="block text-sm font-semibold text-slate-800 mb-1.5">
                                    One-Time Verification Code (6 Digits) <span class="text-red-700" aria-hidden="true">*</span>
                                </label>
                                <input
                                    id="otp-code"
                                    name="otp"
                                    type="text"
                                    required
                                    inputmode="numeric"
                                    autocomplete="one-time-code"
                                    pattern="^[0-9]{6}$"
                                    maxlength="6"
                                    placeholder="000000"
                                    aria-describedby="otp-hint otp-error"
                                    class="w-full sm:max-w-xs min-h-[52px] px-4 py-2.5 rounded-lg border border-slate-300 bg-white font-mono text-2xl tracking-[0.4em] text-center text-slate-900 placeholder:text-slate-300 transition-colors duration-150 focus:outline-none focus:border-navy focus:ring-2 focus:ring-navy/25"
                                >
                                <p id="otp-hint" class="mt-1.5 text-xs text-slate-600">
                                    Check your inbox or institutional spam folder for a message from the SAK Certificates Office.
                                </p>
                                <p id="otp-error" role="alert" class="hidden mt-2 text-sm font-medium text-red-700"></p>
                            </div>

                            <div class="rounded-lg border border-slate-200 bg-slate-50 px-4 py-3">
                                <label for="send-email-copy" class="flex items-start gap-3 cursor-pointer">
                                    <input
                                        id="send-email-copy"
                                        name="send_email"
                                        type="checkbox"
                                        class="mt-1 h-4 w-4 rounded border-slate-300 text-navy cursor-pointer focus:ring-2 focus:ring-navy focus:ring-offset-1"
                                    >
                                    <span class="text-sm text-slate-700 leading-snug">
                                        <span class="font-semibold text-slate-900 block">Also email a PDF copy to my @<?= Validator::escape($allowedDomain) ?> inbox</span>
                                        <span class="text-xs text-slate-600">Recommended for permanent archival in your institutional mailbox.</span>
                                    </span>
                                </label>
                            </div>

                            <div class="flex flex-wrap items-center gap-3 pt-1">
                                <button
                                    id="btn-verify-otp"
                                    type="submit"
                                    class="inline-flex items-center justify-center gap-2 min-h-[46px] px-6 py-2.5 rounded-lg bg-navy hover:bg-navy-dark text-white font-semibold text-sm shadow-sm transition-colors duration-200 cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-navy focus-visible:ring-offset-2 disabled:opacity-60 disabled:cursor-not-allowed"
                                >
                                    <svg id="spinner-step-2" class="hidden w-4 h-4 animate-spin" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                                        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                        <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v4a4 4 0 00-4 4H4z"></path>
                                    </svg>
                                    <span id="btn-verify-otp-label">Verify &amp; Unlock Certificate</span>
                                </button>

                                <button
                                    id="btn-resend-otp"
                                    type="button"
                                    disabled
                                    class="inline-flex items-center justify-center gap-1.5 min-h-[46px] px-4 py-2.5 rounded-lg border border-slate-300 bg-white text-slate-700 hover:bg-slate-50 text-sm font-medium transition-colors duration-200 cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-navy focus-visible:ring-offset-2 disabled:opacity-50 disabled:cursor-not-allowed tabular-nums"
                                >
                                    Resend code in 60s
                                </button>
                            </div>
                        </form>
                    </section>

                    <!-- STEP 3 PANEL: Certificate Unlocked & Download -->
                    <section id="panel-step-3" aria-labelledby="heading-step-3" class="hidden bg-white border border-emerald-200 rounded-xl overflow-hidden shadow-sm">
                        <div class="bg-verified-soft border-b border-emerald-200 px-6 py-4 flex flex-wrap items-center justify-between gap-3">
                            <div class="flex items-center gap-2.5">
                                <span class="flex items-center justify-center w-8 h-8 rounded-full bg-verified text-white shrink-0">
                                    <svg class="w-5 h-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.25" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                        <path d="M20 6L9 17l-5-5" />
                                    </svg>
                                </span>
                                <div>
                                    <h2 id="heading-step-3" class="font-serif text-xl font-bold text-slate-900 leading-tight">
                                        Identity Verified — Certificate Ready
                                    </h2>
                                    <p class="text-xs font-medium text-emerald-800">
                                        Signed institutional PDF generated with embedded verification QR code
                                    </p>
                                </div>
                            </div>
                            <span id="cert-code-badge" class="inline-flex items-center px-3 py-1 rounded-md bg-white border border-emerald-300 font-mono text-xs font-semibold text-navy"></span>
                        </div>

                        <div class="p-6 sm:p-8 space-y-6">
                            <!-- Recipient Summary Card -->
                            <dl class="grid grid-cols-1 sm:grid-cols-2 gap-4 p-4 sm:p-5 rounded-lg bg-slate-50 border border-slate-200">
                                <div class="sm:col-span-2">
                                    <dt class="text-xs font-semibold uppercase tracking-wider text-slate-500">Recipient Full Name</dt>
                                    <dd id="cert-recipient-name" class="mt-1 font-serif text-2xl font-bold text-slate-900"></dd>
                                </div>
                                <div class="sm:col-span-2">
                                    <dt class="text-xs font-semibold uppercase tracking-wider text-slate-500">Award / Credential Title</dt>
                                    <dd id="cert-award-title" class="mt-1 text-base font-semibold text-navy"></dd>
                                </div>
                                <div>
                                    <dt class="text-xs font-semibold uppercase tracking-wider text-slate-500">Issue / Event Date</dt>
                                    <dd id="cert-event-date" class="mt-1 text-sm font-medium text-slate-800"></dd>
                                </div>
                                <div>
                                    <dt class="text-xs font-semibold uppercase tracking-wider text-slate-500">Institutional Account</dt>
                                    <dd id="cert-recipient-email" class="mt-1 font-mono text-sm text-slate-800 break-all"></dd>
                                </div>
                            </dl>

                            <!-- Email Copy Status Notification -->
                            <div id="email-copy-feedback" role="status" aria-live="polite" class="hidden rounded-lg border px-4 py-3 text-sm font-medium"></div>

                            <!-- Primary & Secondary Actions -->
                            <div class="flex flex-col sm:flex-row flex-wrap items-stretch sm:items-center gap-3">
                                <a
                                    id="btn-download-pdf"
                                    href="#"
                                    class="inline-flex items-center justify-center gap-2 min-h-[48px] px-6 py-3 rounded-lg bg-navy hover:bg-navy-dark text-white font-semibold text-sm shadow-sm transition-colors duration-200 cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-navy focus-visible:ring-offset-2"
                                >
                                    <svg class="w-5 h-5 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                        <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4" />
                                        <polyline points="7 10 12 15 17 10" />
                                        <line x1="12" y1="15" x2="12" y2="3" />
                                    </svg>
                                    <span>Download Official PDF</span>
                                </a>

                                <button
                                    id="btn-email-copy"
                                    type="button"
                                    class="inline-flex items-center justify-center gap-2 min-h-[48px] px-5 py-3 rounded-lg border border-gold text-gold hover:bg-gold hover:text-white font-semibold text-sm transition-colors duration-200 cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-gold focus-visible:ring-offset-2 disabled:opacity-60 disabled:cursor-not-allowed"
                                >
                                    <svg id="spinner-email-copy" class="hidden w-4 h-4 animate-spin" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                                        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                        <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v4a4 4 0 00-4 4H4z"></path>
                                    </svg>
                                    <svg id="icon-email-copy" class="w-4 h-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                        <rect x="2" y="4" width="20" height="16" rx="2" />
                                        <path d="M22 6l-10 7L2 6" />
                                    </svg>
                                    <span id="btn-email-copy-label">Email Copy to Inbox</span>
                                </button>

                                <a
                                    id="btn-view-verify"
                                    href="verify.php"
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    class="inline-flex items-center justify-center gap-2 min-h-[48px] px-4 py-3 rounded-lg border border-slate-300 bg-white hover:bg-slate-50 text-slate-800 font-medium text-sm transition-colors duration-200 cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-navy focus-visible:ring-offset-2"
                                >
                                    <svg class="w-4 h-4 text-verified shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                        <path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6" />
                                        <polyline points="15 3 21 3 21 9" />
                                        <line x1="10" y1="14" x2="21" y2="3" />
                                    </svg>
                                    <span>View Public Verification Page</span>
                                </a>
                            </div>

                            <div class="pt-4 border-t border-slate-200 flex items-center justify-between gap-4 text-xs text-slate-600">
                                <span>Your secure download link is time-limited for institutional protection.</span>
                                <button id="btn-claim-another" type="button" class="text-navy hover:underline font-semibold cursor-pointer min-h-[44px] px-2 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-navy rounded">
                                    Start Over
                                </button>
                            </div>
                        </div>
                    </section>
                </div>

                <!-- Right Column: Security & Help Rail (4 cols) -->
                <aside aria-label="Portal security and guidance" class="lg:col-span-4 space-y-5">
                    <div class="bg-white border border-slate-200 rounded-xl p-5 shadow-sm">
                        <div class="flex items-center gap-2.5 mb-3">
                            <span class="flex items-center justify-center w-8 h-8 rounded-lg bg-navy-soft text-navy shrink-0">
                                <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                    <path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z" />
                                </svg>
                            </span>
                            <h2 class="font-serif text-lg font-bold text-slate-900">Institutional Safeguards</h2>
                        </div>
                        <ul class="space-y-3 text-sm text-slate-600 leading-relaxed">
                            <li class="flex items-start gap-2.5">
                                <svg class="w-4 h-4 text-verified shrink-0 mt-0.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.25" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                    <polyline points="20 6 9 17 4 12" />
                                </svg>
                                <span><strong class="text-slate-900 font-semibold">Domain-Locked Access:</strong> Strictly restricted to verified <span class="font-mono text-xs text-navy">@<?= Validator::escape($allowedDomain) ?></span> accounts.</span>
                            </li>
                            <li class="flex items-start gap-2.5">
                                <svg class="w-4 h-4 text-verified shrink-0 mt-0.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.25" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                    <polyline points="20 6 9 17 4 12" />
                                </svg>
                                <span><strong class="text-slate-900 font-semibold">Single-Use OTP:</strong> Codes are hashed, expire after <?= (int) $otpExpiryMinutes ?> minutes, and invalidate immediately upon verification.</span>
                            </li>
                            <li class="flex items-start gap-2.5">
                                <svg class="w-4 h-4 text-verified shrink-0 mt-0.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.25" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                    <polyline points="20 6 9 17 4 12" />
                                </svg>
                                <span><strong class="text-slate-900 font-semibold">QR Authenticity Seal:</strong> Every PDF carries a unique verification code and scannable QR seal for employers and registrars.</span>
                            </li>
                        </ul>
                    </div>

                    <div class="bg-navy text-white rounded-xl p-5 shadow-sm">
                        <h2 class="font-serif text-lg font-bold">Need to Verify a Credential?</h2>
                        <p class="mt-1.5 text-sm text-slate-200 leading-relaxed">
                            Third-party verifiers and employers can authenticate any SAK certificate code directly without signing in.
                        </p>
                        <a href="verify.php" class="mt-4 inline-flex items-center justify-center gap-2 min-h-[44px] w-full px-4 py-2.5 rounded-lg bg-white text-navy hover:bg-navy-soft font-semibold text-sm transition-colors duration-200 cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-white focus-visible:ring-offset-2 focus-visible:ring-offset-navy">
                            <span>Open Verification Registry</span>
                            <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <path d="M5 12h14" />
                                <path d="M13 5l7 7-7 7" />
                            </svg>
                        </a>
                    </div>
                </aside>
            </div>
        </div>
    </main>

    <!-- Footer -->
    <footer class="bg-white border-t border-slate-200 mt-auto">
        <div class="max-w-6xl mx-auto px-4 sm:px-6 lg:px-8 py-5 flex flex-col sm:flex-row items-center justify-between gap-3 text-xs text-slate-600">
            <p>&copy; <?= date('Y') ?> <?= Validator::escape($appName) ?>. Official Institutional Credential Distribution System.</p>
            <div class="flex items-center gap-4">
                <a href="verify.php" class="hover:text-navy underline-offset-4 hover:underline cursor-pointer">Public Verification</a>
                <span aria-hidden="true" class="text-slate-300">|</span>
                <a href="admin/login.php" class="hover:text-navy underline-offset-4 hover:underline cursor-pointer">Registrar Admin</a>
            </div>
        </div>
    </footer>

    <script>
        (() => {
            const ALLOWED_DOMAIN = <?= json_encode($allowedDomain, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) ?>;
            const EMAIL_REGEX = new RegExp('^[a-zA-Z0-9._%+\\-]+@' + ALLOWED_DOMAIN.replace(/\./g, '\\.') + '$', 'i');

            const state = {
                step: 1,
                email: '',
                downloadToken: '',
                resendTimerId: null,
                resendSecondsLeft: 0
            };

            const els = {
                globalAlert: document.getElementById('global-alert'),
                panel1: document.getElementById('panel-step-1'),
                panel2: document.getElementById('panel-step-2'),
                panel3: document.getElementById('panel-step-3'),
                formRequestOtp: document.getElementById('form-request-otp'),
                emailInput: document.getElementById('student-email'),
                emailError: document.getElementById('email-error'),
                btnRequestOtp: document.getElementById('btn-request-otp'),
                btnRequestOtpLabel: document.getElementById('btn-request-otp-label'),
                spinnerStep1: document.getElementById('spinner-step-1'),
                formVerifyOtp: document.getElementById('form-verify-otp'),
                otpTargetEmail: document.getElementById('otp-target-email'),
                otpExpiryDisplay: document.getElementById('otp-expiry-display'),
                otpInput: document.getElementById('otp-code'),
                otpError: document.getElementById('otp-error'),
                sendEmailCopyCheckbox: document.getElementById('send-email-copy'),
                btnVerifyOtp: document.getElementById('btn-verify-otp'),
                btnVerifyOtpLabel: document.getElementById('btn-verify-otp-label'),
                spinnerStep2: document.getElementById('spinner-step-2'),
                btnBackStep1: document.getElementById('btn-back-step-1'),
                btnResendOtp: document.getElementById('btn-resend-otp'),
                certCodeBadge: document.getElementById('cert-code-badge'),
                certRecipientName: document.getElementById('cert-recipient-name'),
                certAwardTitle: document.getElementById('cert-award-title'),
                certEventDate: document.getElementById('cert-event-date'),
                certRecipientEmail: document.getElementById('cert-recipient-email'),
                emailCopyFeedback: document.getElementById('email-copy-feedback'),
                btnDownloadPdf: document.getElementById('btn-download-pdf'),
                btnEmailCopy: document.getElementById('btn-email-copy'),
                btnEmailCopyLabel: document.getElementById('btn-email-copy-label'),
                spinnerEmailCopy: document.getElementById('spinner-email-copy'),
                iconEmailCopy: document.getElementById('icon-email-copy'),
                btnViewVerify: document.getElementById('btn-view-verify'),
                btnClaimAnother: document.getElementById('btn-claim-another')
            };

            function showAlert(message, type = 'info') {
                const styles = {
                    info: 'bg-navy-soft border-navy/25 text-navy',
                    success: 'bg-verified-soft border-emerald-300 text-emerald-900',
                    error: 'bg-red-50 border-red-300 text-red-900',
                    warning: 'bg-amber-50 border-amber-300 text-amber-900'
                };
                els.globalAlert.className = 'rounded-xl border p-4 text-sm font-medium ' + (styles[type] || styles.info);
                els.globalAlert.textContent = message;
                els.globalAlert.classList.remove('hidden');
            }

            function hideAlert() {
                els.globalAlert.classList.add('hidden');
                els.globalAlert.textContent = '';
            }

            function showFieldError(el, inputEl, message) {
                el.textContent = message;
                el.classList.remove('hidden');
                inputEl.setAttribute('aria-invalid', 'true');
                inputEl.classList.add('border-red-600', 'focus:border-red-600', 'focus:ring-red-600/20');
                inputEl.classList.remove('border-slate-300');
            }

            function clearFieldError(el, inputEl) {
                el.textContent = '';
                el.classList.add('hidden');
                inputEl.removeAttribute('aria-invalid');
                inputEl.classList.remove('border-red-600', 'focus:border-red-600', 'focus:ring-red-600/20');
                inputEl.classList.add('border-slate-300');
            }

            function validateEmailClient(rawValue) {
                const trimmed = rawValue.trim().toLowerCase();
                if (!trimmed) {
                    return { valid: false, message: 'Please enter your institutional @' + ALLOWED_DOMAIN + ' email address.' };
                }
                const atIndex = trimmed.indexOf('@');
                if (atIndex === -1 || trimmed.indexOf('@', atIndex + 1) !== -1) {
                    return { valid: false, message: 'Enter a valid email address ending in @' + ALLOWED_DOMAIN + '.' };
                }
                const domain = trimmed.slice(atIndex + 1);
                if (domain !== ALLOWED_DOMAIN.toLowerCase()) {
                    return {
                        valid: false,
                        message: 'External domain "@' + domain + '" is not permitted. Please use your official @' + ALLOWED_DOMAIN + ' institutional email.'
                    };
                }
                if (!EMAIL_REGEX.test(trimmed)) {
                    return { valid: false, message: 'Email address format is invalid. Use your official @' + ALLOWED_DOMAIN + ' address.' };
                }
                return { valid: true, email: trimmed };
            }

            function maskEmail(email) {
                const parts = email.split('@');
                if (parts.length !== 2) return email;
                const local = parts[0];
                const maskedLocal = local.length <= 3
                    ? local.charAt(0) + '***'
                    : local.slice(0, 2) + '***' + local.slice(-1);
                return maskedLocal + '@' + parts[1];
            }

            function formatEventDate(isoDate) {
                if (!isoDate) return '—';
                const parsed = new Date(isoDate + 'T00:00:00');
                if (Number.isNaN(parsed.getTime())) return isoDate;
                return parsed.toLocaleDateString('en-US', { year: 'numeric', month: 'long', day: 'numeric' });
            }

            function updateStepper(activeStep) {
                state.step = activeStep;
                for (let i = 1; i <= 3; i++) {
                    const item = document.getElementById('stepper-item-' + i);
                    const badge = document.getElementById('stepper-badge-' + i);
                    const stepLabel = item.querySelector('p:first-child');
                    const titleLabel = item.querySelector('p:last-child');

                    item.removeAttribute('aria-current');
                    if (i < activeStep) {
                        item.className = 'flex items-center gap-3 p-2.5 rounded-lg border border-emerald-200 bg-verified-soft/70 transition-colors duration-200';
                        badge.className = 'flex items-center justify-center w-8 h-8 rounded-full bg-verified text-white text-sm font-semibold shrink-0';
                        badge.innerHTML = '<svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="20 6 9 17 4 12"/></svg>';
                        stepLabel.className = 'text-xs font-semibold uppercase tracking-wider text-emerald-800';
                        titleLabel.className = 'text-sm font-semibold text-slate-900 truncate';
                    } else if (i === activeStep) {
                        item.setAttribute('aria-current', 'step');
                        item.className = 'flex items-center gap-3 p-2.5 rounded-lg border border-navy/30 bg-navy-soft/60 transition-colors duration-200';
                        badge.className = 'flex items-center justify-center w-8 h-8 rounded-full bg-navy text-white text-sm font-semibold shrink-0 tabular-nums';
                        badge.textContent = String(i);
                        stepLabel.className = 'text-xs font-semibold uppercase tracking-wider text-navy';
                        titleLabel.className = 'text-sm font-semibold text-slate-900 truncate';
                    } else {
                        item.className = 'flex items-center gap-3 p-2.5 rounded-lg border border-slate-200 bg-slate-50/70 transition-colors duration-200';
                        badge.className = 'flex items-center justify-center w-8 h-8 rounded-full bg-slate-200 text-slate-700 text-sm font-semibold shrink-0 tabular-nums';
                        badge.textContent = String(i);
                        stepLabel.className = 'text-xs font-semibold uppercase tracking-wider text-slate-500';
                        titleLabel.className = 'text-sm font-semibold text-slate-700 truncate';
                    }
                }

                els.panel1.classList.toggle('hidden', activeStep !== 1);
                els.panel2.classList.toggle('hidden', activeStep !== 2);
                els.panel3.classList.toggle('hidden', activeStep !== 3);
            }

            function startResendCooldown(seconds = 60) {
                if (state.resendTimerId) {
                    clearInterval(state.resendTimerId);
                }
                state.resendSecondsLeft = seconds;
                els.btnResendOtp.disabled = true;
                els.btnResendOtp.textContent = 'Resend code in ' + state.resendSecondsLeft + 's';

                state.resendTimerId = setInterval(() => {
                    state.resendSecondsLeft -= 1;
                    if (state.resendSecondsLeft <= 0) {
                        clearInterval(state.resendTimerId);
                        state.resendTimerId = null;
                        els.btnResendOtp.disabled = false;
                        els.btnResendOtp.textContent = 'Resend OTP Code';
                    } else {
                        els.btnResendOtp.textContent = 'Resend code in ' + state.resendSecondsLeft + 's';
                    }
                }, 1000);
            }

            async function requestOtpForEmail(email, isResend = false) {
                hideAlert();
                clearFieldError(els.emailError, els.emailInput);

                if (isResend) {
                    els.btnResendOtp.disabled = true;
                    els.btnResendOtp.textContent = 'Sending...';
                } else {
                    els.btnRequestOtp.disabled = true;
                    els.spinnerStep1.classList.remove('hidden');
                    els.btnRequestOtpLabel.textContent = 'Sending Verification Code...';
                }

                try {
                    const response = await fetch('api/request-otp.php', {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'Accept': 'application/json'
                        },
                        body: JSON.stringify({ email })
                    });

                    let payload = null;
                    try {
                        payload = await response.json();
                    } catch (_) {
                        throw new Error('Unexpected response from the verification server. Please try again.');
                    }

                    if (!response.ok || !payload || !payload.success) {
                        const errMsg = (payload && payload.message) ? payload.message : 'Unable to issue verification code.';
                        if (isResend) {
                            showAlert(errMsg, 'error');
                            els.btnResendOtp.disabled = false;
                            els.btnResendOtp.textContent = 'Resend OTP Code';
                        } else {
                            showFieldError(els.emailError, els.emailInput, errMsg);
                            els.emailInput.focus();
                        }
                        return;
                    }

                    state.email = (payload.data && payload.data.email) ? payload.data.email : email;
                    const expMins = (payload.data && payload.data.expires_in_minutes) ? payload.data.expires_in_minutes : <?= (int) $otpExpiryMinutes ?>;

                    els.otpTargetEmail.textContent = maskEmail(state.email) + ' (' + state.email + ')';
                    els.otpExpiryDisplay.textContent = String(expMins);
                    els.otpInput.value = '';
                    clearFieldError(els.otpError, els.otpInput);

                    updateStepper(2);
                    startResendCooldown(60);
                    showAlert(payload.message || 'A 6-digit verification code has been sent to your institutional inbox.', 'success');
                    els.otpInput.focus();
                } catch (err) {
                    const msg = err instanceof Error ? err.message : 'Network error while contacting the portal server.';
                    if (isResend) {
                        showAlert(msg, 'error');
                        els.btnResendOtp.disabled = false;
                        els.btnResendOtp.textContent = 'Resend OTP Code';
                    } else {
                        showAlert(msg, 'error');
                    }
                } finally {
                    if (!isResend) {
                        els.btnRequestOtp.disabled = false;
                        els.spinnerStep1.classList.add('hidden');
                        els.btnRequestOtpLabel.textContent = 'Send 6-Digit Verification Code';
                    }
                }
            }

            // Live inline email validation as user types (once they type '@')
            els.emailInput.addEventListener('input', () => {
                const val = els.emailInput.value.trim();
                if (!val) {
                    clearFieldError(els.emailError, els.emailInput);
                    return;
                }
                const atPos = val.indexOf('@');
                if (atPos !== -1) {
                    const domainPart = val.slice(atPos + 1).toLowerCase();
                    if (domainPart.length > 0 && !ALLOWED_DOMAIN.toLowerCase().startsWith(domainPart)) {
                        showFieldError(
                            els.emailError,
                            els.emailInput,
                            'External domain "@' + domainPart + '" is not accepted. Only @' + ALLOWED_DOMAIN + ' institutional emails are allowed.'
                        );
                        return;
                    }
                }
                clearFieldError(els.emailError, els.emailInput);
            });

            // Step 1 Submit
            els.formRequestOtp.addEventListener('submit', (event) => {
                event.preventDefault();
                const check = validateEmailClient(els.emailInput.value);
                if (!check.valid) {
                    showFieldError(els.emailError, els.emailInput, check.message);
                    els.emailInput.focus();
                    return;
                }
                requestOtpForEmail(check.email, false);
            });

            // Enforce numeric-only entry for OTP field
            els.otpInput.addEventListener('input', () => {
                const cleaned = els.otpInput.value.replace(/\D/g, '').slice(0, 6);
                if (els.otpInput.value !== cleaned) {
                    els.otpInput.value = cleaned;
                }
                clearFieldError(els.otpError, els.otpInput);
            });

            // Back to Step 1
            els.btnBackStep1.addEventListener('click', () => {
                hideAlert();
                if (state.resendTimerId) {
                    clearInterval(state.resendTimerId);
                    state.resendTimerId = null;
                }
                updateStepper(1);
                els.emailInput.focus();
            });

            // Resend OTP
            els.btnResendOtp.addEventListener('click', () => {
                if (!state.email) return;
                requestOtpForEmail(state.email, true);
            });

            // Step 2 Submit: Verify OTP
            els.formVerifyOtp.addEventListener('submit', async (event) => {
                event.preventDefault();
                hideAlert();
                clearFieldError(els.otpError, els.otpInput);

                const otp = els.otpInput.value.trim();
                if (!/^\d{6}$/.test(otp)) {
                    showFieldError(els.otpError, els.otpInput, 'Please enter the exact 6-digit numeric code sent to your email.');
                    els.otpInput.focus();
                    return;
                }

                els.btnVerifyOtp.disabled = true;
                els.spinnerStep2.classList.remove('hidden');
                els.btnVerifyOtpLabel.textContent = 'Verifying Code...';

                try {
                    const response = await fetch('api/verify-otp.php', {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'Accept': 'application/json'
                        },
                        body: JSON.stringify({
                            email: state.email,
                            otp: otp,
                            send_email: els.sendEmailCopyCheckbox.checked
                        })
                    });

                    let payload = null;
                    try {
                        payload = await response.json();
                    } catch (_) {
                        throw new Error('Unexpected response from the verification server.');
                    }

                    if (!response.ok || !payload || !payload.success || !payload.data) {
                        let msg = (payload && payload.message) ? payload.message : 'Invalid or expired verification code.';
                        if (payload && payload.data && typeof payload.data.remaining_attempts === 'number' && !/attempt/i.test(msg)) {
                            msg += ' (' + payload.data.remaining_attempts + ' attempt' + (payload.data.remaining_attempts === 1 ? '' : 's') + ' remaining)';
                        }
                        showFieldError(els.otpError, els.otpInput, msg);
                        els.otpInput.focus();
                        return;
                    }

                    const data = payload.data;
                    const recipient = data.recipient || {};
                    state.downloadToken = data.download_token || '';

                    els.certCodeBadge.textContent = recipient.certificate_code || '';
                    els.certRecipientName.textContent = recipient.full_name || 'Verified Recipient';
                    els.certAwardTitle.textContent = recipient.award_title || '';
                    els.certEventDate.textContent = formatEventDate(recipient.event_date || '');
                    els.certRecipientEmail.textContent = recipient.email || state.email;

                    els.btnDownloadPdf.href = data.download_url || ('api/download.php?token=' + encodeURIComponent(state.downloadToken));
                    els.btnViewVerify.href = data.verify_url || ('verify.php?code=' + encodeURIComponent(recipient.certificate_code || ''));

                    if (data.emailed === true) {
                        els.emailCopyFeedback.className = 'rounded-lg border border-emerald-200 bg-verified-soft text-emerald-900 px-4 py-3 text-sm font-medium';
                        els.emailCopyFeedback.textContent = 'A copy of your certificate PDF has also been sent to ' + (recipient.email || state.email) + '.';
                        els.emailCopyFeedback.classList.remove('hidden');
                    } else if (data.email_error) {
                        els.emailCopyFeedback.className = 'rounded-lg border border-amber-300 bg-amber-50 text-amber-900 px-4 py-3 text-sm font-medium';
                        els.emailCopyFeedback.textContent = 'Your certificate is ready to download below, though email delivery encountered an issue: ' + data.email_error;
                        els.emailCopyFeedback.classList.remove('hidden');
                    } else {
                        els.emailCopyFeedback.classList.add('hidden');
                    }

                    if (state.resendTimerId) {
                        clearInterval(state.resendTimerId);
                        state.resendTimerId = null;
                    }

                    updateStepper(3);
                } catch (err) {
                    const msg = err instanceof Error ? err.message : 'Network error during verification.';
                    showAlert(msg, 'error');
                } finally {
                    els.btnVerifyOtp.disabled = false;
                    els.spinnerStep2.classList.add('hidden');
                    els.btnVerifyOtpLabel.textContent = 'Verify & Unlock Certificate';
                }
            });

            // Step 3: Email Copy Button
            els.btnEmailCopy.addEventListener('click', async () => {
                if (!state.downloadToken) return;

                els.btnEmailCopy.disabled = true;
                els.spinnerEmailCopy.classList.remove('hidden');
                els.iconEmailCopy.classList.add('hidden');
                els.btnEmailCopyLabel.textContent = 'Sending PDF to Inbox...';

                try {
                    const response = await fetch('api/verify-otp.php', {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'Accept': 'application/json'
                        },
                        body: JSON.stringify({
                            action: 'email_copy',
                            token: state.downloadToken
                        })
                    });

                    let payload = null;
                    try {
                        payload = await response.json();
                    } catch (_) {
                        throw new Error('Unexpected response while emailing certificate copy.');
                    }

                    if (!response.ok || !payload || !payload.success) {
                        els.emailCopyFeedback.className = 'rounded-lg border border-red-300 bg-red-50 text-red-900 px-4 py-3 text-sm font-medium';
                        els.emailCopyFeedback.textContent = (payload && payload.message) ? payload.message : 'Unable to send certificate copy.';
                        els.emailCopyFeedback.classList.remove('hidden');
                        return;
                    }

                    els.emailCopyFeedback.className = 'rounded-lg border border-emerald-200 bg-verified-soft text-emerald-900 px-4 py-3 text-sm font-medium';
                    els.emailCopyFeedback.textContent = payload.message || 'A copy of your certificate has been emailed to your institutional inbox.';
                    els.emailCopyFeedback.classList.remove('hidden');
                } catch (err) {
                    els.emailCopyFeedback.className = 'rounded-lg border border-red-300 bg-red-50 text-red-900 px-4 py-3 text-sm font-medium';
                    els.emailCopyFeedback.textContent = err instanceof Error ? err.message : 'Network error while emailing certificate copy.';
                    els.emailCopyFeedback.classList.remove('hidden');
                } finally {
                    els.btnEmailCopy.disabled = false;
                    els.spinnerEmailCopy.classList.add('hidden');
                    els.iconEmailCopy.classList.remove('hidden');
                    els.btnEmailCopyLabel.textContent = 'Email Copy to Inbox';
                }
            });

            // Start Over
            els.btnClaimAnother.addEventListener('click', () => {
                hideAlert();
                state.email = '';
                state.downloadToken = '';
                els.emailInput.value = '';
                els.otpInput.value = '';
                els.sendEmailCopyCheckbox.checked = false;
                els.emailCopyFeedback.classList.add('hidden');
                clearFieldError(els.emailError, els.emailInput);
                clearFieldError(els.otpError, els.otpInput);
                updateStepper(1);
                els.emailInput.focus();
            });
        })();
    </script>
</body>
</html>
