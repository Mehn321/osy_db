<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit("Not found.\n");
}

$databaseName = getenv('TEST_DATABASE_NAME') ?: '';
$confirmation = getenv('TEST_CONFIRM_DATABASE') ?: '';
$password = getenv('TEST_DEMO_PASSWORD') ?: '';

if (!preg_match('/^[A-Za-z0-9_]+_test$/i', $databaseName)) {
    fwrite(STDERR, "TEST_DATABASE_NAME must end in _test.\n");
    exit(2);
}
if ($confirmation === '' || !hash_equals($databaseName, $confirmation)) {
    fwrite(STDERR, "TEST_CONFIRM_DATABASE must exactly match TEST_DATABASE_NAME.\n");
    exit(2);
}
if (
    strlen($password) < 12
    || !preg_match('/[A-Z]/', $password)
    || !preg_match('/[a-z]/', $password)
    || !preg_match('/\d/', $password)
    || !preg_match('/[^a-zA-Z0-9]/', $password)
) {
    fwrite(STDERR, "TEST_DEMO_PASSWORD must satisfy the demo password requirements.\n");
    exit(2);
}

putenv('DB_NAME=' . $databaseName);
require_once dirname(__DIR__, 2) . '/config/database.php';

if (!hash_equals($databaseName, (string) DB_NAME)) {
    fwrite(STDERR, "The configured database name does not match the confirmed test database.\n");
    exit(2);
}
if (!in_array(strtolower((string) DB_HOST), ['localhost', '127.0.0.1', '::1'], true)) {
    fwrite(STDERR, "End-to-end tests only allow a local database host.\n");
    exit(2);
}

echo "Test target approved: local database '{$databaseName}'.\n";
