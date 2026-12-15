<?php
$pageTitle = 'Verify Registration';
require_once __DIR__ . '/../init.php';

$pending = $_SESSION['pending_signup_verification'] ?? [];
if (
    empty($pending['user_id'])
    && !empty($_SESSION['contact_verification_required'])
    && !empty($_SESSION['user_id'])
) {
    $pending = [
        'user_id' => (int) $_SESSION['user_id'],
        'created_at' => time(),
        'resend_available_at' => ['email' => 0, 'phone' => 0],
    ];
    $_SESSION['pending_signup_verification'] = $pending;
}
if (empty($pending['user_id'])) {
    header('Location: youth-signup.php');
    exit;
}
$account = $database->fetchOne("SELECT role, phone, email_verified_at, phone_verified_at FROM users WHERE id = ?", [(int) $pending['user_id']], 'i');
$isProvider = in_array($account['role'] ?? '', User::PROVIDER_ROLES, true);
$emailVerified = !empty($account['email_verified_at']);
$phoneVerified = !empty($account['phone_verified_at']);
$hasPhone = trim((string) ($account['phone'] ?? '')) !== '';
$backToSignup = $isProvider ? 'provider-registration.php' : 'youth-signup.php?edit=1';

$error = '';
$success = '';
if (!empty($_SESSION['signup_verification_start_error'])) {
    $error = (string) $_SESSION['signup_verification_start_error'];
    unset($_SESSION['signup_verification_start_error']);
}
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['resend_email']) || isset($_POST['resend_phone'])) {
        $channel = isset($_POST['resend_email']) ? 'email' : 'phone';
        $result = $user->resendSignupOtp($channel);
        if ($result['success']) {
            $success = $result['message'];
        } else {
            $error = $result['message'];
        }
    } elseif (isset($_POST['verify_email']) || isset($_POST['verify_phone'])) {
        $channel = isset($_POST['verify_email']) ? 'email' : 'phone';
        $result = $user->verifySignupOtp($channel, $_POST[$channel === 'email' ? 'email_code' : 'phone_code'] ?? '');
        if (!$result['success']) {
            $error = $result['message'];
        } elseif ($result['complete']) {
            // Fetch the full user record to perform auto-login
            $newUser = $database->fetchOne(
                "SELECT id, username, email, first_name, last_name, fullname, role, status, barangay, temp_password_required FROM users WHERE id = ? LIMIT 1",
                [(int) $pending['user_id']],
                'i'
            );
            if ($newUser && in_array($newUser['status'] ?? '', ['Active', 'Pending'], true)) {
                // Auto-login: set session and redirect to dashboard
                $user->forceLoginUser($newUser);
                session_write_close();
                header('Location: dashboard.php');
            } else {
                // Fallback: user needs manual login (pending approval, inactive, etc.)
                $role = $account['role'] ?? '';
                $loginPage = function_exists('getLoginPageForRole')
                    ? getLoginPageForRole($role)
                    : '../index.php';
                session_write_close();
                header('Location: ' . $loginPage . '?verified=1');
            }
            exit;
        } else {
            $success = 'Code verified. Enter the code from your other channel.';
        }
    }
}
$pending = $_SESSION['pending_signup_verification'] ?? $pending;
$emailSecondsLeft = max(0, (int) ($pending['resend_available_at']['email'] ?? 0) - time());
$phoneSecondsLeft = max(0, (int) ($pending['resend_available_at']['phone'] ?? 0) - time());
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="icon" type="image/svg+xml" href="../assets/images/logo.svg">
    <title>Verify Registration</title>
    <link rel="stylesheet" href="<?php echo htmlspecialchars($basePath ?? ''); ?>/assets/css/tailwind.min.css?v=1" />
    <script defer src="../assets/js/async-actions.js"></script>
</head>

