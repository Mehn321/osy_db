<?php
$pageTitle = 'Email Verification';
require_once __DIR__ . '/../init.php';

if ($user->isLoggedIn()) {
    $attachmentReturnUrl = getPendingAttachmentDownloadUrl();
    if ($attachmentReturnUrl !== null) {
        header('Location: ' . $attachmentReturnUrl);
    } elseif (($_SESSION['role'] ?? '') !== 'youth' && !empty($_SESSION['temp_password_required'])) {
        header('Location: password-reset.php');
    } else {
        header('Location: dashboard.php');
    }
    exit;
}

if (!$user->isOtpVerificationPending()) {
    $loginPage = function_exists('getLoginPageForRole') ? getLoginPageForRole() : '../index.php';
    header('Location: ' . $loginPage);
    exit;
}

$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['resend_otp']) || isset($_POST['ajax_resend'])) {
        $result = $user->resendEmailOtpForPendingLogin();
        $isAjax = !empty($_POST['ajax_resend']) 
            || (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest')
            || (isset($_SERVER['HTTP_ACCEPT']) && strpos($_SERVER['HTTP_ACCEPT'], 'application/json') !== false);

        if ($isAjax) {
            header('Content-Type: application/json');
            $waitSecs = max(0, ((int)($_SESSION['pending_auth']['resend_available_at'] ?? time())) - time());
            echo json_encode([
                'success' => !empty($result['success']),
                'message' => $result['message'] ?? ($result['success'] ? 'A new verification code was sent.' : 'Unable to resend verification code.'),
                'seconds_left' => $waitSecs > 0 ? $waitSecs : 60
            ]);
            exit;
        }

        if (!empty($result['success'])) {
            $success = $result['message'] ?? 'A new verification code was sent.';
        } else {
            $error = $result['message'] ?? 'Unable to resend verification code.';
        }
    } elseif (isset($_POST['verify_otp'])) {
        $otp = trim($_POST['otp_code'] ?? '');
        $result = $user->verifyEmailOtpForPendingLogin($otp, !empty($_POST['trust_device']));

        if ($result['success']) {
            $attachmentReturnUrl = getPendingAttachmentDownloadUrl();
            if ($attachmentReturnUrl !== null) {
                $targetUrl = $attachmentReturnUrl;
            } elseif (($_SESSION['role'] ?? '') !== 'youth' && !empty($_SESSION['temp_password_required'])) {
                $targetUrl = 'password-reset.php';
            } else {
                $targetUrl = 'dashboard.php';
            }
            session_write_close();
            header('Location: ' . $targetUrl, true, 303);
            exit;
        }

        $error = $result['message'] ?? 'Verification failed.';
    }
}

$identityLabel = $user->getPendingOtpIdentityLabel();
$resendAvailableAt = (int) ($_SESSION['pending_auth']['resend_available_at'] ?? time());
$resendSecondsLeft = max(0, $resendAvailableAt - time());
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="icon" type="image/svg+xml" href="../assets/images/logo.svg">
    <title>Email Verification - Youth Profiling System</title>
    <link rel="stylesheet" href="<?php echo (isset($basePath) ? $basePath : ""); ?>/assets/css/tailwind.min.css?v=1" />
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined:wght,FILL@100..700,0..1&display=swap" rel="stylesheet">
    <style>
        body {
            font-family: 'Inter', sans-serif;
        }
    </style>
    <script defer src="../assets/js/async-actions.js"></script>
</head>

