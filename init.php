<?php

/**
 * Application Autoloader & Initializer
 * 
 * This file loads all necessary classes and sets up the application
 */

// Load configuration
require_once __DIR__ . '/config/database.php';

$performanceDiagnosticsEnabled = filter_var(
    getenv('PERF_DIAGNOSTICS') ?: 'false',
    FILTER_VALIDATE_BOOLEAN
);
$performanceRequestStartedAt = $performanceDiagnosticsEnabled ? microtime(true) : null;
$performancePath = strtolower(parse_url($_SERVER['SCRIPT_NAME'] ?? '', PHP_URL_PATH) ?: '');
$performanceBufferExcludedPaths = [
    '/api/thumb.php',
    '/api/download_attachment.php',
    '/pages/provider-document.php',
    '/pages/youth-document.php',
    '/pages/export-applications.php',
    '/pages/export-provider-report.php',
];
if ($performanceDiagnosticsEnabled && !in_array($performancePath, $performanceBufferExcludedPaths, true)) {
    ob_start();
}

// Load all classes
require_once __DIR__ . '/Classes/Database.php';
require_once __DIR__ . '/Classes/User.php';
require_once __DIR__ . '/Classes/OSYProfile.php';
require_once __DIR__ . '/Classes/Opportunity.php';
require_once __DIR__ . '/Classes/Matching.php';
require_once __DIR__ . '/Classes/MatchingSyncQueue.php';
require_once __DIR__ . '/Classes/Notification.php';
require_once __DIR__ . '/Classes/AuditLog.php';
require_once __DIR__ . '/Classes/Report.php';
require_once __DIR__ . '/Classes/PanaonYouthProfilingExport.php';
require_once __DIR__ . '/Classes/Location.php';
require_once __DIR__ . '/Classes/Dashboard.php';
require_once __DIR__ . '/Classes/Cache.php';
if (is_file(__DIR__ . '/vendor/autoload.php')) {
    require_once __DIR__ . '/vendor/autoload.php';
}
require_once __DIR__ . '/Classes/UploadStorage.php';
require_once __DIR__ . '/Classes/PushNotificationService.php';

function renderDatabaseStartupError(string $message, array $context = []): void
{
    $host = htmlspecialchars($context['host'] ?? DB_HOST ?? 'unknown');
    $port = htmlspecialchars((string)($context['port'] ?? DB_PORT ?? '3306'));
    $database = htmlspecialchars($context['database'] ?? DB_NAME ?? 'unknown');
    $sslMode = htmlspecialchars($context['ssl_mode'] ?? (DB_SSL_MODE ?: 'disabled'));
    $sslVerify = htmlspecialchars((string)($context['ssl_verify_server_cert'] ?? (DB_SSL_VERIFY_SERVER_CERT ? 'true' : 'false')));
    $envHost = getenv('DB_HOST') !== false ? 'set' : 'not set';
    $envName = getenv('DB_NAME') !== false ? 'set' : 'not set';

    http_response_code(503);
    header('Content-Type: text/html; charset=utf-8');
    echo '<!DOCTYPE html>';
    echo '<html lang="en">';
    echo '<head><meta charset="utf-8"><title>Database Connection Error</title><style>body{font-family:Arial,sans-serif;line-height:1.5;margin:2rem;color:#1f2937;}code{background:#f3f4f6;padding:0.1rem 0.35rem;border-radius:4px;} .box{border:1px solid #e5e7eb;border-radius:8px;padding:1rem 1.25rem;background:#fff7ed;} .muted{color:#6b7280;}</style></head>';
    echo '<body><h1>Database Connection Error</h1><div class="box"><p>The application could not connect to the MySQL server.</p><p><strong>Details:</strong> ' . htmlspecialchars($message) . '</p><ul><li><strong>Host:</strong> ' . $host . '</li><li><strong>Port:</strong> ' . $port . '</li><li><strong>Database:</strong> ' . $database . '</li><li><strong>SSL mode:</strong> ' . $sslMode . '</li><li><strong>SSL verify:</strong> ' . $sslVerify . '</li><li><strong>Environment DB_HOST:</strong> ' . $envHost . '</li><li><strong>Environment DB_NAME:</strong> ' . $envName . '</li></ul><p class="muted">If this deployment is using Aiven for MySQL, verify that the service allows public connections and that Render’s outbound IPs are allowed in the Aiven firewall or allowlist.</p></div></body></html>';
    exit;
}