<body class="bg-slate-50 min-h-screen flex items-center justify-center px-6 py-12 text-slate-900">
    <main class="w-full max-w-md bg-white rounded-xl shadow-xl border border-slate-200 p-8">
        <h1 class="text-2xl font-bold mb-2">Verify your registration</h1>
        <p class="text-sm text-slate-600 mb-6">Enter the 6-digit code sent to your email<?php if ($hasPhone): ?> and the code sent to your mobile number<?php endif; ?>.</p>
        <?php if ($error): ?><div class="mb-4 p-3 bg-red-50 border border-red-200 text-red-700 rounded-lg text-sm"><?php echo htmlspecialchars($error); ?></div><?php endif; ?>
        <?php if ($success): ?><div class="mb-4 p-3 bg-green-50 border border-green-200 text-green-700 rounded-lg text-sm"><?php echo htmlspecialchars($success); ?></div><?php endif; ?>
        <form method="POST" class="space-y-4">
            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars(getCsrfToken()); ?>">
            <?php if ($emailVerified): ?>
                <p class="rounded-lg bg-green-50 p-3 text-sm text-green-700">Email address verified.</p>
            <?php else: ?>
                <input name="email_code" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" required placeholder="Email code" class="w-full border border-slate-300 rounded-lg px-4 py-3">
                <button type="submit" name="verify_email" value="1" class="w-full bg-blue-900 text-white rounded-lg py-3 font-semibold">Verify Email Code</button>
                <button type="submit" name="resend_email" value="1" formnovalidate <?php echo $emailSecondsLeft > 0 ? 'disabled' : ''; ?> class="w-full border border-slate-300 text-slate-700 rounded-lg py-3 font-semibold disabled:cursor-not-allowed disabled:opacity-50">
                    Resend Email Code<?php if ($emailSecondsLeft > 0): ?> (wait <span id="email-countdown"><?php echo $emailSecondsLeft; ?></span>s)<?php endif; ?>
                </button>
            <?php endif; ?>
        </form>
        <?php if ($hasPhone && !$phoneVerified): ?>
            <form method="POST" class="space-y-4 mt-4">
                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars(getCsrfToken()); ?>">
                <input name="phone_code" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" required placeholder="Mobile code" class="w-full border border-slate-300 rounded-lg px-4 py-3">
                <button type="submit" name="verify_phone" value="1" class="w-full bg-slate-800 text-white rounded-lg py-3 font-semibold">Verify Mobile Code</button>
                <button type="submit" name="resend_phone" value="1" formnovalidate <?php echo $phoneSecondsLeft > 0 ? 'disabled' : ''; ?> class="w-full border border-slate-300 text-slate-700 rounded-lg py-3 font-semibold disabled:cursor-not-allowed disabled:opacity-50">
                    Resend Mobile Code<?php if ($phoneSecondsLeft > 0): ?> (wait <span id="phone-countdown"><?php echo $phoneSecondsLeft; ?></span>s)<?php endif; ?>
                </button>
            </form>
        <?php elseif ($hasPhone && $phoneVerified): ?>
            <p class="mt-4 rounded-lg bg-green-50 p-3 text-sm text-green-700">Mobile number verified.</p>
        <?php endif; ?>
        <a href="<?php echo htmlspecialchars($backToSignup); ?>" class="mt-6 inline-flex items-center gap-2 text-sm font-semibold text-slate-600 hover:text-blue-900">
            <span aria-hidden="true">&larr;</span> <?php echo $isProvider ? 'Back to registration' : 'Edit signup information'; ?>
        </a>
    </main>
    <script>
        function startResendCountdown(channel) {
            const button = document.querySelector(`button[name="resend_${channel}"]`);
            const countdown = document.getElementById(`${channel}-countdown`);
            if (!button || !countdown) return;

            let secondsLeft = Number(countdown.textContent);
            const timer = window.setInterval(() => {
                secondsLeft -= 1;
                countdown.textContent = String(Math.max(0, secondsLeft));
                if (secondsLeft <= 0) {
                    window.clearInterval(timer);
                    button.disabled = false;
                    button.textContent = channel === 'email' ? 'Resend Email Code' : 'Resend Mobile Code';
                }
            }, 1000);
        }

        startResendCountdown('email');
        startResendCountdown('phone');
    </script>
</body>

</html>