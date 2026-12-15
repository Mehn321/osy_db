<?php
error_reporting(E_ALL);
ini_set('display_errors', 0);
require_once __DIR__ . '/../init.php';

header('Cache-Control: no-store, no-cache, must-revalidate');
header('Pragma: no-cache');

// If already logged in, go to dashboard
if ($user->isLoggedIn()) {
    header('Location: dashboard.php');
    exit;
}

$basePath = str_replace('\\', '/', dirname(dirname($_SERVER['SCRIPT_NAME'])));
$basePath = $basePath === '/' ? '' : $basePath;

// Detect role from cookie to show "Welcome back" hint
$lastRole = $_COOKIE['last_login_role'] ?? null;
$rolePortalMap = [
    'youth'             => ['page' => 'youth-login.php',   'label' => 'Youth',              'icon' => 'person',             'desc' => 'Register your profile, find jobs and training opportunities.',         'color' => 'blue'],
    'sk_chairman'       => ['page' => 'sk-login.php',      'label' => 'SK Chairman',         'icon' => 'supervisor_account', 'desc' => 'Verify youth profiles and manage your barangay youth.',               'color' => 'green'],
    'lydo'              => ['page' => 'lydo-login.php',    'label' => 'LYDO / Admin',        'icon' => 'admin_panel_settings','desc' => 'Manage the entire youth registry, reports, and system settings.',    'color' => 'purple'],
    'employer'          => ['page' => 'peso-login.php',    'label' => 'Employer (PESO)',     'icon' => 'business',           'desc' => 'Post job opportunities and find skilled youth applicants.',                'color' => 'orange'],
    'training_provider' => ['page' => 'tesda-login.php',  'label' => 'Training Provider',   'icon' => 'school',             'desc' => 'Offer training programs and manage enrollments.',                     'color' => 'teal'],
];

$colorClasses = [
    'blue'   => ['border' => 'border-blue-200',   'icon_bg' => 'bg-blue-100',   'icon_text' => 'text-blue-800',   'hover' => 'hover:border-blue-400 hover:shadow-blue-100',   'badge' => 'bg-blue-900 text-white'],
    'green'  => ['border' => 'border-green-200',  'icon_bg' => 'bg-green-100',  'icon_text' => 'text-green-800',  'hover' => 'hover:border-green-400 hover:shadow-green-100',  'badge' => 'bg-green-700 text-white'],
    'purple' => ['border' => 'border-purple-200', 'icon_bg' => 'bg-purple-100', 'icon_text' => 'text-purple-800', 'hover' => 'hover:border-purple-400 hover:shadow-purple-100', 'badge' => 'bg-purple-700 text-white'],
    'orange' => ['border' => 'border-orange-200', 'icon_bg' => 'bg-orange-100', 'icon_text' => 'text-orange-800', 'hover' => 'hover:border-orange-400 hover:shadow-orange-100', 'badge' => 'bg-orange-600 text-white'],
    'teal'   => ['border' => 'border-teal-200',   'icon_bg' => 'bg-teal-100',   'icon_text' => 'text-teal-800',   'hover' => 'hover:border-teal-400 hover:shadow-teal-100',   'badge' => 'bg-teal-700 text-white'],
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="icon" type="image/svg+xml" href="<?php echo $basePath; ?>/assets/images/logo.svg">
    <title>Select Portal - Panaon KK Youth Profiling System</title>
    <link rel="stylesheet" href="<?php echo $basePath; ?>/assets/css/tailwind.min.css?v=1" />
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined:wght,FILL@100..700,0..1&display=swap" rel="stylesheet">
    <style>
        body { font-family: 'Inter', sans-serif; }
        .material-symbols-outlined { font-variation-settings: 'FILL' 0, 'wght' 400, 'GRAD' 0, 'opsz' 24; }
        .portal-card { transition: all 0.2s ease; }
        .portal-card:hover { transform: translateY(-2px); }
    </style>
</head>
<body class="bg-slate-50 text-slate-900 min-h-screen flex flex-col">

    <!-- Header Banner -->
    <div class="bg-gradient-to-r from-blue-900 to-blue-800 text-white py-8 px-6 text-center">
        <div class="flex items-center justify-center gap-3 mb-2">
            <span class="material-symbols-outlined text-4xl">groups</span>
            <h1 class="text-2xl font-extrabold tracking-tight">Panaon KK Youth Profiling System</h1>
        </div>
        <p class="text-blue-200 text-sm font-medium">Select your portal to continue</p>
    </div>

    <!-- Portal Cards -->
    <main class="flex-grow flex flex-col items-center justify-center px-6 py-10">

        <?php if ($lastRole && isset($rolePortalMap[$lastRole])): ?>
        <div class="mb-6 flex items-center gap-2 px-4 py-2.5 bg-blue-50 border border-blue-200 rounded-xl text-sm text-blue-800 font-medium">
            <span class="material-symbols-outlined text-base">history</span>
            Welcome back! You last signed in as <strong class="ml-1"><?php echo htmlspecialchars($rolePortalMap[$lastRole]['label']); ?></strong>.
            <a href="<?php echo htmlspecialchars($rolePortalMap[$lastRole]['page']); ?>" class="ml-2 underline hover:no-underline font-semibold">Go there â†’</a>
        </div>
        <?php endif; ?>

        <div class="w-full max-w-4xl grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4">
            <?php foreach ($rolePortalMap as $role => $portal):
                $colors = $colorClasses[$portal['color']];
                $isLast = $lastRole === $role;
            ?>
            <a href="<?php echo htmlspecialchars($portal['page']); ?>"
               class="portal-card relative flex flex-col gap-3 bg-white border-2 <?php echo $colors['border']; ?> <?php echo $colors['hover']; ?> rounded-2xl p-6 shadow-sm hover:shadow-md <?php echo $isLast ? 'ring-2 ring-offset-2 ring-blue-500' : ''; ?>">

                <?php if ($isLast): ?>
                <span class="absolute top-3 right-3 text-xs font-bold px-2 py-0.5 rounded-full <?php echo $colors['badge']; ?>">Last used</span>
                <?php endif; ?>

                <div class="flex items-center gap-3">
                    <div class="<?php echo $colors['icon_bg']; ?> <?php echo $colors['icon_text']; ?> rounded-xl p-2.5">
                        <span class="material-symbols-outlined text-2xl"><?php echo $portal['icon']; ?></span>
                    </div>
                    <span class="font-bold text-slate-800 text-base leading-tight"><?php echo htmlspecialchars($portal['label']); ?></span>
                </div>

                <p class="text-sm text-slate-500 leading-snug"><?php echo htmlspecialchars($portal['desc']); ?></p>

                <div class="mt-auto flex items-center gap-1 text-sm font-semibold <?php echo $colors['icon_text']; ?>">
                    Sign in <span class="material-symbols-outlined text-sm">arrow_forward</span>
                </div>
            </a>
            <?php endforeach; ?>
        </div>

        <p class="mt-8 text-sm text-slate-400 text-center">
            Not sure which portal to use?
            <span class="text-slate-600 font-medium">Contact your barangay SK Chairman for assistance.</span>
        </p>
    </main>

    <footer class="text-center text-xs text-slate-400 py-4">
        &copy; <?php echo date('Y'); ?> Municipality of Panaon &mdash; KK Youth Profiling System
    </footer>
</body>
</html>
