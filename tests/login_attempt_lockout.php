<?php

require_once __DIR__ . '/../Classes/Database.php';
require_once __DIR__ . '/../Classes/User.php';

class LoginAttemptLockoutTestDatabase extends Database
{
    public array $users = [];
    public array $attempts = [];
    public int $userLookups = 0;

    public function __construct()
    {
    }

    public function fetchOne(string $query, array $params = [], string $types = ''): ?array
    {
        if (strpos($query, 'FROM login_attempts') !== false) {
            $attempt = $this->attempts[$params[0]] ?? null;
            return $attempt
                ? ['failed_attempts' => $attempt['failed_attempts'], 'locked_until' => $attempt['locked_until']]
                : null;
        }

        if (strpos($query, 'FROM users WHERE username =') !== false) {
            $this->userLookups++;
            foreach ($this->users as $user) {
                if ($user['username'] === $params[0]) {
                    return $user;
                }
            }
        }

        return null;
    }

    public function execute(string $query, array $params = [], string $types = ''): int
    {
        if (strpos($query, 'INSERT INTO login_attempts') !== false) {
            $key = $params[0];
            $attempt = $this->attempts[$key] ?? ['failed_attempts' => 0, 'locked_until' => null];
            $lockTime = $attempt['locked_until'] ? strtotime($attempt['locked_until']) : false;

            if ($lockTime !== false && $lockTime <= time()) {
                $attempt = ['failed_attempts' => 1, 'locked_until' => null];
            } elseif ($lockTime !== false && $lockTime > time()) {
                // A concurrent request already established the active lockout.
            } else {
                $attempt['failed_attempts']++;
                if ($attempt['failed_attempts'] >= 5) {
                    $attempt['locked_until'] = date('Y-m-d H:i:s', time() + 900);
                }
            }
            $this->attempts[$key] = $attempt;
            return 1;
        }

        if (strpos($query, 'DELETE FROM login_attempts') !== false) {
            unset($this->attempts[$params[0]]);
        }

        return 1;
    }
}

function assertLoginAttemptLockout(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

$database = new LoginAttemptLockoutTestDatabase();
$database->users[] = [
    'id' => 7,
    'username' => 'lockout-test',
    'email' => '',
    'password' => password_hash('Valid-Test-Password-123!', PASSWORD_DEFAULT),
    'fullname' => 'Lockout Test',
    'role' => 'youth',
    'is_active' => 1,
    'status' => 'Active',
];
$user = new User($database);
$_SERVER['REMOTE_ADDR'] = '192.0.2.10';
$_SERVER['HTTP_USER_AGENT'] = 'Test browser on test device';
$roles = [
    [User::ROLE_YOUTH],
    [User::ROLE_LYDO],
    [User::ROLE_SK_CHAIRMAN],
    [User::ROLE_EMPLOYER],
    [User::ROLE_TRAINING_PROVIDER],
];

foreach ($roles as $index => $role) {
    $_SESSION = [];
    $result = $user->login('lockout-test', 'wrong-password', $role);
    assertLoginAttemptLockout(empty($result['success']), 'Wrong passwords must be rejected.');
    if ($index < 4) {
        assertLoginAttemptLockout(
            $result['message'] === 'Wrong username or password.',
            'The first four failures should not lock the device.'
        );
    } else {
        assertLoginAttemptLockout(
            strpos($result['message'], '15 minutes') !== false,
            'The fifth failure should start the 15-minute lockout.'
        );
    }
}

$lookupsBeforeLockoutRetry = $database->userLookups;
$_SESSION = [];
$blocked = $user->login('lockout-test', 'Valid-Test-Password-123!', [User::ROLE_YOUTH]);
assertLoginAttemptLockout(
    empty($blocked['success']) && strpos($blocked['message'], '15 minutes') !== false,
    'The active lockout must reject even the correct password.'
);
assertLoginAttemptLockout(
    $database->userLookups === $lookupsBeforeLockoutRetry,
    'A locked device must be rejected before credentials are checked.'
);

$_SERVER['HTTP_USER_AGENT'] = 'Different test device';
$_SESSION = [];
$differentDevice = $user->login('lockout-test', 'wrong-password', [User::ROLE_YOUTH]);
assertLoginAttemptLockout(
    $differentDevice['message'] === 'Wrong username or password.',
    'A different device context should have an independent attempt counter.'
);

$_SERVER['HTTP_USER_AGENT'] = 'Test browser on test device';
$originalAttemptKey = array_key_first($database->attempts);
$database->attempts[$originalAttemptKey]['locked_until'] = date('Y-m-d H:i:s', time() - 1);
$_SESSION = [];
$afterCooldown = $user->login('lockout-test', 'wrong-password', [User::ROLE_YOUTH]);
assertLoginAttemptLockout(
    $afterCooldown['message'] === 'Wrong username or password.'
        && $database->attempts[$originalAttemptKey]['failed_attempts'] === 1
        && $database->attempts[$originalAttemptKey]['locked_until'] === null,
    'After the cooldown expires, the device should receive a fresh five-attempt allowance.'
);

echo "Login attempt lockout checks passed.\n";
