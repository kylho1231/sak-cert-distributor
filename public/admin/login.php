<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/vendor/autoload.php';

use App\Config;
use App\Database;
use App\Validator;

header('X-Frame-Options: SAMEORIGIN');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: strict-origin-when-cross-origin');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

$config = Config::load(dirname(__DIR__, 2));
$timezone = $config->getString('APP_TIMEZONE', 'Asia/Manila');
if ($timezone !== '') {
    @date_default_timezone_set($timezone);
}

Validator::startSecureSession();

$appName = $config->getString('APP_NAME', 'SAK Academic Certificate Portal');
$errorMessage = '';
$infoMessage = '';
$submittedUsername = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = isset($_POST['action']) && is_string($_POST['action']) ? trim($_POST['action']) : '';
    $isLogout = ($action === 'logout') || isset($_POST['logout']);
    $csrfInput = isset($_POST['csrf_token']) && is_string($_POST['csrf_token']) ? $_POST['csrf_token'] : null;

    if ($isLogout) {
        if (!Validator::verifyCsrfToken($csrfInput)) {
            $errorMessage = 'Security token verification failed. Please retry signing out from the dashboard.';
        } else {
            $activeUser = isset($_SESSION['admin_username']) && is_string($_SESSION['admin_username'])
                ? $_SESSION['admin_username']
                : 'admin';

            try {
                $pdo = Database::getConnection($config);
                Database::logAudit(
                    $pdo,
                    null,
                    'admin_logout',
                    'Administrator signed out (' . $activeUser . ')',
                    Validator::getClientIp()
                );
            } catch (\Throwable $e) {
                error_log('[admin/login.php] Logout audit log skipped: ' . $e->getMessage());
            }

            $_SESSION = [];
            if (ini_get('session.use_cookies')) {
                $params = session_get_cookie_params();
                setcookie(
                    session_name(),
                    '',
                    [
                        'expires'  => time() - 42000,
                        'path'     => $params['path'] ?? '/',
                        'domain'   => $params['domain'] ?? '',
                        'secure'   => (bool) ($params['secure'] ?? false),
                        'httponly' => (bool) ($params['httponly'] ?? true),
                        'samesite' => $params['samesite'] ?? 'Lax',
                    ]
                );
            }
            session_destroy();

            header('Location: login.php?logged_out=1');
            exit;
        }
    } else {
        // Handle login POST
        $submittedUsername = isset($_POST['username']) && is_string($_POST['username']) ? trim($_POST['username']) : '';
        $submittedPassword = isset($_POST['password']) && is_string($_POST['password']) ? $_POST['password'] : '';

        if (!Validator::verifyCsrfToken($csrfInput)) {
            $errorMessage = 'Your session security token expired. Please reload and sign in again.';
        } else {
            $expectedUsername = $config->getString('ADMIN_USERNAME', 'admin');
            $expectedHash = trim($config->getString('ADMIN_PASSWORD_HASH', ''));

            if ($expectedHash === '' || !str_starts_with($expectedHash, '$')) {
                $errorMessage = 'Administrator authentication is not configured yet. Set a valid bcrypt ADMIN_PASSWORD_HASH in your .env file.';
            } elseif ($submittedUsername === '' || $submittedPassword === '') {
                $errorMessage = 'Please enter both your administrator username and password.';
            } elseif (hash_equals($expectedUsername, $submittedUsername) && password_verify($submittedPassword, $expectedHash)) {
                session_regenerate_id(true);
                $_SESSION['admin_authenticated'] = true;
                $_SESSION['admin_username'] = $expectedUsername;
                $_SESSION['admin_login_at'] = time();

                try {
                    $pdo = Database::getConnection($config);
                    Database::logAudit(
                        $pdo,
                        null,
                        'admin_login',
                        'Administrator signed in (' . $expectedUsername . ')',
                        Validator::getClientIp()
                    );
                } catch (\Throwable $e) {
                    error_log('[admin/login.php] Login audit log skipped: ' . $e->getMessage());
                }

                header('Location: dashboard.php');
                exit;
            } else {
                $errorMessage = 'Invalid administrator username or password. Please verify your credentials.';
                try {
                    $pdo = Database::getConnection($config);
                    Database::logAudit(
                        $pdo,
                        null,
                        'admin_login_failed',
                        'Failed administrator sign-in attempt for username: ' . substr($submittedUsername, 0, 64),
                        Validator::getClientIp()
                    );
                } catch (\Throwable $e) {
                    error_log('[admin/login.php] Failed login audit log skipped: ' . $e->getMessage());
                }
            }
        }
    }
}

