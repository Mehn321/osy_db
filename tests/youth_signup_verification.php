<?php
require_once __DIR__ . '/../Classes/Database.php';
require_once __DIR__ . '/../Classes/User.php';

class YouthSignupVerificationTestDatabase extends Database
{
    private ?array $account = null;
    private array $otpRows = [];

    public function __construct()
    {
    }

    public function setAccount(array $account): void
    {
        $this->account = $account;
    }

    public function setOtp(string $channel, string $code): void
    {
        $this->otpRows[$channel] = [
            'id' => count($this->otpRows) + 1,
            'otp_hash' => password_hash($code, PASSWORD_BCRYPT),
            'expires_at' => date('Y-m-d H:i:s', time() + 600),
            'attempts' => 0,
        ];
    }

    public function fetchAll(string $query, array $params = [], string $types = ''): array
    {
        return [];
    }

    public function fetchOne(string $query, array $params = [], string $types = ''): ?array
    {
        if (strpos($query, 'FROM users') !== false) {
            return $this->account;
        }
        if (strpos($query, 'FROM user_2fa_codes') !== false) {
            return $this->otpRows[$params[1] ?? ''] ?? null;
        }
        return null;
    }

    public function execute(string $query, array $params = [], string $types = ''): int
    {
        if (strpos($query, 'UPDATE users SET password = ?') === 0 && $this->account !== null) {
            $this->account['password'] = $params[0];
        } elseif (strpos($query, 'SET email_verified_at = NOW()') !== false && $this->account !== null) {
            $this->account['email_verified_at'] = date('Y-m-d H:i:s');
        } elseif (strpos($query, 'SET phone_verified_at = NOW()') !== false && $this->account !== null) {
            $this->account['phone_verified_at'] = date('Y-m-d H:i:s');
        }
        return 1;
    }
}

