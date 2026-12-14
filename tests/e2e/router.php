<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli-server' || getenv('PANAON_E2E_TEST') !== '1') {
    http_response_code(404);
    exit("Not found.\n");
}

$testDatabaseName = getenv('TEST_DATABASE_NAME') ?: '';
$confirmedDatabaseName = getenv('TEST_CONFIRM_DATABASE') ?: '';
$host = strtolower((string) ($_SERVER['HTTP_HOST'] ?? ''));

if (
    !preg_match('/^[A-Za-z0-9_]+_test$/i', $testDatabaseName)
    || !hash_equals($testDatabaseName, $confirmedDatabaseName)
    || !preg_match('/^(127\.0\.0\.1|localhost|\[::1\])(?::\d+)?$/', $host)
) {
    http_response_code(404);
    exit("Not found.\n");
}

$path = (string) parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
if (preg_match('#^/__test/login/(lydo|sk_chairman|youth|employer|training_provider)$#', $path, $matches)) {
    require_once dirname(__DIR__, 2) . '/init.php';

    if (!hash_equals($testDatabaseName, (string) DB_NAME)) {
        http_response_code(404);
        exit("Not found.\n");
    }

    $accounts = [
        'lydo' => ['demo_lydo', 'lydo'],
        'sk_chairman' => ['demo_sk_baga', 'sk_chairman'],
        'youth' => ['demo_youth_beatriz', 'youth'],
        'employer' => ['demo_employer_agri', 'employer'],
        'training_provider' => ['demo_training_skills', 'training_provider'],
    ];
    [$username, $role] = $accounts[$matches[1]];
    $account = $database->fetchOne(
        'SELECT id, username, email, first_name, last_name, fullname, role, status, barangay, image_path, temp_password_required
         FROM users WHERE username = ? AND role = ? AND status = ? AND is_active = 1 LIMIT 1',
        [$username, $role, 'Active'],
        'sss'
    );

    if (!$account) {
        http_response_code(404);
        exit("Synthetic test account not found. Run the E2E test command to seed the confirmed test database.\n");
    }

    $user->forceLoginUser($account);
    header('Location: /pages/dashboard.php', true, 303);
    exit;
}

if (preg_match('#^/pages/([A-Za-z0-9_-]+)$#', $path, $matches)) {
    $page = dirname(__DIR__, 2) . '/pages/' . $matches[1] . '.php';
    if (is_file($page)) {
        $_SERVER['SCRIPT_NAME'] = '/pages/' . $matches[1] . '.php';
        $_SERVER['SCRIPT_FILENAME'] = $page;
        require $page;
        return true;
    }
}

return false;
