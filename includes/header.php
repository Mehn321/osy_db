<?php
require_once __DIR__ . '/../init.php';
$basePath = str_replace('\\', '/', dirname(dirname($_SERVER['SCRIPT_NAME'])));
$basePath = $basePath === '/' ? '' : $basePath;

if (!empty($_SESSION['user_id'])) {
    // The account name may be changed by another user, so refresh it on every page load.
    $currentNameRow = $database->fetchOne(
        "SELECT first_name, last_name, fullname FROM users WHERE id = ? LIMIT 1",
        [$_SESSION['user_id']],
        'i'
    );
    if ($currentNameRow) {
        $_SESSION['first_name'] = (string) ($currentNameRow['first_name'] ?? '');
        $_SESSION['last_name'] = (string) ($currentNameRow['last_name'] ?? '');
        $_SESSION['fullname'] = User::formatName($currentNameRow);
    }

    // Cache status/barangay in session — refresh at most every 30 s to avoid a DB
    // round-trip (Singapore → Bangalore) on every single page switch.
    $__lastStatusCheck = (int) ($_SESSION['_status_checked_at'] ?? 0);
    if (time() - $__lastStatusCheck >= 30) {
        $currentStatusRow = $database->fetchOne(
            "SELECT status, barangay FROM users WHERE id = ?",
            [$_SESSION['user_id']],
            'i'
        );
        if ($currentStatusRow && isset($currentStatusRow['status'])) {
            $_SESSION['status']  = $currentStatusRow['status'];
            if (!empty($currentStatusRow['barangay'])) {
                $_SESSION['barangay'] = $currentStatusRow['barangay'];
            }
            $_SESSION['_status_checked_at'] = time();
        }
    }
}
// Release the session file lock after all session reads/writes are done.
// This allows concurrent page requests from the same user without blocking.
session_write_close();
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="color-scheme" content="light dark">
    <script>
        const colorSchemePreference = window.matchMedia('(prefers-color-scheme: dark)');
        const applyPreferredColorScheme = () => document.documentElement.classList.toggle('dark', colorSchemePreference.matches);
        applyPreferredColorScheme();
        colorSchemePreference.addEventListener('change', applyPreferredColorScheme);
    </script>
    <title><?php echo isset($pageTitle) ? $pageTitle . ' - Panaon KK Youth Profiling System' : 'Panaon KK Youth Profiling System'; ?></title>
    <link rel="icon" type="image/svg+xml" href="<?php echo $basePath; ?>/assets/images/logo.svg">
    <link rel="apple-touch-icon" href="<?php echo $basePath; ?>/assets/images/logo.svg">
    <meta name="csrf-token" content="<?php echo htmlspecialchars(getCsrfToken()); ?>">
    <meta name="form-nonce" content="<?php echo htmlspecialchars(getFormNonce()); ?>">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="preconnect" href="https://cdn.jsdelivr.net" crossorigin>
    <link rel="stylesheet" href="<?php echo $basePath; ?>/assets/css/tailwind.min.css?v=1">
    <link href="<?php echo $basePath; ?>/assets/css/design-system.css" rel="stylesheet">
    <link href="<?php echo $basePath; ?>/assets/css/match-tooltip.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined:wght,FILL@100..700,0..1&display=swap" rel="stylesheet">
    <script>
        window.PANAON_BASE_PATH = <?php echo json_encode($basePath); ?>;
        window.PANAON_USER_ROLE = <?php echo json_encode($_SESSION['role'] ?? ''); ?>;
        window.PANAON_USER_STATUS = <?php echo json_encode($_SESSION['status'] ?? ''); ?>;
        window.PANAON_CACHE_SCOPE = <?php echo json_encode(hash('sha256', session_id())); ?>;
        window.__spaTrackedCharts = window.__spaTrackedCharts || new Set();
        window.ensureApexCharts = function () {
            function wrapApex(Lib) {
                if (!Lib || Lib.__spaWrapped) return Lib;
                var Wrapped = new Proxy(Lib, {
                    construct: function (target, args, newTarget) {
                        var instance = Reflect.construct(target, args, newTarget);
                        window.__spaTrackedCharts.add(instance);
                        return instance;
                    }
                });
                Wrapped.__spaWrapped = true;
                window.ApexCharts = Wrapped;
                return Wrapped;
            }
            if (window.ApexCharts) return Promise.resolve(wrapApex(window.ApexCharts));
            if (window.__apexPromise) return window.__apexPromise;
            window.__apexPromise = new Promise(function (resolve, reject) {
                var s = document.createElement('script');
                s.src = 'https://cdn.jsdelivr.net/npm/apexcharts';
                s.async = true;
                s.onload = function () { resolve(wrapApex(window.ApexCharts)); };
                s.onerror = function () {
                    window.__apexPromise = null;
                    reject(new Error('Failed to load ApexCharts'));
                };
                document.head.appendChild(s);
            });
            return window.__apexPromise;
        };
    </script>
    <script src="<?php echo $basePath; ?>/assets/js/swr-engine.js?v=5"></script>
    <script defer src="<?php echo $basePath; ?>/assets/js/async-actions.js"></script>
    <script defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.x.x/dist/cdn.min.js"></script>
    <script defer src="<?php echo $basePath; ?>/assets/js/auto-filter.js"></script>
    <script defer src="<?php echo $basePath; ?>/assets/js/profile-modal.js"></script>
    <script defer src="<?php echo $basePath; ?>/assets/js/cookie-notice.js?v=2"></script>
    <?php if ($user->isLoggedIn()): ?>
        <script>
            window.PANAON_PUSH_BASE = <?php echo json_encode($basePath); ?>;
            window.PANAON_PUSH_USER_ID = <?php echo json_encode((int) $_SESSION['user_id']); ?>;
            window.PANAON_PUSH_LOGIN_KEY = <?php echo json_encode(hash('sha256', session_id())); ?>;
        </script>
        <script src="<?php echo $basePath; ?>/assets/js/push-notifications.js" defer></script>
    <?php endif; ?>
    <style>
        body {
            font-family: 'Inter', sans-serif;
        }

        .material-symbols-outlined {
            font-variation-settings: 'FILL' 0, 'wght' 400, 'GRAD' 0, 'opsz' 24;
        }

        .sidebar-active {
            background-color: #ffffff;
            color: #1d4ed8;
            font-weight: 700;
            box-shadow: 0 1px 2px rgba(15, 23, 42, 0.1);
        }

        .sidebar-inactive {
            color: #64748b;
        }

        .sidebar-inactive:hover {
            background-color: #f8fafc;
        }

        .dark .text-slate-500:not([class*="dark:text-"]),
        .dark .text-gray-500:not([class*="dark:text-"]) {
            color: #cbd5e1 !important;
        }

        .dark .text-slate-600:not([class*="dark:text-"]),
        .dark .text-gray-600:not([class*="dark:text-"]) {
            color: #cbd5e1 !important;
        }

        .dark .text-slate-700:not([class*="dark:text-"]),
        .dark .text-gray-700:not([class*="dark:text-"]) {
            color: #e2e8f0 !important;
        }

        .dark .text-slate-800:not([class*="dark:text-"]),
        .dark .text-gray-800:not([class*="dark:text-"]) {
            color: #f1f5f9 !important;
        }

        .dark .text-slate-900:not([class*="dark:text-"]),
        .dark .text-gray-900:not([class*="dark:text-"]) {
            color: #f8fafc !important;
        }

        @media (prefers-color-scheme: dark) {
            .sidebar-inactive:hover {
                background-color: #1f2937;
            }
        }

        /* Toast notification styles */
        .toast {
            animation: slideIn 0.3s ease-out, fadeOut 0.3s ease-in 2.7s forwards;
        }

        @keyframes slideIn {
            from {
                transform: translateX(100%);
                opacity: 0;
            }

            to {
                transform: translateX(0);
                opacity: 1;
            }
        }

        @keyframes fadeOut {
            from {
                opacity: 1;
            }

            to {
                opacity: 0;
            }
        }

        /* Custom Thin Scrollbar */
        .thin-scrollbar::-webkit-scrollbar,
        .overflow-x-auto::-webkit-scrollbar,
        .overflow-y-auto::-webkit-scrollbar {
            width: 6px;
            height: 6px;
        }

        .thin-scrollbar::-webkit-scrollbar-track,
        .overflow-x-auto::-webkit-scrollbar-track,
        .overflow-y-auto::-webkit-scrollbar-track {
            background: transparent;
        }

        .thin-scrollbar::-webkit-scrollbar-thumb,
        .overflow-x-auto::-webkit-scrollbar-thumb,
        .overflow-y-auto::-webkit-scrollbar-thumb {
            background-color: #cbd5e1;
            border-radius: 20px;
        }

        .dark .thin-scrollbar::-webkit-scrollbar-thumb,
        .dark .overflow-x-auto::-webkit-scrollbar-thumb,
        .dark .overflow-y-auto::-webkit-scrollbar-thumb {
            background-color: #475569;
        }

        /* For Firefox */
        .thin-scrollbar,
        .overflow-x-auto,
        .overflow-y-auto {
            scrollbar-width: thin;
            scrollbar-color: #cbd5e1 transparent;
        }

        .dark .thin-scrollbar,
        .dark .overflow-x-auto,
        .dark .overflow-y-auto {
            scrollbar-color: #475569 transparent;
        }
    </style>
