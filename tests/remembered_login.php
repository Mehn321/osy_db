<?php

require_once __DIR__ . '/../Classes/Database.php';
require_once __DIR__ . '/../Classes/User.php';

class RememberedLoginTestDatabase extends Database
{
    public array $users = [];
    public array $tokens = [];
    public array $trustedDevices = [];
    public array $queries = [];
    public ?array $otpCode = null;
    public array $loginAttempts = [];
    private int $nextTokenId = 1;

    public function __construct()
    {
    }

    public function fetchOne(string $query, array $params = [], string $types = ''): ?array
    {
        $this->queries[] = [$query, $params, $types];
        if (strpos($query, 'FROM login_attempts') !== false) {
            $attempt = $this->loginAttempts[$params[0]] ?? null;
            return $attempt
                ? ['failed_attempts' => $attempt['failed_attempts'], 'locked_until' => $attempt['locked_until']]
                : null;
        }

        if (strpos($query, 'FROM user_remember_tokens r') !== false) {
            $token = $this->tokens[$params[0]] ?? null;
            if (!$token) {
                return null;
            }

            $user = $this->users[$token['user_id']] ?? [];
            unset($user['id']);
            return array_merge($token, $user);
        }

        if (strpos($query, 'FROM user_2fa_codes') !== false) {
            return $this->otpCode;
        }

        if (strpos($query, 'FROM users WHERE username =') !== false) {
            foreach ($this->users as $user) {
                if ($user['username'] === $params[0]) {
                    return $user;
                }
            }
        }

        if (strpos($query, 'SELECT id, role FROM users WHERE id =') !== false) {
            $userId = (int) ($params[0] ?? 0);
            return $this->users[$userId] ?? null;
        }

        return null;
    }

    public function fetchAll(string $query, array $params = [], string $types = ''): array
    {
        $this->queries[] = [$query, $params, $types];
        if (strpos($query, 'FROM user_trusted_devices') !== false) {
            return array_values(array_filter(
                $this->trustedDevices,
                static fn(array $device): bool => $device['user_id'] === (int) ($params[0] ?? 0)
            ));
        }
        return [];
    }

    public function execute(string $query, array $params = [], string $types = ''): int
    {
        $this->queries[] = [$query, $params, $types];

        if (strpos($query, 'INSERT INTO login_attempts') !== false) {
            $key = $params[0];
            $attempt = $this->loginAttempts[$key] ?? ['failed_attempts' => 0, 'locked_until' => null];
            $lockTime = $attempt['locked_until'] ? strtotime($attempt['locked_until']) : false;
            if ($lockTime !== false && $lockTime <= time()) {
                $attempt = ['failed_attempts' => 1, 'locked_until' => null];
            } elseif ($lockTime === false) {
                $attempt['failed_attempts']++;
            }
            $this->loginAttempts[$key] = $attempt;
            return 1;
        }

        if (strpos($query, 'DELETE FROM login_attempts') !== false) {
            unset($this->loginAttempts[$params[0]]);
            return 1;
        }

        if (strpos($query, 'INSERT INTO user_remember_tokens') !== false) {
            [$userId, $selector, $validatorHash, $expiresAt] = $params;
            $this->tokens[$selector] = [
                'id' => $this->nextTokenId++,
                'user_id' => $userId,
                'selector' => $selector,
                'validator_hash' => $validatorHash,
                'expires_at' => date('Y-m-d H:i:s', $expiresAt),
            ];
            return 1;
        }

        if (strpos($query, 'INSERT INTO user_trusted_devices') !== false) {
            [$userId, $tokenHash, $deviceLabel, $ipAddress, $expiresAt] = $params;
            $this->trustedDevices[] = [
                'id' => count($this->trustedDevices) + 1,
                'user_id' => (int) $userId,
                'token_hash' => $tokenHash,
                'device_label' => $deviceLabel,
                'ip_address' => $ipAddress,
                'expires_at' => date('Y-m-d H:i:s', $expiresAt),
            ];
            return 1;
        }

        if (strpos($query, 'UPDATE user_remember_tokens') !== false) {
            [$selector, $validatorHash, $expiresAt, $tokenId, $oldSelector] = $params;
            $token = $this->tokens[$oldSelector] ?? null;
            if (!$token || $token['id'] !== $tokenId) {
                return 0;
            }

            unset($this->tokens[$oldSelector]);
            $token['selector'] = $selector;
            $token['validator_hash'] = $validatorHash;
            $token['expires_at'] = date('Y-m-d H:i:s', $expiresAt);
            $this->tokens[$selector] = $token;
            return 1;
        }

        if (strpos($query, 'DELETE FROM user_remember_tokens WHERE selector =') !== false) {
            unset($this->tokens[$params[0]]);
            return 1;
        }

        if (strpos($query, 'DELETE FROM user_remember_tokens WHERE id =') !== false) {
            foreach ($this->tokens as $selector => $token) {
                if ($token['id'] === $params[0]) {
                    unset($this->tokens[$selector]);
                    return 1;
                }
            }
            return 0;
        }

        if (strpos($query, 'DELETE FROM user_remember_tokens WHERE user_id =') !== false && strpos($query, 'expires_at <= NOW()') !== false) {
            foreach ($this->tokens as $selector => $token) {
                if ($token['user_id'] === $params[0] && strtotime($token['expires_at']) <= time()) {
                    unset($this->tokens[$selector]);
                }
            }
            return 1;
        }

        if (strpos($query, 'DELETE FROM user_remember_tokens WHERE user_id =') !== false) {
            foreach ($this->tokens as $selector => $token) {
                if ($token['user_id'] === $params[0]) {
                    unset($this->tokens[$selector]);
                }
            }
            return 1;
        }

        return 1;
    }
}