// Initialize database connection
try {
    $database = new Database(DB_HOST, DB_USER, DB_PASS, DB_NAME, DB_PORT, DB_CHARSET);
} catch (Exception $e) {
    if (strpos($e->getMessage(), 'Unknown database') !== false) {
        require_once __DIR__ . '/create_db.php';
        $database = new Database(DB_HOST, DB_USER, DB_PASS, DB_NAME, DB_PORT, DB_CHARSET);
    } else {
        renderDatabaseStartupError($e->getMessage(), [
            'host' => DB_HOST,
            'port' => DB_PORT,
            'database' => DB_NAME,
            'ssl_mode' => DB_SSL_MODE ?: 'disabled',
            'ssl_verify_server_cert' => DB_SSL_VERIFY_SERVER_CERT ? 'true' : 'false',
        ]);
    }
}

if ($performanceDiagnosticsEnabled) {
    register_shutdown_function(static function () use ($database, $performanceRequestStartedAt): void {
        if (headers_sent()) {
            return;
        }

        $metrics = $database->getPerformanceMetrics();
        $appDuration = round((microtime(true) - $performanceRequestStartedAt) * 1000, 2);
        header(sprintf(
            'Server-Timing: app;dur=%.2f, dbconn;dur=%.2f, dbquery;dur=%.2f, dbcount;desc="%d"',
            $appDuration,
            $metrics['connection_ms'],
            $metrics['query_ms'],
            $metrics['query_count']
        ));
    });
}

require_once __DIR__ . '/includes/schema_updates.php';
ensureApplicationSchemaUpdated($database);

// Initialize core classes
$user = new User($database);
$user->restoreRememberedLogin();
$auditLog = new AuditLog($database);

// Load RBAC helpers
require_once __DIR__ . '/includes/access_control.php';

// CSRF Protection Functions
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

function getCsrfToken()
{
    return $_SESSION['csrf_token'] ?? '';
}

function validateCsrfToken(string $token): bool
{
    return isset($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], $token);
}

function validateFormNonce(string $nonce): bool
{
    if ($nonce === '') {
        return false;
    }

    $noncePool = $_SESSION['form_nonce_pool'] ?? [];
    if (is_array($noncePool) && isset($noncePool[$nonce])) {
        return true;
    }

    return isset($_SESSION['form_nonce']) && hash_equals((string) $_SESSION['form_nonce'], $nonce);
}

// FORM NONCE: keep a single nonce per page render, but store it in a pool so the same page
// can render header/meta values and hidden form values without accidentally invalidating the
// submission token on unrelated page renders. This prevents duplicate submissions without false
// "invalid form submission" failures caused by a shared global token.
function getFormNonce()
{
    if (!isset($_SESSION['form_nonce_pool']) || !is_array($_SESSION['form_nonce_pool'])) {
        $_SESSION['form_nonce_pool'] = [];
    }

    if (empty($_SESSION['form_nonce_page'])) {
        try {
            $_SESSION['form_nonce_page'] = bin2hex(random_bytes(16));
        } catch (Exception $e) {
            $_SESSION['form_nonce_page'] = bin2hex(openssl_random_pseudo_bytes(16));
        }
    }

    $nonce = (string) $_SESSION['form_nonce_page'];
    $_SESSION['form_nonce_pool'][$nonce] = time();
    $_SESSION['form_nonce'] = $nonce;

    return $nonce;
}

// Consume the form nonce: return true if valid and prevent reuse.
// Also accepts a valid CSRF token as fallback for deployed environments where
// sessions may be briefly disrupted between page load and form submit.
function consumeFormNonce(string $nonce): bool
{
    if (empty($nonce)) {
        // No nonce posted — check CSRF token fallback
        $csrfPosted = $_POST['csrf_token'] ?? '';
        return !empty($csrfPosted)
            && isset($_SESSION['csrf_token'])
            && hash_equals((string) $_SESSION['csrf_token'], (string) $csrfPosted);
    }

    if (isset($_SESSION['form_nonce_pool']) && is_array($_SESSION['form_nonce_pool']) && isset($_SESSION['form_nonce_pool'][(string) $nonce])) {
        unset($_SESSION['form_nonce_pool'][(string) $nonce]);
        unset($_SESSION['form_nonce_page']);
        unset($_SESSION['form_nonce']);
        return true;
    }

    if (isset($_SESSION['form_nonce']) && hash_equals((string) $_SESSION['form_nonce'], (string) $nonce)) {
        unset($_SESSION['form_nonce']);
        unset($_SESSION['form_nonce_page']);
        return true;
    }

    // Nonce was posted but not found in session (session disruption fallback)
    $csrfPosted = $_POST['csrf_token'] ?? '';
    if (!empty($csrfPosted) && isset($_SESSION['csrf_token']) && hash_equals((string) $_SESSION['csrf_token'], (string) $csrfPosted)) {
        return true;
    }

    return false;
}

