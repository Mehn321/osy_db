<?php
error_reporting(E_ALL);
ini_set('display_errors', 0);
require_once __DIR__ . '/../init.php';

// Prevent caching so back-button never shows stale login page
header('Cache-Control: no-store, no-cache, must-revalidate');
header('Pragma: no-cache');

// Bug 2 fix: check already-logged-in BEFORE processing POST
if ($user->isLoggedIn()) {
    header('Location: ' . (getPendingAttachmentDownloadUrl() ?? 'dashboard.php'));
    exit;
}

// Bug 1 fix: compute $basePath for standalone pages (not included via header.php)
$basePath = str_replace('\\', '/', dirname(dirname($_SERVER['SCRIPT_NAME'])));
$basePath = $basePath === '/' ? '' : $basePath;

$login_error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = $_POST['username'] ?? '';
    $password = $_POST['password'] ?? '';

    $result = $user->login($username, $password, ['youth'], false, !empty($_POST['remember_login']));

    if ($result['success']) {
        if (!empty($result['requires_contact_verification'])) {
            header('Location: verify-signup.php');
            exit;
        } elseif (!empty($result['requires_otp'])) {
            header('Location: verify-otp.php');
            exit;
        } else {
            header('Location: ' . (getPendingAttachmentDownloadUrl() ?? 'dashboard.php'));
            exit;
        }
    } else {
        $login_error = 'Wrong username or password.';
    }
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="icon" type="image/svg+xml" href="../assets/images/logo.svg">
    <title>Login - Youth Profiling System</title>
    <link rel="stylesheet" href="<?php echo (isset($basePath) ? $basePath : ""); ?>/assets/css/tailwind.min.css?v=1" />
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap"
        rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined:wght,FILL@100..700,0..1&display=swap"
        rel="stylesheet">
    <style>
        body {
            font-family: 'Inter', sans-serif;
        }

        .material-symbols-outlined {
            font-variation-settings: 'FILL' 0, 'wght' 400, 'GRAD' 0, 'opsz' 24;
        }

        .skeleton-pulse {
            background: linear-gradient(90deg, #e2e8f0 25%, #f1f5f9 50%, #e2e8f0 75%);
            background-size: 200% 100%;
            animation: skeleton-shimmer 1.4s ease-in-out infinite;
            display: block;
        }

        @keyframes skeleton-shimmer {
            0% {
                background-position: 200% 0
            }

            100% {
                background-position: -200% 0
            }
        }
    </style>
    <script defer src="../assets/js/async-actions.js"></script>
</head>

<body class="bg-slate-50 text-slate-900 min-h-screen flex flex-col">
    <div id="real-content-login" style="min-height:100vh" class="flex flex-col">
        <main class="flex-grow flex items-center justify-center px-6 py-12 relative overflow-hidden">
            <!-- Decorative Background -->
            <div class="absolute top-[-10%] left-[-10%] w-[40%] h-[40%] bg-blue-100 rounded-full blur-3xl opacity-50"></div>
            <div class="absolute bottom-[-10%] right-[-10%] w-[40%] h-[40%] bg-cyan-100 rounded-full blur-3xl opacity-50">
            </div>

            <div
                class="w-full max-w-[1100px] grid md:grid-cols-2 bg-white rounded-xl overflow-hidden shadow-2xl shadow-blue-200 border border-slate-200">
                <!-- Left Side: Branding -->
                <div class="hidden md:flex flex-col justify-between p-12 bg-gradient-to-br from-indigo-600 to-blue-800 relative overflow-hidden text-white">
                    <div class="absolute inset-0 opacity-20 bg-[url('data:image/svg+xml,<svg xmlns=%22http://www.w3.org/2000/svg%22 viewBox=%220 0 100 100%22><circle cx=%2220%22 cy=%2220%22 r=%225%22 fill=%22white%22/></svg>')]"></div>
                    <!-- Animated geometric shapes -->
                    <div class="absolute -top-24 -right-24 w-96 h-96 bg-blue-500 rounded-full mix-blend-multiply filter blur-3xl opacity-50 animate-blob"></div>
                    <div class="absolute top-1/2 -left-24 w-72 h-72 bg-indigo-500 rounded-full mix-blend-multiply filter blur-3xl opacity-50 animate-blob" style="animation-delay: 2s"></div>
                    
                    <div class="relative z-10 animate-fade-in">
                        <div class="flex items-center gap-3 mb-8">
                            <div class="p-2 bg-white/10 rounded-xl backdrop-blur-sm border border-white/20">
                                <span class="material-symbols-outlined text-3xl">school</span>
                            </div>
                            <span class="text-xl font-bold tracking-wider uppercase text-blue-100">Youth Portal</span>
                        </div>
                        <h1 class="text-5xl font-extrabold leading-[1.1] tracking-tight mb-6 text-transparent bg-clip-text bg-gradient-to-r from-white to-blue-200">
                            Your Future,<br />Starts Here.
                        </h1>
                        <p class="text-blue-100/90 text-lg max-w-sm font-medium leading-relaxed">
                            Discover exclusive job opportunities, enroll in skill-building training programs, and unlock your true potential in our community.
                        </p>
                    </div>
                    
                    <div class="relative z-10 mt-12 space-y-4">
                        <div class="flex items-center gap-4 p-4 rounded-2xl bg-white/10 border border-white/20 backdrop-blur-md hover:bg-white/15 transition-all cursor-default">
                            <div class="w-12 h-12 rounded-full bg-blue-400/20 flex items-center justify-center text-blue-300">
                                <span class="material-symbols-outlined">rocket_launch</span>
                            </div>
                            <div>
                                <p class="text-white text-sm font-bold">Career Growth</p>
                                <p class="text-blue-100/80 text-xs">Access matching algorithms that find the perfect opportunity for your skillset.</p>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Right Side: Login Form -->
                <div class="p-8 md:p-16 flex flex-col justify-center">
                    <a href="../index.php" class="inline-flex items-center gap-2 self-start mb-6 text-sm font-semibold text-slate-600 hover:text-blue-900 transition">
                        <span class="material-symbols-outlined text-lg">arrow_back</span>
                        Back
                    </a>
                    <div class="mb-10">
                        <h2 class="text-3xl font-bold text-slate-900 mb-2">Welcome Back</h2>
                        <p class="text-slate-600 font-medium">Enter your account credentials to access the portal.</p>
                    </div>

                    <?php if ($login_error): ?>
                        <div class="mb-6 p-4 bg-red-100 border border-red-400 text-red-700 rounded-lg text-sm font-medium">
                            <span class="material-symbols-outlined text-base align-middle mr-2">error</span>
                            <?php echo htmlspecialchars($login_error); ?>
                        </div>
                    <?php endif; ?>

                    <?php if (hasPendingAttachmentDownload()): ?>
                        <div class="mb-6 p-4 bg-blue-50 border border-blue-200 text-blue-900 rounded-lg text-sm font-medium">
                            Sign in to view the attachment. You will be returned to it after login.
                        </div>
                    <?php endif; ?>

                    <form method="POST" data-no-ajax="true" data-login-form="true" class="space-y-6">
                        <!-- CSRF Token -->
                        <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars(getCsrfToken()); ?>">

                        <!-- Username Input -->
                        <div class="space-y-2">
                            <label
                                class="block text-xs font-bold uppercase tracking-widest text-slate-600 ml-1">Username</label>
                            <div class="relative group">
                                <div class="absolute inset-y-0 left-0 pl-4 flex items-center pointer-events-none">
                                    <span class="material-symbols-outlined text-slate-400 text-xl">person</span>
                                </div>
                                <input type="text" name="username" placeholder="Username" required
                                    class="block w-full pl-12 pr-4 py-3 bg-slate-100 border border-transparent focus:border-blue-900 focus:ring-0 rounded-lg transition-all text-slate-900 placeholder:text-slate-400 font-medium" />
                            </div>
                        </div>

                        <!-- Password Input -->
                        <div class="space-y-2">
                            <div class="flex justify-between items-center px-1">
                                <label
                                    class="block text-xs font-bold uppercase tracking-widest text-slate-600">Password</label>
                                <a href="forgot-password.php?return=youth"
                                    class="text-xs font-bold text-blue-900 hover:underline uppercase tracking-widest">Forgot?</a>
                            </div>
                            <div class="relative">
                                <input type="password" name="password" placeholder="Enter your password" required
                                    class="w-full rounded-2xl border border-slate-200 px-4 py-3 text-sm focus:outline-none focus:ring-2 focus:ring-blue-500" />
                                <button type="button" class="absolute right-3 top-1/2 -translate-y-1/2 text-slate-500 hover:text-slate-700 toggle-password-btn">
                                    <span class="material-symbols-outlined">visibility</span>
                                </button>
                            </div>
                        </div>

                        <div class="flex items-center gap-2">
                            <input type="checkbox" id="remember_login" name="remember_login" value="1"
                                class="h-4 w-4 rounded border-slate-300 text-blue-900 focus:ring-blue-500" />
                            <label for="remember_login" class="text-sm text-slate-600">Remember me for up to 90 days</label>
                        </div>

                        <!-- Submit Button -->
                        <button type="submit"
                            class="w-full bg-gradient-to-r from-blue-900 to-blue-800 text-white py-2 px-4 text-sm rounded-md font-medium shadow-md hover:shadow-lg transition-all active:scale-[0.98] mt-4">
                            <span class="login-submit-default flex items-center justify-center gap-2">
                                <span class="material-symbols-outlined">login</span>
                                Sign In
                            </span>
                            <span class="login-submit-loading hidden items-center justify-center gap-2" aria-live="polite">
                                <span class="material-symbols-outlined animate-spin">progress_activity</span>
                                Signing in...
                            </span>
                        </button>
                    </form>

                    <!-- Youth Registration Link -->
                    <div class="mt-8 space-y-3 text-center border-t border-slate-200 pt-8">
                        <div>
                            <p class="text-sm text-slate-600 mb-2">Are you a youth looking for opportunities?</p>
                            <a href="youth-signup.php"
                                class="inline-flex items-center gap-2 text-blue-900 font-semibold hover:underline">
                                <span class="material-symbols-outlined text-base">person_add</span>
                                Youth Sign Up
                            </a>
                        <script defer src="../assets/js/login-loading.js"></script>
                        </div>
                    </div>
                </div>
            </div>
        </main>

        <script>
            // Initialize password visibility toggles for login page
            document.addEventListener('DOMContentLoaded', () => {
                document.querySelectorAll('button.toggle-password-btn').forEach(btn => {
                    if (btn.dataset.bound) return;
                    btn.dataset.bound = '1';
                    const container = btn.closest('div') || btn.parentNode;
                    const input = container.querySelector('input[type="password"]');
                    if (!input) return;
                    if (input.dataset.hasToggle) return;
                    input.dataset.hasToggle = '1';
                    btn.addEventListener('click', (e) => {
                        e.preventDefault();
                        e.stopPropagation();
                        if (input.type === 'password') {
                            input.type = 'text';
                            btn.innerHTML = '<span class="material-symbols-outlined">visibility_off</span>';
                        } else {
                            input.type = 'password';
                            btn.innerHTML = '<span class="material-symbols-outlined">visibility</span>';
                        }
                    });
                });
            });
        </script>
    </div>

</body>

</html>