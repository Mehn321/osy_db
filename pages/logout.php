<?php
require_once __DIR__ . '/../init.php';

$redirectUrl = '../index.php';

if (isset($_SESSION['role'])) {
    $role = $_SESSION['role'];
} elseif (isset($_SESSION['pending_auth']['user']['role'])) {
    $role = $_SESSION['pending_auth']['user']['role'];
}

if (isset($role)) {
    if ($role === 'youth') {
        $redirectUrl = 'youth-login.php';
    } elseif ($role === 'lydo') {
        $redirectUrl = 'lydo-login.php';
    } elseif ($role === 'sk_chairman') {
        $redirectUrl = 'sk-login.php';
    } elseif ($role === 'employer') {
        $redirectUrl = 'peso-login.php';
    } elseif ($role === 'training_provider') {
        $redirectUrl = 'tesda-login.php';
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!validateCsrfToken($_POST['csrf_token'] ?? '')) {
        http_response_code(400);
        exit('Invalid security token. Please refresh and try again.');
    }

    if ($user->isLoggedIn() || isset($_SESSION['pending_auth'])) {
        $user->logout();
    } else {
        session_destroy();
    }

    header('Location: ' . $redirectUrl);
    exit;
}

?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Confirm Sign Out - Panaon KK</title>
    <link rel="stylesheet" href="../assets/css/tailwind.min.css?v=1" />
    <script defer src="../assets/js/async-actions.js"></script>
</head>

<body class="min-h-screen bg-slate-100 text-slate-900">
    <div class="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/60 p-6 backdrop-blur-sm" role="presentation">
        <main class="w-full max-w-md rounded-2xl border border-slate-200 bg-white p-8 shadow-2xl" role="dialog" aria-modal="true" aria-labelledby="signoutTitle" aria-describedby="signoutMessage">
            <h1 id="signoutTitle" class="text-2xl font-bold">Sign out?</h1>
            <p id="signoutMessage" class="mt-3 text-sm text-slate-600">Are you sure you want to sign out of Panaon KK?</p>
            <div class="mt-6 flex gap-3">
                <a href="<?php echo htmlspecialchars($redirectUrl); ?>" class="flex-1 rounded-lg border border-slate-300 px-4 py-3 text-center text-sm font-semibold text-slate-700 hover:bg-slate-50">Cancel</a>
                <form method="POST" class="flex-1">
                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars(getCsrfToken()); ?>">
                    <button type="submit" class="w-full rounded-lg bg-red-600 px-4 py-3 text-sm font-semibold text-white hover:bg-red-700">Sign Out</button>
                </form>
            </div>
        </main>
    </div>
</body>

</html>