function assertYouthSignupVerification(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$_SESSION = [];
$user = new User(new YouthSignupVerificationTestDatabase());
$_SESSION['youth_signup_verification']['email'] = [
    'destination' => 'youth@example.com',
    'otp_hash' => password_hash('123456', PASSWORD_BCRYPT),
    'expires_at' => time() + 600,
    'attempts' => 0,
    'verified' => false,
];

$invalidCode = $user->verifyYouthSignupCode('email', 'YOUTH@example.com', '000000');
assertYouthSignupVerification(empty($invalidCode['success']), 'An incorrect email code must not verify the address.');
$verifiedEmail = $user->verifyYouthSignupCode('email', 'YOUTH@example.com', '123456');
assertYouthSignupVerification(!empty($verifiedEmail['success']), 'A correct email code should verify the address.');
assertYouthSignupVerification($user->isYouthSignupContactVerified('email', 'youth@example.com'), 'Email verification should match case-insensitively.');
assertYouthSignupVerification(!$user->isYouthSignupContactVerified('email', 'other@example.com'), 'A changed email address must require verification again.');

$_SESSION['youth_signup_verification']['phone'] = [
    'destination' => '639123456789',
    'verified' => true,
];
assertYouthSignupVerification($user->isYouthSignupContactVerified('phone', '09123456789'), 'Phone verification should match local and international Philippine number formats.');

$database = new YouthSignupVerificationTestDatabase();
$database->setAccount([
    'email' => 'email-only@example.com',
    'phone' => null,
    'email_verified_at' => null,
    'phone_verified_at' => null,
]);
$database->setOtp('email', '123456');
$user = new User($database);
$_SESSION['pending_signup_verification'] = ['user_id' => 1];
$emailOnlyResult = $user->verifySignupOtp('email', '123456');
assertYouthSignupVerification(!empty($emailOnlyResult['success']) && !empty($emailOnlyResult['complete']), 'Verifying email should complete signup when no phone number was supplied.');
assertYouthSignupVerification(!isset($_SESSION['pending_signup_verification']), 'Completed email-only verification should clear the pending signup session.');

$database = new YouthSignupVerificationTestDatabase();
$database->setAccount([
    'email' => 'email-and-phone@example.com',
    'phone' => '09123456789',
    'email_verified_at' => null,
    'phone_verified_at' => null,
]);
$database->setOtp('email', '123456');
$database->setOtp('phone', '654321');
$user = new User($database);
$_SESSION['pending_signup_verification'] = ['user_id' => 2];
$emailResult = $user->verifySignupOtp('email', '123456');
assertYouthSignupVerification(!empty($emailResult['success']) && empty($emailResult['complete']), 'Email verification must not complete signup when a phone number was supplied but not verified.');
$phoneResult = $user->verifySignupOtp('phone', '654321');
assertYouthSignupVerification(!empty($phoneResult['success']) && !empty($phoneResult['complete']), 'Verifying both supplied contacts should complete signup.');

$database = new YouthSignupVerificationTestDatabase();
$database->setAccount([
    'email' => 'email-only@example.com',
    'phone' => null,
    'email_verified_at' => null,
    'phone_verified_at' => null,
]);
$user = new User($database);
$_SESSION['pending_signup_verification'] = ['user_id' => 3];
$phoneResult = $user->verifySignupOtp('phone', '123456');
assertYouthSignupVerification(empty($phoneResult['success']), 'Phone verification must be rejected when no phone number was supplied.');
$phoneResendResult = $user->resendSignupOtp('phone');
assertYouthSignupVerification(empty($phoneResendResult['success']), 'A phone verification code must not be resent when no phone number was supplied.');

$database = new YouthSignupVerificationTestDatabase();
$database->setAccount([
    'id' => 4,
    'username' => 'pending_youth',
    'email' => 'pending@example.com',
    'password' => password_hash('Strong!Pass123', PASSWORD_BCRYPT),
    'first_name' => 'Pending',
    'last_name' => 'Youth',
    'fullname' => 'Pending Youth',
    'role' => User::ROLE_YOUTH,
    'is_active' => 1,
    'status' => 'Pending',
    'barangay' => 'Poblacion',
    'phone' => '09123456789',
    'email_verified_at' => null,
    'phone_verified_at' => null,
    'image_path' => null,
    'temp_password_required' => 0,
]);
$database->setOtp('email', '123456');
$database->setOtp('phone', '654321');
$user = new User($database);
$_SESSION = [];
$loginResult = $user->login('pending_youth', 'Strong!Pass123', [User::ROLE_YOUTH]);
assertYouthSignupVerification(!empty($loginResult['success']) && !empty($loginResult['requires_contact_verification']), 'A valid pending youth login should start contact verification rather than deny access.');
assertYouthSignupVerification(!empty($_SESSION['contact_verification_required']), 'Unverified youth login should establish the restricted verification session.');
assertYouthSignupVerification((int) ($_SESSION['pending_signup_verification']['user_id'] ?? 0) === 4, 'Unverified youth login should resume verification for the existing account.');
$resumedEmailResult = $user->verifySignupOtp('email', '123456');
assertYouthSignupVerification(!empty($resumedEmailResult['success']) && empty($resumedEmailResult['complete']), 'Resumed verification should keep the youth restricted until the supplied phone is verified.');
$resumedPhoneResult = $user->verifySignupOtp('phone', '654321');
assertYouthSignupVerification(!empty($resumedPhoneResult['success']) && !empty($resumedPhoneResult['complete']), 'Resumed verification should complete after all supplied contacts are verified.');
$user->forceLoginUser($database->fetchOne('SELECT * FROM users', [], ''));
assertYouthSignupVerification(empty($_SESSION['contact_verification_required']), 'Completing contact verification through the shared login flow should clear the restricted-session flag.');

$database = new YouthSignupVerificationTestDatabase();
$database->setAccount([
    'id' => 5,
    'username' => 'signup_youth',
    'email' => 'signup@example.com',
    'first_name' => 'Signup',
    'last_name' => 'Youth',
    'fullname' => 'Signup Youth',
    'role' => User::ROLE_YOUTH,
    'password' => password_hash('OldPassword!47', PASSWORD_BCRYPT),
]);
$user = new User($database);
$passwordUpdate = $user->updatePasswordForSignupEdit(5, 'CedarRiver!47');
assertYouthSignupVerification(!empty($passwordUpdate['success']), 'A youth editing signup should be able to set a new strong password.');
$updatedAccount = $database->fetchOne('SELECT * FROM users', [], '');
assertYouthSignupVerification(
    password_verify('CedarRiver!47', $updatedAccount['password']) && $updatedAccount['password'] !== 'CedarRiver!47',
    'The replacement password should be saved as a hash, never as plaintext.'
);
$weakPasswordUpdate = $user->updatePasswordForSignupEdit(5, 'weak');
assertYouthSignupVerification(empty($weakPasswordUpdate['success']), 'A weak replacement password must be rejected.');

echo "Youth signup verification checks passed.\n";
