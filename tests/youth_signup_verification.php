<?php
require_once __DIR__ . '/../Classes/Database.php';
require_once __DIR__ . '/../Classes/User.php';

class YouthSignupVerificationTestDatabase extends Database
{
    public function __construct()
    {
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

echo "Youth signup verification checks passed.\n";