</head>

<body class="app-shell bg-slate-50 dark:bg-slate-950 text-slate-900 dark:text-slate-50">
    <?php if ($user->isLoggedIn()): ?>
        <!-- SPA Progress Bar -->
        <div id="spa-progress" class="fixed top-0 left-0 h-1 bg-blue-600 z-[100] transition-all duration-300 shadow-[0_0_10px_rgba(37,99,235,0.5)]" style="width: 0; display: none;"></div>

        <?php
        // Get dynamic user notification count and profile image.
        // Profile image: cached in $_SESSION['image_path'] — only re-fetched when
        // the session flag '_image_cached' is absent (e.g. fresh login or after upload).
        $notifCount = (int) ($_SESSION['header_notif_count'] ?? 0);
        $headerProfileImage = (string) ($_SESSION['image_path'] ?? '');
        try {
            if (isset($_SESSION['user_id'])) {
                $uid = (int) $_SESSION['user_id'];

                // Only hit the DB for the image when the cache is cold (login,
                // after profile-image upload, or after the session key is cleared).
                if (empty($_SESSION['_image_cached'])) {
                    $profileImage = $database->fetchOne(
                        "SELECT image_path FROM users WHERE id = ? AND image_path IS NOT NULL AND image_path <> '' LIMIT 1",
                        [$uid],
                        'i'
                    );
                    if (!$profileImage && ($_SESSION['role'] ?? '') === 'youth') {
                        $profileImage = $database->fetchOne(
                            "SELECT p.image_path
                             FROM osy_profiles p
                             JOIN users u ON u.id = p.created_by AND u.role = 'youth'
                             WHERE p.created_by = ? AND p.image_path IS NOT NULL AND p.image_path <> ''
                             LIMIT 1",
                            [$uid],
                            'i'
                        );
                    }
                    $headerProfileImage = (string) ($profileImage['image_path'] ?? '');
                    $_SESSION['image_path']    = $headerProfileImage;
                    $_SESSION['_image_cached'] = 1; // mark cache warm
                }

                $now = time();
                $lastCountCheck = (int) ($_SESSION['header_counts_cached_at'] ?? 0);
                if ($now - $lastCountCheck >= 15) {
                    $notification = new Notification($database);
                    $sessionRole = isset($_SESSION['role']) ? (string) $_SESSION['role'] : null;
                    $notifCount = (int) $notification->getUnreadCount($uid, $sessionRole);
                    $_SESSION['header_notif_count'] = $notifCount;

                    $_SESSION['header_counts_cached_at'] = $now;
                }
            }
        } catch (Exception $e) {
            // Keep current session counts on error
        }
        ?>
        <!-- Sidebar Overlay -->
        <div id="sidebarOverlay" class="fixed inset-0 bg-black bg-opacity-50 z-40 hidden md:hidden" onclick="toggleSidebar()"></div>

        <!-- Sidebar -->
        <aside id="sidebar" class="app-sidebar fixed left-0 top-0 h-full flex flex-col p-4 gap-2 bg-white dark:bg-slate-900 w-64 border-r border-slate-200/50 dark:border-slate-700/50 z-50 font-inter transform -translate-x-full md:translate-x-0 transition-transform duration-300">
            <?php
            $sidebarRole = $_SESSION['role'] ?? '';
            $sidebarLabels = [
                'lydo'              => ['title' => 'LYDO Admin',        'sub' => 'Youth Programs Office'],
                'sk_chairman'       => ['title' => 'SK Chairman',       'sub' => 'Barangay Youth Chair'],
                'employer'          => ['title' => 'Employer Portal',   'sub' => 'Job Posting Manager'],
                'training_provider' => ['title' => 'Training Provider', 'sub' => 'Program Manager'],
                'youth'             => ['title' => 'Youth Portal',      'sub' => 'My KK Account'],
            ];
            $sidebarTitle = $sidebarLabels[$sidebarRole]['title'] ?? 'Panaon KK';
            $sidebarSub   = $sidebarLabels[$sidebarRole]['sub']   ?? 'Youth Registry';
            ?>
            <div class="flex items-center gap-3 px-2 py-4 mb-6">
                <img src="<?php echo $basePath; ?>/assets/images/logo.svg" alt="Panaon KK logo" class="w-12 h-12 object-contain">
                <div>
                    <h1 class="font-bold text-white leading-tight text-sm"><?php echo htmlspecialchars($sidebarTitle); ?></h1>
                    <p class="text-xs text-slate-500 dark:text-slate-400 font-medium uppercase tracking-widest mt-1"><?php echo htmlspecialchars($sidebarSub); ?></p>
                </div>
            </div>

            <nav class="flex-1 flex flex-col gap-1 overflow-y-auto thin-scrollbar">
                <?php
                $userRole = $_SESSION['role'] ?? 'staff';

                // Role-specific navigation menus
                if ($userRole === 'lydo') {
                    $navItems = [
                        ['name' => 'Dashboard',          'icon' => 'dashboard',          'path' => 'dashboard.php'],
                        ['name' => 'Youth Profiles',     'icon' => 'people',             'path' => 'profiles.php'],
                        ['name' => 'Notifications',      'icon' => 'campaign',           'path' => 'notifications.php'],
                        ['name' => 'Notif. Templates',   'icon' => 'edit_notifications',  'path' => 'notification-templates.php'],
                        ['name' => 'Reports',            'icon' => 'assessment',         'path' => 'reports.php'],
                        ['name' => 'Activity Logs',      'icon' => 'history',            'path' => 'logs.php'],
                        ['name' => 'SK Chairmen',        'icon' => 'supervisor_account', 'path' => 'manage-sk-chairmen.php'],
                        ['name' => 'My Profile',         'icon' => 'person',              'path' => 'account.php'],
                        ['name' => 'My Notifications',   'icon' => 'notifications_active', 'path' => 'my-notifications.php'],
                    ];
                } elseif ($userRole === 'sk_chairman') {
                    $navItems = [
                        ['name' => 'Dashboard',          'icon' => 'dashboard',          'path' => 'dashboard.php'],
                        ['name' => 'My Barangay Youth',  'icon' => 'groups',             'path' => 'sk-barangay-youth.php'],
                        ['name' => 'Verify Youth',       'icon' => 'verified_user',      'path' => 'verify-youth.php'],
                        ['name' => 'Reports',             'icon' => 'assessment',          'path' => 'reports.php'],
                        ['name' => 'My Profile',         'icon' => 'person',              'path' => 'account.php'],
                        ['name' => 'My Notifications',   'icon' => 'notifications_active', 'path' => 'my-notifications.php'],
                    ];
                } elseif ($userRole === 'employer') {
                    $navItems = [
                        ['name' => 'Dashboard',          'icon' => 'dashboard',          'path' => 'dashboard.php'],
                        ['name' => 'Job Opportunities',   'icon' => 'work',               'path' => 'job-openings.php'],
                        ['name' => 'Employment',          'icon' => 'badge',              'path' => 'employment.php'],
                        ['name' => 'Employment Reports', 'icon' => 'assessment',         'path' => 'provider-reports.php'],
                        ['name' => 'My Profile',         'icon' => 'person',              'path' => 'account.php'],
                        ['name' => 'My Notifications',   'icon' => 'notifications_active', 'path' => 'my-notifications.php'],
                    ];
                } elseif ($userRole === 'training_provider') {
                    $navItems = [
                        ['name' => 'Dashboard',          'icon' => 'dashboard',          'path' => 'dashboard.php'],
                        ['name' => 'Training Programs',  'icon' => 'school',             'path' => 'training-programs.php'],
                        ['name' => 'Program Applicants', 'icon' => 'groups',             'path' => 'opportunity-applications.php'],
                        ['name' => 'Training Reports',   'icon' => 'assessment',          'path' => 'provider-reports.php'],
                        ['name' => 'My Profile',         'icon' => 'person',              'path' => 'account.php'],
                        ['name' => 'My Notifications',   'icon' => 'notifications_active', 'path' => 'my-notifications.php'],
                    ];
                } elseif ($userRole === 'youth') {
                    if (!empty($_SESSION['contact_verification_required'])) {
                        $navItems = [
                            ['name' => 'Verify Contacts', 'icon' => 'mark_email_unread', 'path' => 'verify-signup.php'],
                            ['name' => 'Edit Signup', 'icon' => 'edit', 'path' => 'youth-signup.php?edit=1'],
                        ];
                    } elseif (($_SESSION['status'] ?? '') !== 'Active') {
                        $navItems = [
                            ['name' => 'Opportunities',      'icon' => 'work',               'path' => 'opportunities.php'],
                            ['name' => 'My Profile',         'icon' => 'person',             'path' => 'my-profile.php'],
                            ['name' => 'My Notifications',   'icon' => 'notifications_active', 'path' => 'my-notifications.php'],
                        ];
                    } else {
                        $navItems = [
                            ['name' => 'Dashboard',          'icon' => 'dashboard',          'path' => 'dashboard.php'],
                            ['name' => 'My Profile',         'icon' => 'person',             'path' => 'my-profile.php'],
                            ['name' => 'Opportunities',      'icon' => 'work',               'path' => 'opportunities.php'],
                            ['name' => 'My Notifications',   'icon' => 'notifications_active', 'path' => 'my-notifications.php'],
                        ];
                    }
                } else {
                    $navItems = [
                        ['name' => 'Dashboard',          'icon' => 'dashboard',          'path' => 'dashboard.php'],
                        ['name' => 'My Profile',         'icon' => 'person',              'path' => 'account.php'],
                        ['name' => 'My Notifications',   'icon' => 'notifications_active', 'path' => 'my-notifications.php'],
                    ];
                }

                $current_page = basename($_SERVER['PHP_SELF']);
                $basePath = str_replace('\\', '/', dirname(dirname($_SERVER['SCRIPT_NAME'])));
                $basePath = $basePath === '/' ? '' : $basePath;

                foreach ($navItems as $index => $item):
                    $hasSubItems = isset($item['sub_items']);
                    $isActive = $current_page == $item['path'];
                    $isSubActive = false;

                    if ($hasSubItems) {
                        foreach ($item['sub_items'] as $sub) {
                            if ($current_page == $sub['path']) {
                                $isSubActive = true;
                                $isActive = true;
                                break;
                            }
                        }
                    }
                ?>
                    <?php if ($hasSubItems): ?>
                        <div class="flex flex-col">
                            <button onclick="toggleSubmenu('submenu-<?php echo $index; ?>')" class="flex items-center gap-3 px-3 py-2 rounded-lg transition-transform duration-200 hover:translate-x-1 <?php echo ($isActive ? 'sidebar-active' : 'sidebar-inactive'); ?> w-full text-left">
                                <span class="material-symbols-outlined"><?php echo $item['icon']; ?></span>
                                <span class="text-sm flex-1"><?php echo $item['name']; ?></span>
                                <?php if (isset($item['osy_only']) && $item['osy_only']): ?>
                                    <span class="text-[10px] ml-auto bg-orange-200 text-orange-800 px-2 py-0.5 rounded-full font-bold">OSY</span>
                                <?php endif; ?>
                                <span class="material-symbols-outlined text-[16px] transition-transform duration-200" id="icon-submenu-<?php echo $index; ?>"><?php echo $isSubActive ? 'expand_less' : 'expand_more'; ?></span>
                            </button>
                            <div id="submenu-<?php echo $index; ?>" class="<?php echo $isSubActive ? '' : 'hidden'; ?> pl-10 pr-2 py-1 flex flex-col gap-1 mt-1">
                                <?php foreach ($item['sub_items'] as $sub): ?>
                                    <?php $subHref = preg_replace('/\.php(?=$|\?)/', '', $sub['path']); ?>
                                    <a href="<?php echo $basePath; ?>/pages/<?php echo $subHref; ?>" class="text-xs px-3 py-2 rounded-lg transition-colors <?php echo ($current_page == $sub['path'] ? 'text-blue-900 bg-blue-50 font-semibold dark:bg-blue-900/20 dark:text-blue-400' : 'text-slate-500 hover:text-blue-900 hover:bg-slate-50 dark:text-slate-400 dark:hover:bg-slate-800 dark:hover:text-white'); ?>">
                                        <?php echo $sub['name']; ?>
                                    </a>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    <?php else: ?>
                        <?php $itemHref = preg_replace('/\.php(?=$|\?)/', '', $item['path']); ?>
                        <a href="<?php echo $basePath; ?>/pages/<?php echo $itemHref; ?>" class="flex items-center gap-3 px-3 py-2 rounded-lg transition-transform duration-200 hover:translate-x-1 <?php echo ($isActive ? 'sidebar-active' : 'sidebar-inactive'); ?>">
                            <span class="material-symbols-outlined"><?php echo $item['icon']; ?></span>
                            <span class="text-sm"><?php echo $item['name']; ?></span>
                            <?php if (isset($item['osy_only']) && $item['osy_only']): ?>
                                <span class="text-[10px] ml-auto bg-orange-200 text-orange-800 px-2 py-0.5 rounded-full font-bold">OSY</span>
                            <?php endif; ?>
                        </a>
                    <?php endif; ?>
                <?php endforeach; ?>

                <!-- Help Link -->
                <a href="<?php echo $basePath; ?>/pages/help" class="flex items-center gap-3 px-3 py-2 rounded-lg transition-transform duration-200 hover:translate-x-1 mt-2 pt-2 border-t border-slate-200/50 dark:border-slate-700/50 <?php echo ($current_page == 'help.php' ? 'sidebar-active' : 'sidebar-inactive'); ?>">
                    <span class="material-symbols-outlined">help</span>
                    <span class="text-sm">Help Center</span>
                </a>

                <?php if ($userRole === 'lydo'): ?>
                    <a href="<?php echo $basePath; ?>/pages/settings?tab=match-youth" class="flex items-center gap-3 px-3 py-2 rounded-lg transition-transform duration-200 hover:translate-x-1 text-slate-600 dark:text-slate-400 hover:bg-slate-100 dark:hover:bg-slate-800">
                        <span class="material-symbols-outlined text-[20px]">settings</span>
                        <span class="text-sm">Settings</span>
                    </a>
                <?php endif; ?>
                <a href="<?php echo $basePath; ?>/pages/logout.php" class="flex items-center gap-3 px-3 py-2 text-red-600 hover:bg-red-100 dark:hover:bg-red-900/20 rounded-lg hover:translate-x-1 transition-transform duration-200">
                    <span class="material-symbols-outlined text-[20px]">logout</span>
                    <span class="text-sm">Logout</span>
                </a>
            </nav>
        </aside>

        <!-- Top Bar -->
        <div class="app-topbar fixed top-0 left-0 md:left-64 right-0 bg-white dark:bg-slate-900 border-b border-slate-200/50 dark:border-slate-700/50 h-16 flex items-center justify-between px-4 md:px-8 z-40 shadow-sm">
            <div class="flex items-center gap-3 min-w-0">
                <!-- Mobile Menu Button (Now inside Top Bar) -->
                <button id="mobileMenuBtn" aria-label="Toggle menu" aria-expanded="false" class="md:hidden p-2 bg-slate-100 dark:bg-slate-800 text-slate-700 dark:text-slate-300 rounded-lg hover:bg-slate-200 dark:hover:bg-slate-700 transition">
                    <span class="material-symbols-outlined">menu</span>
                </button>
                <div class="flex flex-col justify-center min-w-0">
                    <h2 class="text-base font-bold text-slate-900 dark:text-white truncate leading-tight"><?php echo isset($pageTitle) ? htmlspecialchars($pageTitle) : 'Dashboard'; ?></h2>
                    <?php if (!empty($breadcrumbs) && is_array($breadcrumbs)): ?>
                    <nav aria-label="Breadcrumb" class="hidden sm:flex items-center gap-0.5 text-xs text-slate-400 dark:text-slate-500 leading-tight">
                        <?php foreach ($breadcrumbs as $i => $crumb):
                            $isLast = ($i === count($breadcrumbs) - 1);
                        ?>
                            <?php if ($i > 0): ?>
                            <span class="material-symbols-outlined" style="font-size:12px">chevron_right</span>
                            <?php endif; ?>
                            <?php if (!$isLast && !empty($crumb['url'])): ?>
                            <a href="<?php echo htmlspecialchars($crumb['url']); ?>" class="hover:text-blue-700 dark:hover:text-blue-400 transition truncate"><?php echo htmlspecialchars($crumb['label']); ?></a>
                            <?php else: ?>
                            <span class="text-slate-600 dark:text-slate-300 font-medium truncate"><?php echo htmlspecialchars($crumb['label']); ?></span>
                            <?php endif; ?>
                        <?php endforeach; ?>
                    </nav>
                    <?php endif; ?>
                </div>
            </div>
            <div class="flex items-center gap-4">

                <?php
                $profileHref = match ($userRole) {
                    'youth' => 'my-profile',
                    default => 'account',
                };
                ?>

                <a id="notificationBell" href="<?php echo $basePath; ?>/pages/my-notifications" class="relative inline-flex items-center text-slate-600 dark:text-slate-400 hover:text-blue-900 transition-colors">
                    <span class="material-symbols-outlined">notifications</span>
                    <?php if (!empty($notifCount) && $notifCount > 0): ?>
                        <span data-notification-count class="absolute -top-1 -right-1 bg-red-500 text-white text-[10px] rounded-full w-5 h-5 flex items-center justify-center font-bold shadow-sm border-2 border-white dark:border-slate-900"><?php echo $notifCount > 99 ? '99+' : $notifCount; ?></span>
                    <?php endif; ?>
                </a>
                <div class="flex items-center gap-3 border-l border-slate-200 dark:border-slate-700 pl-4">
                    <a href="<?php echo $basePath; ?>/pages/<?php echo $profileHref; ?>" title="View profile" aria-label="View profile" class="flex items-center gap-3 rounded-xl hover:bg-slate-100 dark:hover:bg-slate-800 transition-colors">
                        <div class="w-10 h-10 rounded-full overflow-hidden bg-blue-100 dark:bg-blue-900 flex items-center justify-center">
                            <?php if ($headerProfileImage): ?>
                                <?php $headerThumbUrl = $basePath . '/api/thumb.php?w=96&src=' . rawurlencode(ltrim($headerProfileImage, '/')); ?>
                                <img src="<?php echo htmlspecialchars($headerThumbUrl); ?>" alt="" decoding="async" fetchpriority="high" class="w-full h-full object-cover">
                            <?php else: ?>
                                <span class="material-symbols-outlined text-blue-900 dark:text-blue-200">account_circle</span>
                            <?php endif; ?>
                        </div>
                        <div class="text-sm hidden sm:block text-left">
                            <p class="font-semibold text-slate-900 dark:text-white"><?php echo htmlspecialchars(User::formatName($_SESSION)); ?></p>
                            <p class="text-xs text-slate-500 dark:text-slate-400"><?php
                                $roleLabels = [
                                    'admin'             => 'Administrator',
                                    'lydo'              => 'LYDO / Administrator',
                                    'sk_chairman'       => 'SK Chairman',
                                    'employer'          => 'Employer',
                                    'training_provider' => 'Training Provider',
                                    'youth'             => 'Youth Member',
                                ];
                                echo $roleLabels[$_SESSION['role'] ?? ''] ?? ucfirst($_SESSION['role'] ?? 'User');
                            ?></p>
                        </div>
                    </a>
                </div>
            </div>
        </div>

        <!-- Main Content -->
        <main class="md:ml-64 pt-24 pb-8 px-4 md:px-8 min-h-screen">
            <div class="app-content max-w-7xl mx-auto">
            <?php endif; ?>

            <script>
                // CSRF Protection Helpers
                function injectCsrfTokens() {
                    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content');
                    const formNonce = document.querySelector('meta[name="form-nonce"]')?.getAttribute('content');
                    if (!csrfToken) return;
                    document.querySelectorAll('form[method="post"], form[method="POST"]').forEach(form => {
                        if (!form.querySelector('input[name="csrf_token"]')) {
                            const input = document.createElement('input');
                            input.type = 'hidden';
                            input.name = 'csrf_token';
                            input.value = csrfToken;
                            form.appendChild(input);
                        }

                        // Inject a server-generated form nonce to help prevent duplicates
                        if (formNonce && !form.querySelector('input[name="form_nonce"]')) {
                            const nonceInput = document.createElement('input');
                            nonceInput.type = 'hidden';
                            nonceInput.name = 'form_nonce';
                            nonceInput.value = formNonce;
                            form.appendChild(nonceInput);
                        }
                    });
                }

                // Debounce helper
                function debounce(fn, wait) {
                    let t;
                    return function(...args) {
                        clearTimeout(t);
                        t = setTimeout(() => fn.apply(this, args), wait);
                    };
                }

                // Initialize password visibility toggles for all password inputs
                function initPasswordToggles(context = document) {
                    // First, bind any existing toggle buttons placed in markup (class: toggle-password-btn)
                    context.querySelectorAll('button.toggle-password-btn').forEach(btn => {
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

                    // For any remaining password inputs without a toggle, create one
                    context.querySelectorAll('input[type="password"]').forEach(input => {
                        if (input.dataset.hasToggle) return;
                        input.dataset.hasToggle = '1';

                        // Ensure the input's container can position absolute elements
                        const wrapper = document.createElement('div');
                        wrapper.style.position = 'relative';
                        input.parentNode.insertBefore(wrapper, input);
                        wrapper.appendChild(input);

                        const btn = document.createElement('button');
                        btn.type = 'button';
                        btn.className = 'absolute right-2 top-1/2 -translate-y-1/2 text-slate-500 hover:text-slate-700';
                        btn.style.background = 'transparent';
                        btn.style.border = 'none';
                        btn.innerHTML = '<span class="material-symbols-outlined">visibility</span>';
                        btn.setAttribute('aria-label', 'Toggle password visibility');
                        wrapper.appendChild(btn);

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
                }

                // Prevent double-submission on forms: disable submit buttons after first submit
                function initFormSubmitGuards(context = document) {
                    context.querySelectorAll('form').forEach(form => {
                        if (form.dataset.submitGuard) return;
                        form.dataset.submitGuard = '1';

                        form.addEventListener('submit', (e) => {
                            if (e.defaultPrevented) return;
                            // If already submitted, block
                            if (form.dataset.submitted === '1') {
                                e.preventDefault();
                                return;
                            }
                            form.dataset.submitted = '1';
                            const submitButtons = Array.from(form.querySelectorAll('button[type="submit"], input[type="submit"]'));
                            form.__spaSubmitButtonStates = submitButtons.map(button => ({
                                button,
                                disabled: button.disabled
                            }));
                            // Disable all submit buttons
                            submitButtons.forEach(btn => {
                                btn.disabled = true;
                                btn.classList.add('opacity-50', 'cursor-not-allowed');
                            });
                        });
                    });
                }

                // Auto-apply filters: bind inputs/selects with debounce to trigger change handlers
                function initAutoFilters(context = document) {
                    context.querySelectorAll('.auto-filter').forEach(el => {
                        if (el.dataset.autoInit) return;
                        el.dataset.autoInit = '1';

                        const handler = debounce(() => {
                            const form = el.closest('form');
                            if (!form) return;
                            // Submit the form (GET forms will update URL and trigger SPA navigation)
                            try {
                                form.requestSubmit();
                            } catch (e) {
                                form.submit();
                            }
                        }, 350);

                        el.addEventListener('input', handler);
                        el.addEventListener('change', handler);
                    });
                }

                // Initialize row action buttons (broadcast/edit/delete) independent of row edit states
                function initRowActions(context = document) {
                    context.querySelectorAll('[data-action="broadcast"]').forEach(btn => {
                        if (btn.dataset.bound) return;
                        btn.dataset.bound = '1';
                        btn.addEventListener('click', (e) => {
                            e.preventDefault();
                            const id = btn.dataset.id;
                            if (!id) return;
                            // Call existing broadcast handler if present
                            if (typeof broadcastRow === 'function') {
                                broadcastRow(id);
                                return;
                            }
                            // Fallback: fetch endpoint
                            fetch(btn.getAttribute('data-href') || window.location.href, {
                                method: 'POST'
                            }).then(r => r.json()).then(console.log).catch(console.error);
                        });
                    });
                }

                // Override global fetch to automatically inject CSRF token and invalidate SWR caches on mutations
                if (!window.originalFetch) {
                    window.originalFetch = window.fetch;
                    window.fetch = function(url, options = {}) {
                        options.method = options.method || 'GET';
                        const method = options.method.toUpperCase();
                        if (method === 'POST') {
                            const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content');
                            if (csrfToken) {
                                options.headers = options.headers || {};
                                if (options.headers instanceof Headers) {
                                    if (!options.headers.has('X-CSRF-Token')) {
                                        options.headers.append('X-CSRF-Token', csrfToken);
                                    }
                                } else if (Array.isArray(options.headers)) {
                                    if (!options.headers.some(h => h[0].toLowerCase() === 'x-csrf-token')) {
                                        options.headers.push(['X-CSRF-Token', csrfToken]);
                                    }
                                } else {
                                    if (!options.headers['X-CSRF-Token'] && !options.headers['x-csrf-token']) {
                                        options.headers['X-CSRF-Token'] = csrfToken;
                                    }
                                }
                                if (options.body instanceof FormData && !options.body.has('csrf_token')) {
                                    options.body.append('csrf_token', csrfToken);
                                }
                            }

                            const targetUrl = (typeof url === 'string' ? url : (url && url.url ? url.url : '')).toLowerCase();
                            if (targetUrl && !targetUrl.includes('push_unread') && !targetUrl.includes('save_push_subscription') && !targetUrl.includes('update_theme')) {
                                if (window.__pageHtmlCache) {
                                    window.__pageHtmlCache.clear();
                                }
                                if (window.__parsedPageCache) {
                                    window.__parsedPageCache.clear();
                                }
                                if (window.swr) {
                                    window.swr.clear('dashboard');
                                    if (targetUrl.includes('opportunit') || targetUrl.includes('match') || targetUrl.includes('apply')) {
                                        window.swr.clear('opportunity');
                                        window.swr.clear('opportunities');
                                        window.swr.clear('provider_reports');
                                        window.swr.clear('opp_apps');
                                    }
                                    if (targetUrl.includes('profile') || targetUrl.includes('verify') || targetUrl.includes('sk')) {
                                        window.swr.clear('profile');
                                        window.swr.clear('sk_');
                                        window.swr.clear('verify_');
                                    }
                                    if (targetUrl.includes('notif')) {
                                        window.swr.clear('notif');
                                    }
                                    if (targetUrl.includes('setting') || targetUrl.includes('sync')) {
                                        window.swr.clear('settings');
                                    }
                                }
                            }
                        }
                        return window.originalFetch(url, options);
                    };
                }

                // Run on initial load
                document.addEventListener('DOMContentLoaded', () => {
                    injectCsrfTokens();
                    initializeResponsiveTables();

                    // Initialize password toggles on initial page load
                    try {
                        initPasswordToggles();
                    } catch (e) {
                        console.warn('Password toggles init failed', e);
                    }
                });

                function toggleSidebar() {
                    const sidebar = document.getElementById('sidebar');
                    const overlay = document.getElementById('sidebarOverlay');
                    if (!sidebar || !overlay) return;

                    const isOpen = !sidebar.classList.toggle('-translate-x-full');
                    overlay.classList.toggle('hidden', !isOpen);
                    const menuButton = document.getElementById('mobileMenuBtn');
                    if (menuButton) {
                        menuButton.setAttribute('aria-expanded', String(isOpen));
                        menuButton.setAttribute('aria-label', 'Toggle menu');
                    }
                }
                document.addEventListener('DOMContentLoaded', () => {
                    document.getElementById('mobileMenuBtn')?.addEventListener('click', toggleSidebar);
                });

                function toggleSubmenu(id) {
                    const el = document.getElementById(id);
                    const icon = document.getElementById('icon-' + id);
                    if (el.classList.contains('hidden')) {
                        el.classList.remove('hidden');
                        icon.textContent = 'expand_less';
                    } else {
                        el.classList.add('hidden');
                        icon.textContent = 'expand_more';
                    }
                }

                // --- Single Page Application (SPA) Logic ---
                var currentSpaController = currentSpaController || null;
                window.__pageHtmlCache = window.__pageHtmlCache || new Map();
                window.__parsedPageCache = window.__parsedPageCache || new Map();
                window.__spaNavEpoch = window.__spaNavEpoch || 0;
                window.__spaGlobalScriptsLoaded = window.__spaGlobalScriptsLoaded || new Set();
                window.__spaPageController = window.__spaPageController || null;
                window.__spaPageSignal = window.__spaPageSignal || null;

                function cleanupSpaPageLifecycle() {
                    if (window.__spaPageController) {
                        try {
                            window.__spaPageController.abort();
                        } catch (e) {}
                    }
                    window.__spaPageController = new AbortController();
                    window.__spaPageSignal = window.__spaPageController.signal;

                    if (window.__spaTrackedCharts && window.__spaTrackedCharts.size > 0) {
                        window.__spaTrackedCharts.forEach(chart => {
                            try {
                                if (chart && typeof chart.destroy === 'function') chart.destroy();
                            } catch (e) {}
                        });
                        window.__spaTrackedCharts.clear();
                    }
                }

                // Initialize lifecycle controller for initial page load too
                if (!window.__spaPageController) {
                    window.__spaPageController = new AbortController();
                    window.__spaPageSignal = window.__spaPageController.signal;
                }

                function normalizeSpaCacheKey(rawUrl) {
                    try {
                        const u = new URL(rawUrl, window.location.origin);
                        u.pathname = u.pathname.replace(/\.php$/, '');
                        return u.href;
                    } catch (e) {
                        return rawUrl;
                    }
                }
                window.__normalizeSpaCacheKey = normalizeSpaCacheKey;

                function extractParsedPage(html, cacheKey) {
                    const parser = new DOMParser();
                    const doc = parser.parseFromString(html, 'text/html');
                    const newMain = doc.querySelector('main');
                    if (!newMain) return null;

                    const newTitle = doc.querySelector('.app-topbar h2') || doc.querySelector('header h2') || doc.querySelector('h2');
                    const newBreadcrumb = doc.querySelector('.app-topbar nav[aria-label="Breadcrumb"]');
                    const parsed = {
                        time: Date.now(),
                        title: doc.title,
                        topbarTitle: newTitle ? newTitle.textContent : null,
                        breadcrumbHtml: newBreadcrumb ? newBreadcrumb.outerHTML : null,
                        mainHtml: newMain.innerHTML
                    };
                    if (cacheKey) {
                        window.__parsedPageCache.set(cacheKey, parsed);
                    }
                    return parsed;
                }

                function nextAnimationFrame() {
                    return new Promise(resolve => requestAnimationFrame(resolve));
                }

                async function navigateTo(url, pushState = true) {
                    const navEpoch = ++window.__spaNavEpoch;
                    window.__spaNavigating = true;

                    // Cancel any ongoing navigation fetch
                    if (currentSpaController) {
                        currentSpaController.abort();
                    }
                    currentSpaController = new AbortController();
                    const signal = currentSpaController.signal;

                    const progressBar = document.getElementById('spa-progress');
                    const normalizedKey = normalizeSpaCacheKey(url);
                    let progressTimer = null;

                    // Immediate 0ms visual feedback in sidebar
                    updateSidebarHighlight(normalizedKey);

                    try {
                        let parsed = window.__parsedPageCache.get(normalizedKey);
                        if (parsed && (Date.now() - parsed.time >= 120000)) {
                            window.__parsedPageCache.delete(normalizedKey);
                            parsed = null;
                        }

                        if (!parsed) {
                            const cachedEntry = window.__pageHtmlCache.get(normalizedKey)
                                || window.__pageHtmlCache.get(new URL(url, window.location.origin).href);
                            let html = null;

                            if (cachedEntry && (Date.now() - cachedEntry.time < 120000)) {
                                try {
                                    html = await cachedEntry.promise;
                                } catch (e) {
                                    html = null;
                                }
                            }

                            if (navEpoch !== window.__spaNavEpoch || signal.aborted) return;

                            if (!html) {
                                progressTimer = setTimeout(() => {
                                    if (navEpoch === window.__spaNavEpoch && progressBar) {
                                        progressBar.style.display = 'block';
                                        progressBar.style.width = '35%';
                                    }
                                }, 80);

                                const fetchPromise = fetch(url, {
                                    signal,
                                    credentials: 'same-origin',
                                    headers: {
                                        'X-Requested-With': 'XMLHttpRequest',
                                        'X-SPA-Nav': '1'
                                    }
                                }).then(r => {
                                    if (!r.ok) throw new Error('Navigation failed: ' + r.status);
                                    return r.text();
                                });

                                window.__pageHtmlCache.set(normalizedKey, { time: Date.now(), promise: fetchPromise });
                                try {
                                    html = await fetchPromise;
                                } catch (err) {
                                    window.__pageHtmlCache.delete(normalizedKey);
                                    throw err;
                                }
                            }

                            if (navEpoch !== window.__spaNavEpoch || signal.aborted) return;
                            parsed = extractParsedPage(html, normalizedKey);
                        } else {
                            // Yield one frame so ultra-rapid sidebar clicks coalesce and never
                            // mount/execute intermediate pages that are immediately superseded.
                            await nextAnimationFrame();
                            if (navEpoch !== window.__spaNavEpoch || signal.aborted) return;
                        }

                        const currentMain = document.querySelector('main');
                        if (parsed && currentMain) {
                            if (progressTimer) { clearTimeout(progressTimer); progressTimer = null; }
                            if (progressBar && progressBar.style.display === 'block') {
                                progressBar.style.width = '80%';
                            }

                            // Clean up previous page's listeners, ApexCharts, and callbacks BEFORE DOM swap
                            cleanupSpaPageLifecycle();

                            // Pause table observer during bulk DOM replacement
                            window.__spaPauseTableObserver = true;
                            currentMain.innerHTML = parsed.mainHtml;
                            window.__spaPauseTableObserver = false;

                            // Update Page Title & Breadcrumbs in Top Bar
                            const currentTitleEl = document.querySelector('.app-topbar h2') || document.querySelector('div.fixed.top-0 h2');
                            if (parsed.topbarTitle && currentTitleEl) {
                                currentTitleEl.textContent = parsed.topbarTitle;
                            }
                            const currentTitleWrap = currentTitleEl ? currentTitleEl.parentElement : null;
                            if (currentTitleWrap) {
                                const oldBreadcrumb = currentTitleWrap.querySelector('nav[aria-label="Breadcrumb"]');
                                if (parsed.breadcrumbHtml) {
                                    const tpl = document.createElement('template');
                                    tpl.innerHTML = parsed.breadcrumbHtml;
                                    const newCrumb = tpl.content.firstElementChild;
                                    if (oldBreadcrumb && newCrumb) {
                                        oldBreadcrumb.replaceWith(newCrumb);
                                    } else if (newCrumb) {
                                        currentTitleWrap.appendChild(newCrumb);
                                    }
                                } else if (oldBreadcrumb) {
                                    oldBreadcrumb.remove();
                                }
                            }

                            document.title = parsed.title;

                            if (pushState) {
                                history.pushState({ url: normalizedKey }, parsed.title, normalizedKey);
                            }

                            updateSidebarHighlight(normalizedKey);
                            executeScripts(currentMain);
                            reinitializeState();
                            window.scrollTo(0, 0);
                        } else {
                            window.location.href = url;
                            return;
                        }
                    } catch (error) {
                        if (error.name === 'AbortError' || navEpoch !== window.__spaNavEpoch) {
                            return;
                        }
                        console.error('SPA Error:', error);
                        window.location.href = url;
                    } finally {
                        if (progressTimer) clearTimeout(progressTimer);
                        if (navEpoch === window.__spaNavEpoch) {
                            window.__spaNavigating = false;
                            if (progressBar && progressBar.style.display === 'block') {
                                progressBar.style.width = '100%';
                                setTimeout(() => {
                                    if (navEpoch === window.__spaNavEpoch) {
                                        progressBar.style.display = 'none';
                                        progressBar.style.width = '0';
                                    }
                                }, 180);
                            }
                            currentSpaController = null;
                        }
                    }
                }
                window.navigateTo = navigateTo;

                // Script Execution Engine: Runs page scripts cleanly and auto-binds them to the page AbortSignal
                function executeScripts(container) {
                    document.querySelectorAll('script[data-spa-injected]').forEach(s => s.remove());
                    window.__spaExecutedScripts = new Set();

                    const singletonFiles = ['match-tooltip.js', 'approval-image-viewer.js'];
                    const pageSignal = window.__spaPageSignal;

                    // Temporarily intercept document/window addEventListener so every listener registered
                    // by the newly mounted page is automatically removed when navigating away.
                    const origDocAdd = Document.prototype.addEventListener;
                    const origWinAdd = Window.prototype.addEventListener;
                    function bindSignalOption(options) {
                        if (!pageSignal) return options;
                        if (options === undefined || options === null) return { signal: pageSignal };
                        if (typeof options === 'boolean') return { capture: options, signal: pageSignal };
                        if (typeof options === 'object' && !options.signal) {
                            return Object.assign({}, options, { signal: pageSignal });
                        }
                        return options;
                    }

                    document.addEventListener = function (type, listener, options) {
                        if (type === 'DOMContentLoaded' && document.readyState !== 'loading' && typeof listener === 'function') {
                            queueMicrotask(() => {
                                if (!pageSignal || !pageSignal.aborted) listener();
                            });
                            return;
                        }
                        return origDocAdd.call(this, type, listener, bindSignalOption(options));
                    };
                    window.addEventListener = function (type, listener, options) {
                        return origWinAdd.call(this, type, listener, bindSignalOption(options));
                    };

                    try {
                        const scripts = container.querySelectorAll('script');
                        scripts.forEach(oldScript => {
                            const isExternal = !!oldScript.src;
                            const scriptKey = isExternal ? 'src:' + oldScript.src : null;

                            if (isExternal && window.__spaExecutedScripts.has(scriptKey)) {
                                return;
                            }
                            if (isExternal) {
                                window.__spaExecutedScripts.add(scriptKey);
                                const isSingleton = singletonFiles.some(name => oldScript.src.includes(name));
                                if (isSingleton && window.__spaGlobalScriptsLoaded.has(scriptKey)) {
                                    return;
                                }
                                if (isSingleton) {
                                    window.__spaGlobalScriptsLoaded.add(scriptKey);
                                }
                            }

                            const newScript = document.createElement('script');
                            newScript.setAttribute('data-spa-injected', '1');
                            Array.from(oldScript.attributes).forEach(attr => {
                                if (attr.name !== 'data-spa-injected') {
                                    newScript.setAttribute(attr.name, attr.value);
                                }
                            });

                            if (oldScript.src) {
                                newScript.src = oldScript.src;
                            } else {
                                let code = oldScript.textContent;
                                code = code.replace(/^(\s*)(const|let)\s+/gm, '$1var ');
                                newScript.textContent = code;
                            }

                            try {
                                document.body.appendChild(newScript);
                            } catch (err) {
                                console.error('SPA script execution error:', err);
                            }
                        });
                    } finally {
                        document.addEventListener = origDocAdd;
                        window.addEventListener = origWinAdd;
                    }
                }

                function reinitializeState() {
                    console.log('SPA: Re-initializing page state...');

                    // Inject CSRF tokens to any newly loaded forms
                    injectCsrfTokens();
                    initializeResponsiveTables();

                    // Check for page-specific inits
                    if (typeof filterProfiles === 'function') filterProfiles();

                    // Initialize common UI helpers
                    try {
                        initPasswordToggles();
                    } catch (e) {
                        console.warn('Password toggles init failed', e);
                    }

                    try {
                        initFormSubmitGuards();
                    } catch (e) {
                        console.warn('Form submit guard init failed', e);
                    }
                    try {
                        initAutoFilters();
                    } catch (e) {
                        console.warn('Auto-filters init failed', e);
                    }
                    try {
                        if (typeof initClientFilters === 'function') {
                            initClientFilters();
                        }
                    } catch (e) {
                        console.warn('Client-filters init failed', e);
                    }
                    try {
                        initRowActions();
                    } catch (e) {
                        console.warn('Row actions init failed', e);
                    }
                }

                function initializeResponsiveTables() {
                    const prevPaused = window.__spaPauseTableObserver;
                    window.__spaPauseTableObserver = true;
                    try {
                        document.querySelectorAll('main table:not(.table-no-stack)').forEach(table => {
                            if (!table.closest('.table-responsive-wrapper')) {
                                const wrapper = document.createElement('div');
                                wrapper.className = 'table-responsive-wrapper';
                                table.parentNode.insertBefore(wrapper, table);
                                wrapper.appendChild(table);
                            }

                            const ths = Array.from(table.querySelectorAll('thead th'));
                            const labels = ths.map(th => {
                                if (th.querySelector('input[type="checkbox"]')) return 'Select';
                                return th.textContent.trim();
                            });
                            table.classList.add('responsive-table');
                            table.querySelectorAll('tbody tr').forEach(row => {
                                if (row.dataset.respInit === '1' || row.classList.contains('skeleton-row')) return;
                                row.dataset.respInit = '1';
                                row.querySelectorAll('td').forEach((cell, index) => {
                                    if (cell.hasAttribute('colspan')) return;
                                    if (cell.querySelector('input[type="checkbox"]') && !cell.textContent.trim()) {
                                        cell.classList.add('table-checkbox');
                                        cell.dataset.label = 'Select';
                                        return;
                                    }
                                    const label = labels[index] || '';
                                    if (label && !cell.dataset.label) {
                                        cell.dataset.label = label;
                                    }
                                    if (/action/i.test(label) || cell.querySelector('button, a[href*="edit"], a[href*="detail"]')) {
                                        cell.classList.add('table-actions');
                                    }
                                });
                            });
                        });
                    } finally {
                        window.__spaPauseTableObserver = prevPaused;
                    }
                }

                if (typeof window !== 'undefined' && window.MutationObserver && !window.__tableObserverInitialized) {
                    window.__tableObserverInitialized = true;
                    let tableRafScheduled = false;
                    const scheduleResponsiveTables = () => {
                        if (tableRafScheduled) return;
                        tableRafScheduled = true;
                        requestAnimationFrame(() => {
                            tableRafScheduled = false;
                            initializeResponsiveTables();
                        });
                    };
                    const tableObserver = new MutationObserver((mutations) => {
                        if (window.__spaPauseTableObserver) return;
                        for (const m of mutations) {
                            for (const node of m.addedNodes) {
                                if (node.nodeType !== 1) continue;
                                const tag = node.tagName;
                                if (tag === 'TR' || tag === 'TABLE' || tag === 'TBODY' || (node.querySelector && node.querySelector('table'))) {
                                    scheduleResponsiveTables();
                                    return;
                                }
                            }
                        }
                    });
                    document.addEventListener('DOMContentLoaded', () => {
                        initializeResponsiveTables();
                        const main = document.querySelector('main');
                        if (main) {
                            tableObserver.observe(main, { childList: true, subtree: true });
                        }
                    });
                    if (document.readyState === 'interactive' || document.readyState === 'complete') {
                        initializeResponsiveTables();
                    }
                }

                function updateSidebarHighlight(url) {
                    const links = document.querySelectorAll('aside nav a');
                    const urlObj = new URL(url, window.location.origin);
                    const normalizedPath = urlObj.pathname.replace(/\.php$/, '');

                    links.forEach(link => {
                        const linkUrl = new URL(link.href, window.location.origin);
                        const linkPath = linkUrl.pathname.replace(/\.php$/, '');

                        if (linkPath.length > 1 && (normalizedPath === linkPath || normalizedPath.startsWith(linkPath + '/'))) {
                            link.classList.add('sidebar-active');
                            link.classList.remove('sidebar-inactive');
                        } else {
                            link.classList.remove('sidebar-active');
                            link.classList.add('sidebar-inactive');
                        }
                    });
                }

                document.addEventListener('click', (e) => {
                    const link = e.target.closest('a');
                    if (!link || !link.href || e.ctrlKey || e.shiftKey || e.metaKey || e.button !== 0) return;
                    if (link.hasAttribute('data-confirm')) return;

                    const url = new URL(link.href, window.location.origin);
                    if (url.origin === window.location.origin && !link.hasAttribute('download') && link.target !== '_blank') {
                        const path = url.pathname.toLowerCase();
                        const isAppPage = (path.endsWith('.php') || path.includes('/pages/'))
                            && !path.includes('logout')
                            && !path.includes('login')
                            && !path.includes('export-')
                            && !path.includes('provider-document')
                            && !path.includes('youth-document')
                            && !path.includes('/api/')
                            && !path.includes('/uploads/');
                        if (isAppPage) {
                            e.preventDefault();
                            navigateTo(link.href);
                            if (!document.getElementById('sidebar')?.classList.contains('-translate-x-full')) {
                                toggleSidebar();
                            }
                        }
                    }
                });

                window.addEventListener('popstate', (e) => {
                    navigateTo(window.location.href, false);
                });

                // Intercept Form Submissions
                document.addEventListener('submit', async (e) => {
                    const form = e.target;
                    if (!(form instanceof HTMLFormElement)
                        || e.defaultPrevented
                        || form.dataset.noAjax === 'true'
                        || form.dataset.spaSubmitting === 'true') return;

                    const submitter = e.submitter;
                    const method = (submitter && submitter.formMethod || form.method || 'get').toUpperCase();
                    const target = submitter && submitter.formTarget || form.target;
                    if (!['GET', 'POST'].includes(method) || (target && target.toLowerCase() !== '_self')) return;

                    const url = new URL(
                        submitter && submitter.formAction || form.action || window.location.href,
                        window.location.href
                    );
                    const isAppPage = url.pathname.endsWith('.php') || url.pathname.includes('/pages/');
                    if (url.origin !== window.location.origin || !isAppPage
                        || url.pathname.toLowerCase().includes('/api/')
                        || url.pathname.toLowerCase().includes('logout')) return;

                    e.preventDefault();
                    form.dataset.spaSubmitting = 'true';
                    const formData = new FormData(form);
                    if (submitter && submitter.name) {
                        formData.append(submitter.name, submitter.value);
                    }

                    const requestUrl = new URL(url.href);
                    const options = {
                        method,
                        credentials: 'same-origin',
                        headers: {
                            'X-Requested-With': 'XMLHttpRequest',
                            'X-SPA-Nav': '1',
                            'Accept': 'text/html'
                        }
                    };
                    if (method === 'GET') {
                        const params = new URLSearchParams(requestUrl.search);
                        formData.forEach((value, name) => {
                            params.append(name, typeof File !== 'undefined' && value instanceof File ? value.name : value);
                        });
                        requestUrl.search = params.toString();
                    } else {
                        options.body = formData;
                    }

                    if (window.__pageHtmlCache) window.__pageHtmlCache.clear();
                    if (window.__parsedPageCache) window.__parsedPageCache.clear();

                    const progressBar = document.getElementById('spa-progress');
                    if (progressBar) {
                        progressBar.style.display = 'block';
                        progressBar.style.width = '30%';
                    }

                    if (currentSpaController) currentSpaController.abort();
                    currentSpaController = new AbortController();
                    const signal = currentSpaController.signal;
                    window.__spaNavigating = true;
                    options.signal = signal;
                    const submitButtons = Array.from(form.querySelectorAll('button[type="submit"], input[type="submit"], button:not([type])'));
                    const guardedStates = form.__spaSubmitButtonStates;
                    const previousDisabledState = submitButtons.map((button, index) => {
                        const guardedButton = guardedStates && guardedStates.find(state => state.button === button);
                        return guardedButton ? guardedButton.disabled : button.disabled;
                    });
                    submitButtons.forEach(button => {
                        button.disabled = true;
                        button.setAttribute('aria-busy', 'true');
                    });

                    try {
                        const response = await fetch(requestUrl.href, options);
                        const contentDisposition = response.headers.get('content-disposition') || '';
                        const contentType = response.headers.get('content-type') || '';
                        if (contentDisposition.toLowerCase().includes('attachment')) {
                            if (!response.ok) throw new Error('The requested download could not be created.');
                            const blob = await response.blob();
                            const downloadUrl = URL.createObjectURL(blob);
                            const downloadLink = document.createElement('a');
                            const filenameMatch = contentDisposition.match(/filename\*?=(?:UTF-8''|")?([^";]+)/i);
                            downloadLink.href = downloadUrl;
                            downloadLink.download = filenameMatch
                                ? decodeURIComponent(filenameMatch[1].replace(/"/g, ''))
                                : 'download';
                            downloadLink.hidden = true;
                            document.body.appendChild(downloadLink);
                            downloadLink.click();
                            downloadLink.remove();
                            setTimeout(() => URL.revokeObjectURL(downloadUrl), 1000);
                            return;
                        }

                        if (contentType.includes('application/json')) {
                            const result = await response.json();
                            if (!response.ok || result.success === false) {
                                throw new Error(result.message || 'The form could not be submitted. Please try again.');
                            }
                            if (result.redirect) {
                                await navigateTo(new URL(result.redirect, response.url).href);
                            } else if (result.message && typeof window.customAlert === 'function') {
                                window.customAlert(result.message, 'Done', 'check_circle');
                            }
                            return;
                        }

                        if (!response.ok) throw new Error('The form could not be submitted. Please try again.');
                        if (progressBar) progressBar.style.width = '70%';

                        const html = await response.text();
                        const doc = new DOMParser().parseFromString(html, 'text/html');
                        const newMain = doc.querySelector('main');
                        const currentMain = document.querySelector('main');
                        if (!newMain || !currentMain) {
                            throw new Error('The server response could not be displayed. Please try again.');
                        }

                        cleanupSpaPageLifecycle();
                        window.__spaPauseTableObserver = true;
                        currentMain.innerHTML = newMain.innerHTML;
                        window.__spaPauseTableObserver = false;
                        document.title = doc.title;

                        const newTitleEl = doc.querySelector('.app-topbar h2') || doc.querySelector('header h2') || doc.querySelector('h2');
                        const currentTitleEl = document.querySelector('.app-topbar h2') || document.querySelector('div.fixed.top-0 h2');
                        if (newTitleEl && currentTitleEl) currentTitleEl.textContent = newTitleEl.textContent;

                        const titleWrap = currentTitleEl ? currentTitleEl.parentElement : null;
                        if (titleWrap) {
                            const oldBreadcrumb = titleWrap.querySelector('nav[aria-label="Breadcrumb"]');
                            const newBreadcrumb = doc.querySelector('.app-topbar nav[aria-label="Breadcrumb"]');
                            if (newBreadcrumb) {
                                if (oldBreadcrumb) {
                                    oldBreadcrumb.replaceWith(newBreadcrumb.cloneNode(true));
                                } else {
                                    titleWrap.appendChild(newBreadcrumb.cloneNode(true));
                                }
                            } else if (oldBreadcrumb) {
                                oldBreadcrumb.remove();
                            }
                        }

                        const finalUrl = response.url;
                        if (finalUrl !== window.location.href) {
                            history.pushState({ url: finalUrl }, doc.title, finalUrl);
                        }

                        updateSidebarHighlight(finalUrl);
                        executeScripts(currentMain);
                        reinitializeState();
                        const finalPath = new URL(finalUrl, window.location.href).pathname;
                        if (finalPath !== window.location.pathname) window.scrollTo(0, 0);
                    } catch (error) {
                        window.__spaPauseTableObserver = false;
                        if (error.name !== 'AbortError') {
                            console.error('SPA Form Error:', error);
                            if (typeof window.customAlert === 'function') {
                                window.customAlert(error.message || 'Unable to submit the form. Please try again.', 'Action failed', 'error');
                            } else {
                                window.alert(error.message || 'Unable to submit the form. Please try again.');
                            }
                            delete form.dataset.submitted;
                        }
                    } finally {
                        delete form.dataset.spaSubmitting;
                        if (form.isConnected) {
                            delete form.dataset.submitted;
                            submitButtons.forEach((button, index) => {
                                button.disabled = previousDisabledState[index];
                                button.removeAttribute('aria-busy');
                                if (!previousDisabledState[index]) {
                                    button.classList.remove('opacity-50', 'cursor-not-allowed');
                                }
                            });
                            delete form.__spaSubmitButtonStates;
                        }
                        if (currentSpaController && currentSpaController.signal === signal) {
                            window.__spaNavigating = false;
                            if (progressBar) {
                                progressBar.style.width = '100%';
                                setTimeout(() => {
                                    if (!currentSpaController || currentSpaController.signal === signal) {
                                        progressBar.style.display = 'none';
                                        progressBar.style.width = '0';
                                    }
                                }, 500);
                            }
                            currentSpaController = null;
                        }
                    }
                });
            </script>