if (Validator::isAdminAuthenticated()) {
    header('Location: dashboard.php');
    exit;
}

if (isset($_GET['logged_out']) && $_GET['logged_out'] === '1') {
    $infoMessage = 'You have been securely signed out of the administrator console.';
}

$csrfToken = Validator::csrfToken();
$pageTitle = 'Registrar Admin Sign In — ' . $appName;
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
        Skip to sign in form
    </a>

    <!-- Institutional Top Accent Rule -->
    <div class="h-1 w-full bg-gradient-to-r from-[#1E3A5F] via-[#A16207] to-[#1E3A5F]" aria-hidden="true"></div>

    <!-- Header -->
    <header class="bg-white border-b border-slate-200">
        <div class="max-w-6xl mx-auto px-4 sm:px-6 lg:px-8 py-3.5 flex flex-wrap items-center justify-between gap-3">
            <a href="../index.php" class="flex items-center gap-3 group cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-navy focus-visible:ring-offset-2 rounded-md">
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
                        Registrar Administration Console
                    </p>
                </div>
            </a>

            <nav aria-label="Portal links" class="flex items-center gap-2">
                <a href="../index.php" class="inline-flex items-center gap-1.5 min-h-[44px] px-3.5 py-2 rounded-md text-sm font-medium text-slate-700 hover:text-navy hover:bg-navy-soft border border-slate-200 transition-colors duration-200 cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-navy">
                    <span>Student Portal</span>
                </a>
                <a href="../verify.php" class="inline-flex items-center gap-1.5 min-h-[44px] px-3.5 py-2 rounded-md text-sm font-medium text-slate-700 hover:text-navy hover:bg-navy-soft border border-slate-200 transition-colors duration-200 cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-navy">
                    <span>Verify Certificate</span>
                </a>
            </nav>
        </div>
    </header>

    <!-- Centered Auth Card -->
    <main id="main-content" class="flex-1 flex items-center justify-center py-10 px-4 sm:px-6 lg:px-8">
        <div class="w-full max-w-md space-y-6">
            <div class="bg-white border border-slate-200 rounded-xl shadow-sm overflow-hidden">
                <div class="bg-navy px-6 py-6 text-white">
                    <div class="flex items-center gap-3">
                        <span class="flex items-center justify-center w-10 h-10 rounded-lg bg-white/10 border border-white/15 shrink-0">
                            <svg class="w-5 h-5 text-amber-300" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <rect x="3" y="11" width="18" height="10" rx="2" />
                                <path d="M7 11V7a5 5 0 0 1 10 0v4" />
                            </svg>
                        </span>
                        <div>
                            <p class="text-xs font-semibold uppercase tracking-widest text-amber-200">Restricted Access</p>
                            <h1 class="font-serif text-2xl font-bold leading-tight">Administrator Sign In</h1>
                        </div>
                    </div>
                </div>

                <div class="p-6 sm:p-8 space-y-5">
                    <?php if ($infoMessage !== ''): ?>
                        <div role="status" class="rounded-lg border border-emerald-200 bg-verified-soft px-4 py-3 text-sm font-medium text-emerald-900 flex items-start gap-2.5">
                            <svg class="w-5 h-5 text-verified shrink-0 mt-0.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <path d="M22 11.08V12a10 10 0 1 1-5.93-9.14" />
                                <polyline points="22 4 12 14.01 9 11.01" />
                            </svg>
                            <span><?= Validator::escape($infoMessage) ?></span>
                        </div>
                    <?php endif; ?>

                    <?php if ($errorMessage !== ''): ?>
                        <div role="alert" class="rounded-lg border border-red-300 bg-red-50 px-4 py-3 text-sm font-medium text-red-900 flex items-start gap-2.5">
                            <svg class="w-5 h-5 text-red-700 shrink-0 mt-0.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <circle cx="12" cy="12" r="10" />
                                <line x1="12" y1="8" x2="12" y2="12" />
                                <line x1="12" y1="16" x2="12.01" y2="16" />
                            </svg>
                            <span><?= Validator::escape($errorMessage) ?></span>
                        </div>
                    <?php endif; ?>

                    <form method="POST" action="login.php" class="space-y-5">
                        <input type="hidden" name="csrf_token" value="<?= Validator::escape($csrfToken) ?>">
                        <input type="hidden" name="action" value="login">

                        <div>
                            <label for="admin-username" class="block text-sm font-semibold text-slate-800 mb-1.5">
                                Administrator Username
                            </label>
                            <input
                                id="admin-username"
                                name="username"
                                type="text"
                                required
                                autocomplete="username"
                                value="<?= Validator::escape($submittedUsername) ?>"
                                placeholder="admin"
                                class="w-full min-h-[46px] px-3.5 py-2.5 rounded-lg border border-slate-300 bg-white text-slate-900 placeholder:text-slate-400 text-base transition-colors duration-150 focus:outline-none focus:border-navy focus:ring-2 focus:ring-navy/25"
                            >
                        </div>

                        <div>
                            <label for="admin-password" class="block text-sm font-semibold text-slate-800 mb-1.5">
                                Password
                            </label>
                            <div class="relative">
                                <input
                                    id="admin-password"
                                    name="password"
                                    type="password"
                                    required
                                    autocomplete="current-password"
                                    placeholder="Enter administrator password"
                                    class="w-full min-h-[46px] pl-3.5 pr-12 py-2.5 rounded-lg border border-slate-300 bg-white text-slate-900 placeholder:text-slate-400 text-base transition-colors duration-150 focus:outline-none focus:border-navy focus:ring-2 focus:ring-navy/25"
                                >
                                <button
                                    id="btn-toggle-password"
                                    type="button"
                                    aria-label="Show password"
                                    aria-pressed="false"
                                    class="absolute inset-y-0 right-0 flex items-center justify-center w-11 text-slate-500 hover:text-navy transition-colors duration-150 cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-navy rounded-r-lg"
                                >
                                    <svg id="icon-eye-show" class="w-5 h-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                        <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z" />
                                        <circle cx="12" cy="12" r="3" />
                                    </svg>
                                    <svg id="icon-eye-hide" class="hidden w-5 h-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                        <path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94" />
                                        <path d="M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19" />
                                        <line x1="1" y1="1" x2="23" y2="23" />
                                    </svg>
                                </button>
                            </div>
                        </div>

                        <button
                            type="submit"
                            class="w-full inline-flex items-center justify-center gap-2 min-h-[48px] px-5 py-2.5 rounded-lg bg-navy hover:bg-navy-dark text-white font-semibold text-sm shadow-sm transition-colors duration-200 cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-navy focus-visible:ring-offset-2"
                        >
                            <span>Sign In to Dashboard</span>
                            <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <path d="M5 12h14" />
                                <path d="M13 5l7 7-7 7" />
                            </svg>
                        </button>
                    </form>
                </div>
            </div>

            <p class="text-center text-xs text-slate-600">
                All administrative sign-ins, bulk dispatches, and credential revocations are recorded in the institutional audit log.
            </p>
        </div>
    </main>

    <script>
        (() => {
            const btn = document.getElementById('btn-toggle-password');
            const input = document.getElementById('admin-password');
            const iconShow = document.getElementById('icon-eye-show');
            const iconHide = document.getElementById('icon-eye-hide');
            if (!btn || !input) return;

            btn.addEventListener('click', () => {
                const isPassword = input.type === 'password';
                input.type = isPassword ? 'text' : 'password';
                btn.setAttribute('aria-pressed', isPassword ? 'true' : 'false');
                btn.setAttribute('aria-label', isPassword ? 'Hide password' : 'Show password');
                iconShow.classList.toggle('hidden', isPassword);
                iconHide.classList.toggle('hidden', !isPassword);
            });
        })();
    </script>
</body>
</html>
