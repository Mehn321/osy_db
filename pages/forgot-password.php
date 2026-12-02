<?php
$pageTitle = 'Forgot Password';
require_once __DIR__ . '/../init.php';

$error = '';
$success = '';
$step = $_GET['step'] ?? 'request';

// Capture return path
if (isset($_GET['return'])) {
    $allowedReturns = [
        'lydo' => 'lydo-login.php',
        'sk' => 'sk-login.php',
        'youth' => 'youth-login.php',
        'provider' => 'provider-login.php',
        'peso' => 'peso-login.php',
        'tesda' => 'tesda-login.php',
        'employer' => 'peso-login.php',
        'training_provider' => 'tesda-login.php',
        'admin' => 'login.php'
    ];
    $_SESSION['pwd_reset_return'] = $allowedReturns[$_GET['return']] ?? 'youth-login.php';
}
$returnUrl = $_SESSION['pwd_reset_return'] ?? 'youth-login.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!consumeFormNonce($_POST['form_nonce'] ?? '')) {
        $error = 'Duplicate or invalid form submission detected.';
    } else {
        if ($step === 'request') {
            $identifier = $_POST['identifier'] ?? '';
            if (empty($identifier)) {
                $error = 'Please enter your username or email address.';
            } else {
                $result = $user->initiatePasswordReset($identifier);
                if ($result['success']) {
                    header('Location: forgot-password.php?step=verify');
                    exit;
                } else {
                    $error = $result['message'] ?? 'An error occurred.';
                }
            }
        } elseif ($step === 'verify') {
            if (isset($_POST['resend'])) {
                $result = $user->resendPasswordResetOtp();
                if ($result['success']) {
                    $success = $result['message'];
                } else {
                    $error = $result['message'];
                }
            } else {
                $otp = $_POST['otp'] ?? '';
                if (empty($otp)) {
                    $error = 'Please enter the verification code.';
                } else {
                    $result = $user->verifyPasswordResetOtp($otp);
                    if ($result['success']) {
                        header('Location: forgot-password.php?step=reset');
                        exit;
                    } else {
                        $error = $result['message'] ?? 'Invalid code.';
                    }
                }
            }
        } elseif ($step === 'reset') {
            $new_password = $_POST['new_password'] ?? '';
            $confirm_password = $_POST['confirm_password'] ?? '';

            if (empty($new_password) || empty($confirm_password)) {
                $error = 'All fields are required.';
            } elseif ($new_password !== $confirm_password) {
                $error = 'Passwords do not match.';
            } elseif (strlen($new_password) < 12) {
                $error = 'Password must be at least 12 characters and include uppercase and lowercase letters, a number, and a symbol.';
            } else {
                $result = $user->completePasswordReset($new_password);
                if ($result['success']) {
                    $success = 'Password successfully reset! Redirecting to login...';
                    header("refresh:2;url=" . $returnUrl);
                } else {
                    $error = $result['message'];
                }
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="icon" type="image/svg+xml" href="../assets/images/logo.svg">
    <title>Forgot Password - Youth Profiling System</title>
    <link rel="stylesheet" href="<?php echo (isset($basePath) ? $basePath : ""); ?>/assets/css/tailwind.min.css?v=1" />
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap"
        rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined:wght,FILL@100..700,0..1&display=swap"
        rel="stylesheet">
    <style>
        body {
            font-family: 'Inter', sans-serif;
        }
    </style>
    <script defer src="../assets/js/async-actions.js"></script>
</head>

<body
    class="bg-slate-50 text-slate-900 min-h-screen flex flex-col justify-center items-center px-4 relative overflow-hidden">
    <!-- Decorative Background -->
    <div class="absolute top-[-10%] left-[-10%] w-[40%] h-[40%] bg-blue-100 rounded-full blur-3xl opacity-50"></div>
    <div class="absolute bottom-[-10%] right-[-10%] w-[40%] h-[40%] bg-cyan-100 rounded-full blur-3xl opacity-50"></div>

    <div class="w-full max-w-md bg-white rounded-xl shadow-2xl p-8 border border-slate-200 relative z-10">
        <div class="text-center mb-8">
            <span class="material-symbols-outlined text-5xl text-blue-900 mb-2">lock_reset</span>
            <h2 class="text-2xl font-bold text-slate-900">Reset Password</h2>
            <?php if ($step === 'request'): ?>
                <p class="text-slate-600 text-sm mt-1">Enter your username or email address to receive an OTP.</p>
            <?php elseif ($step === 'verify'): ?>
                <p class="text-slate-600 text-sm mt-1">Enter the 6-digit verification code sent to your email.</p>
            <?php elseif ($step === 'reset'): ?>
                <p class="text-slate-600 text-sm mt-1">Create a new, strong password.</p>
            <?php endif; ?>
        </div>

        <?php if ($error): ?>
            <div class="mb-6 p-4 bg-red-50 border border-red-200 text-red-700 rounded-lg text-sm flex items-start gap-2">
                <span class="material-symbols-outlined text-base mt-0.5">error</span>
                <span><?php echo htmlspecialchars($error); ?></span>
            </div>
        <?php endif; ?>

        <?php if ($success): ?>
            <div
                class="mb-6 p-4 bg-green-50 border border-green-200 text-green-700 rounded-lg text-sm flex items-start gap-2">
                <span class="material-symbols-outlined text-base mt-0.5">check_circle</span>
                <span><?php echo htmlspecialchars($success); ?></span>
            </div>
        <?php endif; ?>

        <?php if ($step !== 'reset' || empty($success)): ?>
            <form method="POST" data-no-ajax="true" class="space-y-6">
                <input type="hidden" name="form_nonce" value="<?php echo htmlspecialchars(getFormNonce()); ?>">
                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars(getCsrfToken()); ?>">

                <?php if ($step === 'request'): ?>
                    <div class="space-y-2">
                        <label class="block text-xs font-bold uppercase tracking-widest text-slate-600">Username or
                            Email</label>
                        <div class="relative">
                            <span class="absolute inset-y-0 left-0 pl-3 flex items-center text-slate-400"><span
                                    class="material-symbols-outlined text-lg">person</span></span>
                            <input type="text" name="identifier" required
                                class="block w-full pl-10 pr-4 py-2.5 bg-slate-100 border border-transparent focus:border-blue-900 focus:ring-0 rounded-lg text-sm"
                                placeholder="Enter username or email">
                        </div>
                    </div>
                    <button type="submit"
                        class="w-full bg-gradient-to-r from-blue-900 to-blue-800 text-white py-3 rounded-lg font-bold shadow-lg hover:shadow-xl transition-all active:scale-[0.98] mt-8">
                        Send Verification Code
                    </button>
                <?php elseif ($step === 'verify'): ?>
                    <?php
                    $maskedEmail = '';
                    if (isset($_SESSION['pwd_reset']['email'])) {
                        $email = $_SESSION['pwd_reset']['email'];
                        $parts = explode('@', $email);
                        if (count($parts) === 2) {
                            $name = $parts[0];
                            if (strlen($name) > 2) {
                                $maskedName = substr($name, 0, 1) . str_repeat('*', strlen($name) - 2) . substr($name, -1);
                            } else {
                                $maskedName = substr($name, 0, 1) . str_repeat('*', max(1, strlen($name) - 1));
                            }
                            $maskedEmail = $maskedName . '@' . $parts[1];
                        }
                    }
                    ?>
                    <div class="text-center mb-6">
                        <p class="text-sm text-slate-600">Enter the verification code sent to <br><span
                                class="font-bold text-slate-800 tracking-wider"><?php echo htmlspecialchars($maskedEmail); ?></span>
                        </p>
                    </div>
                    <div class="space-y-2">
                        <label class="block text-xs font-bold uppercase tracking-widest text-slate-600">Verification Code
                            (OTP)</label>
                        <div class="relative">
                            <span class="absolute inset-y-0 left-0 pl-3 flex items-center text-slate-400"><span
                                    class="material-symbols-outlined text-lg">pin</span></span>
                            <input type="text" name="otp" required pattern="\d{6}" maxlength="6"
                                class="block w-full pl-10 pr-4 py-2.5 bg-slate-100 border border-transparent focus:border-blue-900 focus:ring-0 rounded-lg text-sm text-center tracking-widest font-mono text-xl"
                                placeholder="123456">
                        </div>
                    </div>
                    <button type="submit"
                        class="w-full bg-gradient-to-r from-blue-900 to-blue-800 text-white py-3 rounded-lg font-bold shadow-lg hover:shadow-xl transition-all active:scale-[0.98] mt-8">
                        Verify Code
                    </button>
                    <?php
                    $now = time();
                    $availableAt = $_SESSION['pwd_reset']['resend_available_at'] ?? $now;
                    $secondsLeft = $availableAt - $now;
                    ?>
                    <?php if ($secondsLeft > 0): ?>
                        <button type="submit" name="resend" value="1" disabled formnovalidate
                            class="w-full bg-gray-400 text-white py-3 rounded-lg font-bold mt-4 opacity-50">
                            Resend OTP (wait <span id="countdown"><?php echo $secondsLeft; ?></span>s)
                        </button>
                    <?php else: ?>
                        <button type="submit" name="resend" value="1" formnovalidate
                            class="w-full bg-blue-600 text-white py-3 rounded-lg font-bold mt-4">
                            Resend OTP
                        </button>
                    <?php endif; ?>
                <?php elseif ($step === 'reset'): ?>
                    <div class="space-y-2">
                        <label class="block text-xs font-bold uppercase tracking-widest text-slate-600">New Password</label>
                        <div class="relative">
                            <span class="absolute inset-y-0 left-0 pl-3 flex items-center text-slate-400"><span
                                    class="material-symbols-outlined text-lg">lock</span></span>
                            <input type="password" name="new_password" required minlength="12"
                                class="block w-full pl-10 pr-12 py-2.5 bg-slate-100 border border-transparent focus:border-blue-900 focus:ring-0 rounded-lg text-sm"
                                autocomplete="new-password" placeholder="Create a strong password">
                            <button type="button"
                                class="absolute right-3 top-1/2 -translate-y-1/2 text-slate-500 toggle-password-btn"><span
                                    class="material-symbols-outlined">visibility</span></button>
                        </div>
                        <p class="text-xs text-slate-500">At least 12 characters with uppercase and lowercase letters, a number, and a symbol. Avoid common passwords and words from your username, email, or name.</p>
                    </div>
                    <div class="space-y-2">
                        <label class="block text-xs font-bold uppercase tracking-widest text-slate-600">Confirm New
                            Password</label>
                        <div class="relative">
                            <span class="absolute inset-y-0 left-0 pl-3 flex items-center text-slate-400"><span
                                    class="material-symbols-outlined text-lg">lock</span></span>
                            <input type="password" name="confirm_password" required minlength="12"
                                class="block w-full pl-10 pr-12 py-2.5 bg-slate-100 border border-transparent focus:border-blue-900 focus:ring-0 rounded-lg text-sm"
                                autocomplete="new-password" placeholder="Re-enter new password">
                            <button type="button"
                                class="absolute right-3 top-1/2 -translate-y-1/2 text-slate-500 toggle-password-btn"><span
                                    class="material-symbols-outlined">visibility</span></button>
                        </div>
                    </div>
                    <button type="submit"
                        class="w-full bg-gradient-to-r from-blue-900 to-blue-800 text-white py-3 rounded-lg font-bold shadow-lg hover:shadow-xl transition-all active:scale-[0.98] mt-8">
                        Update Password
                    </button>
                <?php endif; ?>
            </form>
        <?php endif; ?>

        <div class="mt-6 text-center">
            <a href="<?php echo htmlspecialchars($returnUrl); ?>"
                class="text-xs text-slate-500 hover:text-slate-800 hover:underline font-bold uppercase tracking-wider">Back
                to Login</a>
        </div>
    </div>

    <script>
        // Password visibility toggle
        document.querySelectorAll('button.toggle-password-btn').forEach(btn => {
            const container = btn.closest('div');
            const input = container.querySelector('input');
            btn.addEventListener('click', (e) => {
                e.preventDefault();
                if (input.type === 'password') {
                    input.type = 'text';
                    btn.innerHTML = '<span class="material-symbols-outlined">visibility_off</span>';
                } else {
                    input.type = 'password';
                    btn.innerHTML = '<span class="material-symbols-outlined">visibility</span>';
                }
            });
        });
    </script>
    <script>
        // OTP resend countdown timer
        document.addEventListener('DOMContentLoaded', function() {
            const countdownSpan = document.getElementById('countdown');
            const resendBtn = document.querySelector('button[name="resend"]');
            if (!countdownSpan || !resendBtn) return;
            let seconds = parseInt(countdownSpan.textContent, 10);
            if (isNaN(seconds) || seconds <= 0) {
                // Enable button immediately if no cooldown
                resendBtn.disabled = false;
                resendBtn.classList.remove('bg-gray-400', 'opacity-50');
                resendBtn.classList.add('bg-blue-600');
                resendBtn.textContent = 'Resend OTP';
                return;
            }
            // Ensure button is disabled initially
            resendBtn.disabled = true;
            const interval = setInterval(() => {
                seconds--;
                countdownSpan.textContent = seconds;
                if (seconds <= 0) {
                    clearInterval(interval);
                    resendBtn.disabled = false;
                    resendBtn.classList.remove('bg-gray-400', 'opacity-50');
                    resendBtn.classList.add('bg-blue-600');
                    resendBtn.textContent = 'Resend OTP';
                }
            }, 1000);
        });
    </script>
</body>

</html>