// Global CSRF Verification for POST requests
// Exclude public pages from CSRF validation
// Uses multiple strategies to detect public pages regardless of URL structure or .php extension visibility
$publicPageSlugs = ['youth-login', 'lydo-login', 'sk-login', 'provider-login', 'peso-login', 'tesda-login', 'employer-login', 'training-provider-login', 'login', 'youth-signup', 'provider-registration', 'password-reset', 'forgot-password', 'verify-otp', 'verify-signup'];

$serverPhpSelf = $_SERVER['PHP_SELF'] ?? '';
$serverRequestMethod = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$serverRequestUri = $_SERVER['REQUEST_URI'] ?? '';

// Build a combined string of all server path hints to check against
$uriPath = (string) parse_url($serverRequestUri, PHP_URL_PATH);
$allPathHints = strtolower($serverPhpSelf . '|' . $uriPath . '|' . ($_GET['page'] ?? '') . '|' . ($_GET['route'] ?? ''));

$isPublicPage = false;
foreach ($publicPageSlugs as $slug) {
    if (strpos($allPathHints, $slug) !== false) {
        $isPublicPage = true;
        break;
    }
}

$currentPage = basename($serverPhpSelf);
$requestPage = basename($uriPath);
$normalizePageName = static function ($page): string {
    $page = (string) $page;
    $path = parse_url($page, PHP_URL_PATH);
    $name = strtolower(basename(str_replace('\\', '/', is_string($path) && $path !== '' ? $path : $page)));
    return $name !== '' && strpos($name, '.') === false ? $name . '.php' : $name;
};
$requestPageNames = array_unique(array_map($normalizePageName, [
    $currentPage,
    $requestPage,
    $_GET['page'] ?? '',
    $_GET['route'] ?? '',
]));

if (
    !empty($_SESSION['contact_verification_required'])
    && ($_SESSION['role'] ?? '') === User::ROLE_YOUTH
) {
    $contactVerificationAllowedPages = [
        'help.php',
        'logout.php',
        'verify-signup.php',
        'youth-signup.php',
    ];
    if (!array_intersect($requestPageNames, $contactVerificationAllowedPages)) {
        $isApiRequest = strpos($uriPath, '/api/') !== false || strpos($serverPhpSelf, '/api/') !== false;
        if ($isApiRequest) {
            http_response_code(403);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['success' => false, 'message' => 'Verify your contact information before continuing.']);
            exit;
        }

        $verifyPage = strpos($serverPhpSelf, '/pages/') !== false
            ? 'verify-signup.php'
            : 'pages/verify-signup.php';
        header('Location: ' . $verifyPage);
        exit;
    }
}

if (
    ($_SESSION['role'] ?? '') === User::ROLE_YOUTH
    && ($_SESSION['status'] ?? '') === 'Pending'
    && empty($_SESSION['contact_verification_required'])
) {
    $isApiRequest = strpos($uriPath, '/api/') !== false || strpos($serverPhpSelf, '/api/') !== false;
    if ($isApiRequest) {
        $pendingYouthAllowedApis = [
            'apply_to_opportunity.php',
            'download_attachment.php',
            'get_my_profile.php',
            'get_my_profile_data.php',
            'get_notifications_data.php',
            'get_opportunities_data.php',
            'mark_all_notifications_read.php',
            'mark_notification_read.php',
            'push_config.php',
            'push_unread_notifications.php',
            'remove_push_subscription.php',
            'save_push_subscription.php',
            'thumb.php',
        ];
        if (!in_array(basename($uriPath), $pendingYouthAllowedApis, true)) {
            http_response_code(403);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['success' => false, 'message' => 'This feature is available after SK approval.']);
            exit;
        }
    } else {
        $pendingYouthAllowedPages = [
            'dashboard.php',
            'help.php',
            'logout.php',
            'my-notifications.php',
            'my-profile.php',
            'opportunities.php',
            'youth-document.php',
        ];
        if (
            !array_intersect($requestPageNames, $pendingYouthAllowedPages)
        ) {
            $opportunitiesPage = strpos($serverPhpSelf, '/pages/') !== false
                ? 'opportunities.php'
                : 'pages/opportunities.php';
            header('Location: ' . $opportunitiesPage);
            exit;
        }
    }
}

