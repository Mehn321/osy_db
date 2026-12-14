<?php

require_once __DIR__ . '/../Classes/Database.php';
require_once __DIR__ . '/../Classes/User.php';
require_once __DIR__ . '/../includes/access_control.php';

class ProviderLoginRoleTestDatabase extends Database
{
    private array $user;

    public function __construct(array $user)
    {
        $this->user = $user;
    }

    public function fetchOne(string $query, array $params = [], string $types = ''): ?array
    {
        return $this->user['username'] === ($params[0] ?? null) ? $this->user : null;
    }
}

function assertProviderLoginRole(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function providerLoginTestUser(string $role, string $providerKey): array
{
    return [
        'id' => 1,
        'username' => 'provider-test',
        'email' => 'provider@example.test',
        'password' => password_hash('Valid-Test-Password-123!', PASSWORD_DEFAULT),
        'fullname' => 'Provider Test',
        'role' => $role,
        'is_active' => 1,
        'status' => 'Active',
        'barangay' => null,
        'official_provider_key' => $providerKey,
        'temp_password_required' => 0,
    ];
}

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

$_SESSION = [];
$pesoAccountOnTesdaPage = (new User(new ProviderLoginRoleTestDatabase(
    providerLoginTestUser(User::ROLE_EMPLOYER, 'peso')
)))->login('provider-test', 'Valid-Test-Password-123!', [User::ROLE_TRAINING_PROVIDER]);
assertProviderLoginRole(
    empty($pesoAccountOnTesdaPage['success']),
    'A PESO account must not authenticate with the TESDA role allowlist.'
);

$_SESSION = [];
$tesdaAccountOnPesoPage = (new User(new ProviderLoginRoleTestDatabase(
    providerLoginTestUser(User::ROLE_TRAINING_PROVIDER, 'tesda')
)))->login('provider-test', 'Valid-Test-Password-123!', [User::ROLE_EMPLOYER]);
assertProviderLoginRole(
    empty($tesdaAccountOnPesoPage['success']),
    'A TESDA account must not authenticate with the PESO role allowlist.'
);

assertProviderLoginRole(
    getLoginPageForRole(User::ROLE_EMPLOYER) === 'peso-login.php',
    'PESO role routing must use the PESO login page.'
);
assertProviderLoginRole(
    getLoginPageForRole(User::ROLE_TRAINING_PROVIDER) === 'tesda-login.php',
    'TESDA role routing must use the TESDA login page.'
);
assertProviderLoginRole(
    getLoginPageForRole(User::ROLE_LYDO) === 'lydo-login.php',
    'LYDO role routing must use the LYDO login page.'
);
assertProviderLoginRole(
    getLoginPageForRole(User::ROLE_SK_CHAIRMAN) === 'sk-login.php',
    'SK Chairman role routing must use the SK login page.'
);
assertProviderLoginRole(
    getLoginPageForRole(User::ROLE_YOUTH) === 'youth-login.php',
    'Youth role routing must use the Youth login page.'
);
assertProviderLoginRole(
    getLoginPageForRole('unknown-role') === '../index.php',
    'Unknown roles must return to the public portal instead of a role login page.'
);
assertProviderLoginRole(
    getLoginPageForRole(null) === '../index.php',
    'Missing role state must return to the public portal instead of a role login page.'
);
assertProviderLoginRole(
    User::normalizeLoginRole('admin') === User::ROLE_LYDO,
    'Legacy admin role must normalize to LYDO.'
);
assertProviderLoginRole(
    getLoginPageForRole('admin') === 'lydo-login.php',
    'Legacy admin role must route to the LYDO login page.'
);
assertProviderLoginRole(
    User::normalizeLoginRole('unknown_role') === null,
    'Unknown roles must not be accepted as login roles.'
);

echo "Provider login role isolation passed.\n";