function assertRememberedLogin(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function rememberedLoginTestUser(): array
{
    return [
        'id' => 17,
        'username' => 'remember-test',
        'email' => 'remember-test@example.test',
        'email_verified_at' => '2025-01-01 00:00:00',
        'phone' => '',
        'phone_verified_at' => null,
        'password' => password_hash('Valid-Test-Password-123!', PASSWORD_DEFAULT),
        'fullname' => 'Remember Test',
        'role' => 'youth',
        'is_active' => 1,
        'status' => 'Active',
        'barangay' => 'Poblacion',
        'image_path' => 'uploads/profiles/remember-test.jpg',
        'official_provider_key' => null,
        'temp_password_required' => 0,
    ];
}

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

$database = new RememberedLoginTestDatabase();
$database->users[17] = rememberedLoginTestUser();
$user = new User($database);
$_SESSION = [];
$_COOKIE = [];

$login = $user->login('remember-test', 'Valid-Test-Password-123!', ['youth'], true, true);
assertRememberedLogin(!empty($login['success']), 'Direct login should succeed when Remember me is selected.');
assertRememberedLogin(
    ($_SESSION['image_path'] ?? '') === 'uploads/profiles/remember-test.jpg'
        && !empty($_SESSION['_image_cached']),
    'Direct login should reuse the profile image already returned by its user lookup.'
);
assertRememberedLogin(count($database->tokens) === 1, 'Direct login should create one persistent-login token.');
$issuedToken = reset($database->tokens);
assertRememberedLogin(
    preg_match('/^[a-f0-9]{32}$/', $issuedToken['selector']) === 1
        && strlen($issuedToken['validator_hash']) >= 50,
    'Persistent-login storage should contain a selector and a hash, not the browser validator.'
);

$noRememberDatabase = new RememberedLoginTestDatabase();
$noRememberDatabase->users[17] = rememberedLoginTestUser();
$noRememberUser = new User($noRememberDatabase);
$oldSelector = bin2hex(random_bytes(16));
$oldValidator = bin2hex(random_bytes(32));
$noRememberDatabase->tokens[$oldSelector] = [
    'id' => 80,
    'user_id' => 17,
    'selector' => $oldSelector,
    'validator_hash' => password_hash($oldValidator, PASSWORD_DEFAULT),
    'expires_at' => date('Y-m-d H:i:s', time() + 3600),
];
$_SESSION = [];
$_COOKIE['remember_login'] = $oldSelector . ':' . $oldValidator;
$noRememberLogin = $noRememberUser->login('remember-test', 'Valid-Test-Password-123!', ['youth'], true, false);
assertRememberedLogin(!empty($noRememberLogin['success']), 'Login without Remember me should still succeed.');
assertRememberedLogin(
    $noRememberDatabase->tokens === [],
    'An unchecked Remember me option should revoke any remembered login on the current browser.'
);

$_SESSION = [];
$tokenCountBeforeRestore = count($database->tokens);
$selector = bin2hex(random_bytes(16));
$validator = bin2hex(random_bytes(32));
$validatorHash = password_hash($validator, PASSWORD_DEFAULT);
$database->tokens[$selector] = [
    'id' => 50,
    'user_id' => 17,
    'selector' => $selector,
    'validator_hash' => $validatorHash,
    'expires_at' => date('Y-m-d H:i:s', time() + 3600),
];
$_COOKIE['remember_login'] = $selector . ':' . $validator;
$user->restoreRememberedLogin();
assertRememberedLogin(($_SESSION['user_id'] ?? null) === 17, 'A valid remembered-login token should restore the authenticated session.');
assertRememberedLogin(
    ($_SESSION['image_path'] ?? '') === 'uploads/profiles/remember-test.jpg'
        && !empty($_SESSION['_image_cached']),
    'Remembered login should reuse the profile image already returned by its user lookup.'
);
$rotatedToken = null;
foreach ($database->tokens as $storedToken) {
    if ($storedToken['id'] === 50) {
        $rotatedToken = $storedToken;
        break;
    }
}
assertRememberedLogin(
    !isset($database->tokens[$selector])
        && count($database->tokens) === $tokenCountBeforeRestore + 1
        && $rotatedToken !== null
        && $rotatedToken['selector'] !== $selector
        && $rotatedToken['validator_hash'] !== $validatorHash,
    'Restoring a session should rotate the stored selector and validator hash.'
);

$_SESSION = [];
$expiredSelector = bin2hex(random_bytes(16));
$expiredValidator = bin2hex(random_bytes(32));
$database->tokens[$expiredSelector] = [
    'id' => 51,
    'user_id' => 17,
    'selector' => $expiredSelector,
    'validator_hash' => password_hash($expiredValidator, PASSWORD_DEFAULT),
    'expires_at' => date('Y-m-d H:i:s', time() - 60),
];
$_COOKIE['remember_login'] = $expiredSelector . ':' . $expiredValidator;
$user->restoreRememberedLogin();
assertRememberedLogin(!isset($_SESSION['user_id']), 'An expired remembered-login token must not restore a session.');
assertRememberedLogin(!isset($database->tokens[$expiredSelector]), 'An expired token should be deleted from storage.');

$_SESSION = ['pending_auth' => ['user' => ['id' => 17]]];
$_COOKIE = [];
$queriesBeforePendingCheck = count($database->queries);
$user->restoreRememberedLogin();
assertRememberedLogin(
    count($database->queries) === $queriesBeforePendingCheck,
    'A pending OTP login must not be replaced by an old remembered-login cookie.'
);

$_SESSION = [
    'pending_auth' => [
        'user' => [
            'id' => 17,
            'username' => 'remember-test',
            'fullname' => 'Remember Test',
            'email' => 'remember-test@example.test',
            'role' => 'youth',
            'status' => 'Active',
            'barangay' => 'Poblacion',
            'temp_password_required' => 0,
        ],
        'login_role' => 'youth',
        'remember_login' => true,
    ],
];
$_COOKIE = [];
$completePendingLogin = new ReflectionMethod(User::class, 'completeLoginSessionFromPendingAuth');
$completePendingLogin->setAccessible(true);
$existingTokenCount = count($database->tokens);
$completePendingLogin->invoke($user);
assertRememberedLogin(($_SESSION['user_id'] ?? null) === 17, 'OTP completion should establish the authenticated session.');
assertRememberedLogin(
    count($database->tokens) === $existingTokenCount + 1,
    'OTP completion should issue a persistent-login token when the login preference was selected.'
);

$_SESSION = [
    'pending_auth' => [
        'user' => [
            'id' => 17,
            'username' => 'remember-test',
            'fullname' => 'Remember Test',
            'email' => 'remember-test@example.test',
            'role' => 'youth',
            'status' => 'Active',
            'barangay' => 'Poblacion',
            'image_path' => 'uploads/profiles/remember-test.jpg',
            'temp_password_required' => 0,
        ],
        'login_role' => 'youth',
        'remember_login' => false,
    ],
];
$_POST = [];
$database->otpCode = [
    'id' => 91,
    'otp_hash' => password_hash('654321', PASSWORD_DEFAULT),
    'expires_at' => date('Y-m-d H:i:s', time() + 600),
    'attempts' => 0,
];
$verifiedOtpLogin = $user->verifyEmailOtpForPendingLogin('654321');
assertRememberedLogin(
    !empty($verifiedOtpLogin['success'])
        && $user->isLoggedIn()
        && ($_SESSION['role'] ?? '') === 'youth'
        && isset($_SESSION['_status_checked_at'])
        && !isset($_SESSION['pending_auth']),
    'A valid login OTP should establish a complete authenticated session and clear pending auth.'
);
assertRememberedLogin(
    count($database->trustedDevices) === 0,
    'An unchecked trust-device option must not register the browser as trusted.'
);

$expectedTrustedDeviceCount = 0;
foreach (User::LOGIN_ROLES as $role) {
    $database->users[17]['role'] = $role;
    $_SESSION = [
        'pending_auth' => [
            'user' => [
                'id' => 17,
                'username' => 'remember-test',
                'fullname' => 'Remember Test',
                'email' => 'remember-test@example.test',
                'role' => $role,
                'status' => 'Active',
                'barangay' => 'Poblacion',
                'temp_password_required' => 0,
            ],
            'login_role' => $role,
            'remember_login' => false,
        ],
    ];
    $database->otpCode = [
        'id' => 92,
        'otp_hash' => password_hash('654321', PASSWORD_DEFAULT),
        'expires_at' => date('Y-m-d H:i:s', time() + 600),
        'attempts' => 0,
    ];

    $verifiedTrustedDeviceLogin = $user->verifyEmailOtpForPendingLogin('654321', true);
    $expectedTrustedDeviceCount++;
    $trustedDevice = end($database->trustedDevices);
    $trustedDeviceExpiresAt = strtotime($trustedDevice['expires_at'] ?? '');
    assertRememberedLogin(
        !empty($verifiedTrustedDeviceLogin['success'])
            && count($database->trustedDevices) === $expectedTrustedDeviceCount
            && $trustedDevice['user_id'] === 17
            && $trustedDeviceExpiresAt !== false
            && abs($trustedDeviceExpiresAt - (time() + (90 * 86400))) <= 2,
        'A successful OTP with trust enabled must persist a trusted device for role ' . $role . '.'
    );
}

$trustedDeviceToken = str_repeat('t', 64);
$database->trustedDevices[] = [
    'id' => count($database->trustedDevices) + 1,
    'user_id' => 17,
    'token_hash' => password_hash($trustedDeviceToken, PASSWORD_DEFAULT),
];
$_COOKIE['td_token'] = $trustedDeviceToken;
$knownLoginContext = new ReflectionMethod(User::class, 'isKnownLoginContext');
assertRememberedLogin(
    $knownLoginContext->invoke($user, 17, '127.0.0.1', 'Test browser'),
    'A persisted trusted-device token should make the login context known.'
);

$_SESSION = [];
$revokedSelector = bin2hex(random_bytes(16));
$revokedValidator = bin2hex(random_bytes(32));
$database->tokens[$revokedSelector] = [
    'id' => 52,
    'user_id' => 17,
    'selector' => $revokedSelector,
    'validator_hash' => password_hash($revokedValidator, PASSWORD_DEFAULT),
    'expires_at' => date('Y-m-d H:i:s', time() + 3600),
];
$database->users[17]['status'] = 'Suspended';
$_COOKIE['remember_login'] = $revokedSelector . ':' . $revokedValidator;
$user->restoreRememberedLogin();
assertRememberedLogin(!isset($_SESSION['user_id']), 'A suspended account must not be restored from a persistent-login token.');
assertRememberedLogin(!isset($database->tokens[$revokedSelector]), 'A token for a suspended account should be revoked.');

$database->users[17]['status'] = 'Active';
$logoutSelector = bin2hex(random_bytes(16));
$logoutValidator = bin2hex(random_bytes(32));
$database->tokens[$logoutSelector] = [
    'id' => 53,
    'user_id' => 17,
    'selector' => $logoutSelector,
    'validator_hash' => password_hash($logoutValidator, PASSWORD_DEFAULT),
    'expires_at' => date('Y-m-d H:i:s', time() + 3600),
];
$_SESSION = ['user_id' => 17];
$_COOKIE['remember_login'] = $logoutSelector . ':' . $logoutValidator;
$user->logout();
assertRememberedLogin(!isset($database->tokens[$logoutSelector]), 'Logout should revoke the current browser’s persistent-login token.');

echo "Remembered-login checks passed.\n";
