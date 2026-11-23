<?php

/**
 * Application Autoloader & Initializer
 * 
 * This file loads all necessary classes and sets up the application
 */

// Load configuration
require_once __DIR__ . '/config/database.php';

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

try {
    $database->initializeSchema(__DIR__ . '/database_dump.sql');

    $database->execute(
        "CREATE TABLE IF NOT EXISTS `attachments` (
            `id` int(11) NOT NULL AUTO_INCREMENT,
            `entity_type` enum('notification') NOT NULL,
            `entity_id` int(11) NOT NULL,
            `original_name` varchar(255) NOT NULL,
            `stored_name` varchar(255) NOT NULL,
            `mime_type` varchar(100) NOT NULL,
            `file_size` int(11) NOT NULL,
            `uploaded_by` int(11) NOT NULL,
            `recipient_user_id` int(11) DEFAULT NULL,
            `created_at` datetime DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (`id`),
            KEY `idx_attachment_entity` (`entity_type`,`entity_id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );
    $attachmentColumns = $database->fetchAll("SHOW COLUMNS FROM `attachments`");
    $hasRecipientUserId = false;
    foreach ($attachmentColumns as $column) {
        if (($column['Field'] ?? '') === 'recipient_user_id') {
            $hasRecipientUserId = true;
            break;
        }
    }
    if (!$hasRecipientUserId) {
        $database->execute("ALTER TABLE `attachments` ADD COLUMN `recipient_user_id` int(11) DEFAULT NULL AFTER `uploaded_by`");
    }

    $schemaLockFile = __DIR__ . '/.schema_upgraded';
    if (!file_exists($schemaLockFile)) {
        $notificationColumns = $database->fetchAll("SHOW COLUMNS FROM `notifications`");
    $notificationType = '';
    foreach ($notificationColumns as $column) {
        if (($column['Field'] ?? '') === 'recipient_type') {
            $notificationType = (string) ($column['Type'] ?? '');
            break;
        }
    }
    if ($notificationType === '') {
        throw new RuntimeException('The notifications table is missing recipient_type.');
    }
    if (stripos($notificationType, "'Role'") === false) {
        $database->execute(
            "ALTER TABLE `notifications`
             MODIFY COLUMN `recipient_type` ENUM('All','OSY','Specific','Role') DEFAULT 'All'"
        );
    }
    $database->execute(
        "CREATE TABLE IF NOT EXISTS `notification_role_recipients` (
            `notification_id` int(11) NOT NULL,
            `role` varchar(32) NOT NULL,
            PRIMARY KEY (`notification_id`, `role`),
            KEY `idx_notification_role` (`role`),
            CONSTRAINT `fk_notification_role_notification`
                FOREIGN KEY (`notification_id`) REFERENCES `notifications` (`id`) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );
    $database->execute(
        "CREATE TABLE IF NOT EXISTS `attachments` (
            `id` int(11) NOT NULL AUTO_INCREMENT,
            `entity_type` enum('notification') NOT NULL,
            `entity_id` int(11) NOT NULL,
            `original_name` varchar(255) NOT NULL,
            `stored_name` varchar(255) NOT NULL,
            `mime_type` varchar(100) NOT NULL,
            `file_size` int(11) NOT NULL,
            `uploaded_by` int(11) NOT NULL,
            `recipient_user_id` int(11) DEFAULT NULL,
            `created_at` datetime DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (`id`),
            KEY `idx_attachment_entity` (`entity_type`,`entity_id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );
    $database->execute(
        "CREATE TABLE IF NOT EXISTS `matching_score_sync_queue` (
            `work_key` varchar(32) NOT NULL,
            `generation` bigint unsigned NOT NULL DEFAULT 1,
            `requested_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (`work_key`),
            KEY `idx_matching_sync_requested` (`requested_at`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );
    $database->execute(
        "CREATE TABLE IF NOT EXISTS `push_notification_deliveries` (
            `notification_id` int(11) NOT NULL,
            `user_id` int(11) NOT NULL,
            `status` enum('processing','sent') NOT NULL DEFAULT 'processing',
            `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (`notification_id`, `user_id`),
            KEY `idx_push_delivery_user` (`user_id`, `status`),
            CONSTRAINT `fk_push_delivery_notification`
                FOREIGN KEY (`notification_id`) REFERENCES `notifications` (`id`) ON DELETE CASCADE,
            CONSTRAINT `fk_push_delivery_user`
                FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );
    $database->execute(
        "CREATE TABLE IF NOT EXISTS `notification_groups` (
            `id` int(11) NOT NULL AUTO_INCREMENT,
            `name` varchar(255) NOT NULL,
            `created_by` int(11) NOT NULL,
            `created_at` timestamp DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (`id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );
    $database->execute(
        "CREATE TABLE IF NOT EXISTS `group_members` (
            `group_id` int(11) NOT NULL,
            `osy_id` int(11) NOT NULL,
            PRIMARY KEY (`group_id`, `osy_id`),
            CONSTRAINT `fk_group_members_group`
                FOREIGN KEY (`group_id`) REFERENCES `notification_groups` (`id`) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );
    $database->execute(
        "CREATE TABLE IF NOT EXISTS `notification_group_users` (
            `group_id` int(11) NOT NULL,
            `user_id` int(11) NOT NULL,
            PRIMARY KEY (`group_id`, `user_id`),
            KEY `idx_notification_group_user` (`user_id`),
            CONSTRAINT `fk_notification_group_user_group`
                FOREIGN KEY (`group_id`) REFERENCES `notification_groups` (`id`) ON DELETE CASCADE,
            CONSTRAINT `fk_notification_group_user_user`
                FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );
        @file_put_contents($schemaLockFile, '1');
    }
} catch (Exception $e) {
    die('Database Initialization Error: ' . $e->getMessage());
}

try {
    $database->execute(
        "CREATE TABLE IF NOT EXISTS `application_migrations` (
            `migration_key` varchar(100) NOT NULL,
            `applied_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (`migration_key`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );

    $migrationStarted = false;
    try {
        if (!$database->beginTransaction()) {
            throw new RuntimeException('Unable to start the profile account-link migration.');
        }
        $migrationStarted = true;
        $migrationInserted = $database->execute(
            "INSERT IGNORE INTO `application_migrations` (`migration_key`) VALUES (?)",
            ['clear_non_youth_profile_account_links'],
            's'
        );
        if ($migrationInserted > 0) {
            $database->execute(
                "UPDATE `osy_profiles` p
                 JOIN `users` u ON u.id = p.created_by
                 SET p.created_by = NULL
                 WHERE COALESCE(u.role, '') <> 'youth'"
            );
        }
        if (!$database->commit()) {
            throw new RuntimeException('Unable to commit the profile account-link migration.');
        }
        $migrationStarted = false;
    } catch (Throwable $e) {
        if ($migrationStarted) {
            $database->rollback();
        }
        throw $e;
    }
} catch (Throwable $e) {
    die('Database Initialization Error: ' . $e->getMessage());
}

// Notification schema is required by every inbox and unread-count query.
// Keep these guarantees outside .schema_upgraded because that lock may exist
// while a deployment is upgraded with new notification features.
try {
    $notificationColumns = $database->fetchAll("SHOW COLUMNS FROM `notifications`");
    foreach ($notificationColumns as $column) {
        if (($column['Field'] ?? '') === 'type' && stripos((string) ($column['Type'] ?? ''), "'AI_Credit'") === false) {
            $database->execute(
                "ALTER TABLE `notifications`
                 MODIFY COLUMN `type`
                 ENUM('Opportunity','Match','System','Reminder','AI_Credit') DEFAULT 'System'"
            );
        }
        if (($column['Field'] ?? '') === 'recipient_type' && stripos((string) ($column['Type'] ?? ''), "'Role'") === false) {
            $database->execute(
                "ALTER TABLE `notifications`
                 MODIFY COLUMN `recipient_type`
                 ENUM('All','OSY','Specific','Role') DEFAULT 'All'"
            );
        }
    }
    $database->execute(
        "CREATE TABLE IF NOT EXISTS `notification_reads` (
            `id` int(11) NOT NULL AUTO_INCREMENT,
            `notification_id` int(11) NOT NULL,
            `user_id` int(11) NOT NULL,
            `read_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (`id`),
            UNIQUE KEY `uniq_notification_user` (`notification_id`, `user_id`),
            KEY `idx_notification` (`notification_id`),
            KEY `idx_user` (`user_id`),
            FOREIGN KEY (`notification_id`) REFERENCES `notifications`(`id`) ON DELETE CASCADE,
            FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );
} catch (Throwable $notificationSchemaError) {
    error_log('Unable to verify notification schema: ' . $notificationSchemaError);
}

try {
    $database->execute(
        "CREATE TABLE IF NOT EXISTS `user_remember_tokens` (
            `id` int(11) NOT NULL AUTO_INCREMENT,
            `user_id` int(11) NOT NULL,
            `selector` char(32) NOT NULL,
            `validator_hash` varchar(255) NOT NULL,
            `expires_at` datetime NOT NULL,
            `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
            `last_used_at` datetime DEFAULT NULL,
            PRIMARY KEY (`id`),
            UNIQUE KEY `uniq_user_remember_selector` (`selector`),
            KEY `idx_user_remember_user` (`user_id`),
            KEY `idx_user_remember_expiry` (`expires_at`),
            CONSTRAINT `fk_user_remember_tokens_user`
                FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );
} catch (Throwable $rememberTokenSchemaError) {
    error_log('Unable to create remembered-login token schema: ' . $rememberTokenSchemaError);
    die('Database Initialization Error: ' . $rememberTokenSchemaError->getMessage());
}

// Run migrations silently
// if (file_exists(__DIR__ . '/migrate.php')) {
//     require_once __DIR__ . '/migrate.php';
// }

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