if ($serverRequestMethod === 'POST' && !$isPublicPage) {
    $csrfCandidates = [];
    if (isset($_SERVER['HTTP_X_CSRF_TOKEN'])) {
        $csrfCandidates[] = $_SERVER['HTTP_X_CSRF_TOKEN'];
    }
    if (function_exists('getallheaders')) {
        $headers = getallheaders();
        foreach ($headers as $name => $value) {
            if (strtolower((string) $name) === 'x-csrf-token' && is_string($value)) {
                $csrfCandidates[] = $value;
            }
        }
    }

    if (isset($_POST['csrf_token']) && is_string($_POST['csrf_token'])) {
        $csrfCandidates[] = $_POST['csrf_token'];
    }

    $contentType = $_SERVER['CONTENT_TYPE'] ?? $_SERVER['HTTP_CONTENT_TYPE'] ?? '';
    if (stripos($contentType, 'application/json') !== false) {
        // Cache the raw body globally so API files that require init.php can still read it
        if (!isset($GLOBALS['_RAW_INPUT'])) {
            $GLOBALS['_RAW_INPUT'] = file_get_contents('php://input');
        }
        $input = json_decode($GLOBALS['_RAW_INPUT'], true);
        if (is_array($input) && isset($input['csrf_token']) && is_string($input['csrf_token'])) {
            $csrfCandidates[] = $input['csrf_token'];
        }
    }

    $formNonce = $_POST['form_nonce'] ?? '';
    $hasValidCsrfToken = false;
    foreach ($csrfCandidates as $candidate) {
        if (is_string($candidate) && validateCsrfToken($candidate)) {
            $hasValidCsrfToken = true;
            break;
        }
    }
    $hasValidFormNonce = is_string($formNonce) && validateFormNonce($formNonce);

    if (!$hasValidCsrfToken && !$hasValidFormNonce) {
        http_response_code(403);
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'message' => 'CSRF validation failed.']);
        exit;
    }
}

// Check for forced password reset redirect
if (
    isset($_SESSION['user_id'])
    && ($_SESSION['role'] ?? '') !== 'youth'
    && !empty($_SESSION['temp_password_required'])
) {
    $isApi = (strpos($serverRequestUri, '/api/') !== false || strpos($serverPhpSelf, '/api/') !== false);

    $isPasswordResetPage = $currentPage === 'password-reset.php' || $requestPage === 'password-reset.php';
    $isLogoutPage = $currentPage === 'logout.php' || $requestPage === 'logout.php';

    if (!$isPasswordResetPage && !$isLogoutPage && !$isApi) {
        $inPagesDir = (strpos($serverPhpSelf, '/pages/') !== false);
        if ($inPagesDir) {
            header('Location: password-reset.php');
        } else {
            header('Location: pages/password-reset.php');
        }
        exit;
    }
}

// Automatically ensure instant background prefetch script is present on all HTML pages for all users
if (PHP_SAPI !== 'cli') {
    ob_start(function ($buffer) {
        if ($buffer === '' || stripos($buffer, '</body>') === false || stripos($buffer, 'instant-prefetch.js') !== false) {
            return $buffer;
        }

        $scriptDir = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? ''));
        $base = ($scriptDir === '/' || $scriptDir === '.') ? '' : preg_replace('#/(pages|api)$#', '', $scriptDir);
        $scriptTag = "\n<script src=\"" . htmlspecialchars($base, ENT_QUOTES, 'UTF-8') . "/assets/js/instant-prefetch.js?v=2\" defer></script>\n</body>";

        return str_ireplace('</body>', $scriptTag, $buffer);
    });
}