<body class="bg-slate-50 text-slate-900 min-h-screen flex items-center justify-center px-6 py-12 relative overflow-hidden">
    <div class="absolute top-[-10%] left-[-10%] w-[40%] h-[40%] bg-blue-100 rounded-full blur-3xl opacity-50"></div>
    <div class="absolute bottom-[-10%] right-[-10%] w-[40%] h-[40%] bg-cyan-100 rounded-full blur-3xl opacity-50"></div>

    <div class="w-full max-w-md bg-white rounded-xl shadow-2xl border border-slate-200 p-8 relative z-10">
        <form method="POST" data-no-ajax="true" action="logout.php" class="mb-6">
            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars(getCsrfToken()); ?>">
            <button type="submit" class="inline-flex items-center gap-2 text-sm font-semibold text-slate-600 hover:text-blue-900 transition">
                <span class="material-symbols-outlined text-lg">arrow_back</span>
                Back to login
            </button>
        </form>

        <div class="text-center mb-8">
            <span class="material-symbols-outlined text-5xl text-blue-900 mb-2">mark_email_unread</span>
            <h1 class="text-2xl font-bold text-slate-900">Verify Your Login</h1>
            <p class="text-sm text-slate-600 mt-2">A 6-digit code was sent to <?php echo htmlspecialchars($identityLabel); ?>.</p>
            <p class="text-xs text-slate-500 mt-1">For security, OTP is sent through email only.</p>
        </div>

        <div id="status-message">
            <?php if (hasPendingAttachmentDownload()): ?>
                <div class="mb-4 p-3 bg-blue-50 border border-blue-200 text-blue-900 rounded-lg text-sm">
                    After verification, you will be returned to the attachment.
                </div>
            <?php endif; ?>

            <?php if ($error): ?>
                <div class="mb-4 p-3 bg-red-50 border border-red-200 text-red-700 rounded-lg text-sm">
                    <?php echo htmlspecialchars($error); ?>
                </div>
            <?php endif; ?>

            <?php if ($success): ?>
                <div class="mb-4 p-3 bg-green-50 border border-green-200 text-green-700 rounded-lg text-sm">
                    <?php echo htmlspecialchars($success); ?>
                </div>
            <?php endif; ?>
        </div>

        <form id="verify-otp-form" method="POST" data-no-ajax="true" class="space-y-4">
            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars(getCsrfToken()); ?>">
            <input type="hidden" name="verify_otp" value="1">
            <label class="block text-xs font-bold uppercase tracking-widest text-slate-600">Verification Code</label>
            <input
                type="text"
                name="otp_code"
                inputmode="numeric"
                autocomplete="one-time-code"
                maxlength="6"
                pattern="[0-9]{6}"
                required
                placeholder="Enter 6-digit code"
                class="w-full rounded-lg border border-slate-200 bg-slate-100 px-4 py-3 text-center text-lg tracking-[0.35em] font-semibold text-slate-900 focus:outline-none focus:ring-2 focus:ring-blue-500">

            <div class="flex items-center gap-2 py-1">
                <input type="checkbox" id="trust_device" name="trust_device" value="1" checked class="h-4 w-4 rounded border-slate-300 text-blue-900 focus:ring-blue-500 cursor-pointer">
                <label for="trust_device" class="text-xs text-slate-600 select-none cursor-pointer">
                    Remember this device for 90 days (skip OTP on future logins)
                </label>
            </div>

            <button id="verify-otp-btn" type="submit" class="w-full bg-gradient-to-r from-blue-900 to-blue-800 text-white py-3 rounded-lg font-semibold hover:opacity-95 transition">Verify and Continue</button>
            <button type="button" id="resend-otp-btn" <?php echo $resendSecondsLeft > 0 ? 'disabled' : ''; ?> class="w-full border border-slate-300 text-slate-700 py-3 rounded-lg font-semibold hover:bg-slate-100 transition disabled:cursor-not-allowed disabled:opacity-50">
                Resend Code<?php if ($resendSecondsLeft > 0): ?> (wait <span id="resend-countdown"><?php echo $resendSecondsLeft; ?></span>s)<?php endif; ?>
            </button>
        </form>

        <div class="text-center mt-6">
            <a href="logout.php" class="text-xs font-semibold text-slate-500 hover:text-slate-700">Cancel and return to login</a>
        </div>
    </div>
    <script>
        const verifyForm = document.getElementById('verify-otp-form');
        const verifyButton = document.getElementById('verify-otp-btn');

        verifyForm.addEventListener('submit', function(event) {
            if (verifyForm.dataset.verifying === 'true') {
                event.preventDefault();
                return;
            }

            verifyForm.dataset.verifying = 'true';
            verifyButton.disabled = true;
            verifyButton.setAttribute('aria-busy', 'true');
            verifyButton.textContent = 'Verifying code...';
        });

        const resendButton = document.getElementById('resend-otp-btn');
        let countdownTimer = null;

        function startTimer(seconds) {
            if (countdownTimer) clearInterval(countdownTimer);
            let secondsLeft = seconds;
            resendButton.disabled = true;
            resendButton.innerHTML = `Resend Code (wait <span id="resend-countdown">${secondsLeft}</span>s)`;
            countdownTimer = window.setInterval(() => {
                secondsLeft -= 1;
                const countdownSpan = document.getElementById('resend-countdown');
                if (countdownSpan) {
                    countdownSpan.textContent = String(Math.max(0, secondsLeft));
                }
                if (secondsLeft <= 0) {
                    clearInterval(countdownTimer);
                    countdownTimer = null;
                    resendButton.disabled = false;
                    resendButton.textContent = 'Resend Code';
                }
            }, 1000);
        }

        const initialCountdown = document.getElementById('resend-countdown');
        if (initialCountdown) {
            startTimer(Number(initialCountdown.textContent) || 60);
        }

        if (resendButton) {
            resendButton.addEventListener('click', async function(e) {
                e.preventDefault();
                if (resendButton.disabled) return;

                resendButton.disabled = true;
                resendButton.textContent = 'Sending code...';

                try {
                    const formData = new FormData();
                    formData.append('ajax_resend', '1');
                    formData.append('csrf_token', document.querySelector('input[name="csrf_token"]').value);

                    const res = await fetch('verify-otp.php', {
                        method: 'POST',
                        body: formData,
                        headers: { 'Accept': 'application/json' }
                    });
                    const data = await res.json();
                    const msgContainer = document.getElementById('status-message');

                    if (data.success) {
                        msgContainer.innerHTML = `<div class="mb-4 p-3 bg-green-50 border border-green-200 text-green-700 rounded-lg text-sm">${data.message}</div>`;
                        startTimer(data.seconds_left || 60);
                    } else {
                        msgContainer.innerHTML = `<div class="mb-4 p-3 bg-red-50 border border-red-200 text-red-700 rounded-lg text-sm">${data.message}</div>`;
                        resendButton.disabled = false;
                        resendButton.textContent = 'Resend Code';
                    }
                } catch (err) {
                    const msgContainer = document.getElementById('status-message');
                    msgContainer.innerHTML = `<div class="mb-4 p-3 bg-red-50 border border-red-200 text-red-700 rounded-lg text-sm">Failed to resend verification code. Please check your network connection.</div>`;
                    resendButton.disabled = false;
                    resendButton.textContent = 'Resend Code';
                }
            });
        }
    </script>
</body>

</html>