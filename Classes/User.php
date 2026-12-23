<?php
require_once __DIR__ . '/UploadStorage.php';

/**
 * User Class
 * 
 * Handles user authentication, registration, and profile management
 */

class User
{
    private Database $db;

    // ── Role constants – use these everywhere instead of magic strings ──────────
    public const ROLE_LYDO             = 'lydo';
    public const ROLE_SK_CHAIRMAN      = 'sk_chairman';
    public const ROLE_YOUTH            = 'youth';
    public const ROLE_EMPLOYER         = 'employer';
    public const ROLE_TRAINING_PROVIDER = 'training_provider';
    /** All provider roles that must go through approval before they can log in */
    public const PROVIDER_ROLES = [self::ROLE_EMPLOYER, self::ROLE_TRAINING_PROVIDER];
    public const LOGIN_ROLES = [
        self::ROLE_LYDO,
        self::ROLE_SK_CHAIRMAN,
        self::ROLE_YOUTH,
        self::ROLE_EMPLOYER,
        self::ROLE_TRAINING_PROVIDER,
    ];

    public static function normalizeLoginRole($role): ?string
    {
        $normalized = strtolower(trim((string) $role));
        if ($normalized === 'admin') {
            return self::ROLE_LYDO;
        }
        return in_array($normalized, self::LOGIN_ROLES, true)
            ? $normalized
            : null;
    }

    public static function formatName(array $identity, string $fallback = 'User'): string
    {
        $firstName = trim((string) ($identity['first_name'] ?? ''));
        $lastName = trim((string) ($identity['last_name'] ?? ''));
        $personalName = trim($firstName . ' ' . $lastName);
        if ($personalName !== '') {
            return $personalName;
        }

        $legacyName = trim((string) ($identity['fullname'] ?? ''));
        if ($legacyName !== '') {
            return $legacyName;
        }

        $username = trim((string) ($identity['username'] ?? ''));
        return $username !== '' ? $username : $fallback;
    }

    public static function splitLegacyName(string $name): array
    {
        $parts = preg_split('/\s+/', trim($name), 2) ?: [];
        return [
            'first_name' => $parts[0] ?? '',
            'last_name' => $parts[1] ?? '',
        ];
    }

    public static function normalizeNameParts(array $identity): array
    {
        if (
            empty($identity['first_name'])
            && empty($identity['last_name'])
            && !in_array($identity['role'] ?? '', self::PROVIDER_ROLES, true)
        ) {
            $identity = array_merge($identity, self::splitLegacyName((string) ($identity['fullname'] ?? '')));
        }

        $identity['fullname'] = self::formatName($identity);
        return $identity;
    }

    public function isOfficialProvider(array $user): bool
    {
        $providerKey = strtolower(trim((string) ($user['official_provider_key'] ?? '')));
        $expectedKey = match ($user['role'] ?? '') {
            self::ROLE_EMPLOYER => 'peso',
            self::ROLE_TRAINING_PROVIDER => 'tesda',
            default => '',
        };
        return $expectedKey !== '' && $providerKey === $expectedKey;
    }

    public function assertOfficialProvider(int $userId, string $role): void
    {
        $provider = $this->db->fetchOne(
            'SELECT role, official_provider_key, status, is_active FROM users WHERE id = ? LIMIT 1',
            [$userId],
            'i'
        );
        if (
            !$provider
            || $provider['role'] !== $role
            || !$this->isOfficialProvider($provider)
            || (int) ($provider['is_active'] ?? 0) !== 1
            || ($provider['status'] ?? '') !== 'Active'
        ) {
            throw new Exception('Only the official PESO or TESDA account may perform this action.');
        }
    }

    private const PASSWORD_MIN_LENGTH = 8;
    private const OTP_EXPIRY_SECONDS = 600;
    private const OTP_RESEND_COOLDOWN_SECONDS = 60;
    private const OTP_MAX_ATTEMPTS = 5;
    private const LOGIN_MAX_ATTEMPTS = 5;
    private const LOGIN_LOCKOUT_SECONDS = 900;
    private const TRUSTED_DEVICE_COOKIE = 'td_token';
    private const TRUSTED_DEVICE_DAYS   = 90;
    private const REMEMBER_LOGIN_COOKIE = 'remember_login';
    private const REMEMBER_LOGIN_DAYS   = 90;
    private $user_id;
    private $username;
    private $email;
    private $role;
    private $firstName;
    private $lastName;

    private $commonWeakPasswords = [
        'password',
        'password123',
        '123456',
        '12345678',
        '123456789',
        'qwerty',
        'qwerty123',
        'admin',
        'admin123',
        'letmein',
        'welcome',
        'iloveyou',
        'abc123',
        '000000',
        '111111',
        '123123',
        'passw0rd',
        'p@ssw0rd'
    ];

    public function __construct(Database $database)
    {
        $this->db = $database;
    }

    public function isYouthSignupContactVerified(string $channel, string $destination): bool
    {
        if (!in_array($channel, ['email', 'phone'], true)) {
            return false;
        }

        $verification = $_SESSION['youth_signup_verification'][$channel] ?? [];
        $normalizedDestination = $this->normalizeYouthSignupDestination($channel, $destination);
        return !empty($verification['verified'])
            && !empty($verification['destination'])
            && $normalizedDestination !== ''
            && hash_equals((string) $verification['destination'], $normalizedDestination);
    }

    public function sendYouthSignupVerificationCode(string $channel, string $destination): array
    {
        try {
            if (!in_array($channel, ['email', 'phone'], true)) {
                throw new Exception('Choose a valid verification method.');
            }

            $destination = trim($destination);
            $normalizedDestination = $this->normalizeYouthSignupDestination($channel, $destination);
            if ($normalizedDestination === '') {
                throw new Exception($channel === 'email' ? 'Enter a valid email address first.' : 'Enter a valid mobile number first.');
            }

            $verification = $_SESSION['youth_signup_verification'][$channel] ?? [];
            if (
                ($verification['destination'] ?? '') === $normalizedDestination
                && !empty($verification['verified'])
            ) {
                return ['success' => true, 'verified' => true, 'message' => 'This ' . $channel . ' address is already verified.'];
            }
            $availableAt = (int) ($verification['resend_available_at'] ?? 0);
            if (time() < $availableAt) {
                throw new Exception('Please wait ' . ($availableAt - time()) . ' second(s) before requesting another code.');
            }

            $code = (string) random_int(100000, 999999);
            if ($channel === 'email') {
                require_once __DIR__ . '/EmailService.php';
                $emailService = new EmailService($this->db);
                $body = $emailService->buildStyledEmail(
                    'Verify Your Email Address',
                    '<p>Your email verification code is:</p><p style="font-size:30px;font-weight:800;letter-spacing:4px;color:#1d4ed8;">' . htmlspecialchars($code, ENT_QUOTES, 'UTF-8') . '</p><p>This code expires in 10 minutes.</p>'
                );
                $result = $emailService->send($destination, 'Your Email Verification Code', $body);
            } else {
                require_once __DIR__ . '/SmsService.php';
                $sms = new SmsService($this->db);
                $result = $sms->send(
                    $destination,
                    'Your youth registration verification code is ' . $code . '. It expires in 10 minutes.',
                    'Youth Registration Verification Code'
                );
            }

            if (empty($result['success'])) {
                throw new Exception('Unable to send the ' . $channel . ' verification code. ' . ($result['message'] ?? 'Please try again later.'));
            }

            $_SESSION['youth_signup_verification'][$channel] = [
                'destination' => $normalizedDestination,
                'otp_hash' => password_hash($code, PASSWORD_BCRYPT),
                'expires_at' => time() + self::OTP_EXPIRY_SECONDS,
                'attempts' => 0,
                'resend_available_at' => time() + self::OTP_RESEND_COOLDOWN_SECONDS,
                'verified' => false,
            ];

            return ['success' => true, 'message' => 'A verification code was sent to your ' . $channel . '.'];
        } catch (Exception $e) {
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    public function verifyYouthSignupCode(string $channel, string $destination, string $code): array
    {
        if (!in_array($channel, ['email', 'phone'], true)) {
            return ['success' => false, 'message' => 'Choose a valid verification method.'];
        }

        $normalizedDestination = $this->normalizeYouthSignupDestination($channel, $destination);
        $verification = $_SESSION['youth_signup_verification'][$channel] ?? [];
        if (
            $normalizedDestination === ''
            || empty($verification['destination'])
            || !hash_equals((string) $verification['destination'], $normalizedDestination)
        ) {
            unset($_SESSION['youth_signup_verification'][$channel]);
            return ['success' => false, 'message' => 'Send a new code for this ' . $channel . ' address first.'];
        }
        if (!empty($verification['verified'])) {
            return ['success' => true, 'message' => 'This ' . $channel . ' address is already verified.'];
        }
        if ((int) ($verification['expires_at'] ?? 0) < time()) {
            unset($_SESSION['youth_signup_verification'][$channel]);
            return ['success' => false, 'message' => 'That verification code has expired. Send a new code.'];
        }
        if ((int) ($verification['attempts'] ?? 0) >= self::OTP_MAX_ATTEMPTS) {
            return ['success' => false, 'message' => 'Too many incorrect attempts. Send a new verification code.'];
        }
        if (!preg_match('/^\d{6}$/', trim($code)) || !password_verify(trim($code), (string) ($verification['otp_hash'] ?? ''))) {
            $_SESSION['youth_signup_verification'][$channel]['attempts'] = (int) ($verification['attempts'] ?? 0) + 1;
            return ['success' => false, 'message' => 'Enter the correct 6-digit verification code.'];
        }

        $_SESSION['youth_signup_verification'][$channel]['verified'] = true;
        unset($_SESSION['youth_signup_verification'][$channel]['otp_hash']);
        return ['success' => true, 'message' => 'Your ' . $channel . ' has been verified.'];
    }

    private function normalizeYouthSignupDestination(string $channel, string $destination): string
    {
        $destination = trim($destination);
        if ($channel === 'email') {
            return filter_var($destination, FILTER_VALIDATE_EMAIL) ? strtolower($destination) : '';
        }

        $digits = preg_replace('/\D+/', '', $destination) ?? '';
        if (strlen($digits) < 10 || strlen($digits) > 13) {
            return '';
        }
        if (str_starts_with($digits, '0')) {
            return '63' . substr($digits, 1);
        }
        return str_starts_with($digits, '63') ? $digits : '63' . $digits;
    }

    /**
     * Register a new user
     */
    public function register(string $username, string $email, string $password, string $firstName, string $lastName, string $role = 'youth')
    {
        try {
            if (in_array($role, self::PROVIDER_ROLES, true)) {
                throw new Exception('Provider accounts are created only by the system migration.');
            }
            $firstName = trim($firstName);
            $lastName = trim($lastName);
            $fullname = self::formatName([
                'first_name' => $firstName,
                'last_name' => $lastName,
            ], '');
            if ($firstName === '' || $lastName === '') {
                throw new Exception('First name and last name are required.');
            }
            $fullNameLength = function_exists('mb_strlen') ? mb_strlen($fullname, 'UTF-8') : strlen($fullname);
            if ($fullNameLength > 100) {
                throw new Exception('First name and last name must total no more than 100 characters.');
            }
            $passwordValidation = $this->validateStrongPassword($password, [
                'username' => $username,
                'email' => $email,
                'first_name' => $firstName,
                'last_name' => $lastName,
            ]);
            if (!$passwordValidation['valid']) {
                throw new Exception($passwordValidation['message']);
            }

            // Check if username exists
            $existing = $this->db->fetchOne(
                "SELECT id FROM users WHERE username = ? LIMIT 1",
                [$username],
                "s"
            );

            if ($existing) {
                throw new Exception("Username already exists");
            }

            // Check if email exists
            $existing = $this->db->fetchOne(
                "SELECT id FROM users WHERE email = ? LIMIT 1",
                [$email],
                "s"
            );

            if ($existing) {
                throw new Exception("Email already exists");
            }

            // Hash password
            $hashed_password = password_hash($password, PASSWORD_BCRYPT);

            // Set status based on role
            // Youth users start as 'Pending' until SK Chairman verifies
            // All others start as 'Active'
            $status = ($role === 'youth') ? 'Pending' : 'Active';

            // Insert user
            $query = "INSERT INTO users (username, email, password, first_name, last_name, fullname, role, status, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW())";
            $this->db->execute(
                $query,
                [$username, $email, $hashed_password, $firstName, $lastName, $fullname, $role, $status],
                "ssssssss"
            );

            $createdId = (int) $this->db->lastInsertId();
            $this->rememberPassword($createdId, $hashed_password);

            return [
                'success' => true,
                'message' => 'User registered successfully',
                'user_id' => $createdId
            ];
        } catch (Exception $e) {
            return [
                'success' => false,
                'message' => $e->getMessage()
            ];
        }
    }

    public function beginSignupVerification(int $userId, string $email, string $phone)
    {
        try {
            $userId = (int) $userId;
            $phone = trim($phone);
            if ($userId <= 0 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                throw new Exception('A valid email address is required.');
            }

            $account = $this->db->fetchOne(
                'SELECT email_verified_at, phone_verified_at FROM users WHERE id = ? LIMIT 1',
                [$userId],
                'i'
            );
            if (!$account) {
                throw new Exception('The registration account could not be found.');
            }

            $channels = [];
            if (empty($account['email_verified_at'])) {
                $channels['email'] = $email;
            }
            if ($phone !== '' && empty($account['phone_verified_at'])) {
                $channels['phone'] = $phone;
            }

            $_SESSION['pending_signup_verification'] = [
                'user_id' => $userId,
                'created_at' => time(),
                'resend_available_at' => ['email' => 0, 'phone' => 0],
            ];

            if (!$channels) {
                unset($_SESSION['pending_signup_verification']);
                return ['success' => true, 'complete' => true];
            }

            foreach ($channels as $channel => $destination) {
                $code = (string) random_int(100000, 999999);
                $this->db->execute(
                    "UPDATE user_2fa_codes SET consumed_at = NOW() WHERE user_id = ? AND purpose = 'signup' AND channel = ? AND consumed_at IS NULL",
                    [$userId, $channel],
                    'is'
                );
                $this->db->execute(
                    "INSERT INTO user_2fa_codes (user_id, channel, purpose, otp_hash, expires_at, attempts, created_at) VALUES (?, ?, 'signup', ?, DATE_ADD(NOW(), INTERVAL ? SECOND), 0, NOW())",
                    [$userId, $channel, password_hash($code, PASSWORD_BCRYPT), self::OTP_EXPIRY_SECONDS],
                    'issi'
                );

                if ($channel === 'email') {
                    require_once __DIR__ . '/EmailService.php';
                    $emailService = new EmailService($this->db);
                    $body = $emailService->buildStyledEmail(
                        'Complete Your Registration',
                        '<p>Your email verification code is:</p><p style="font-size:30px;font-weight:800;letter-spacing:4px;color:#1d4ed8;">' . htmlspecialchars($code) . '</p><p>This code expires in 10 minutes.</p>'
                    );
                    $result = $emailService->send($destination, 'Your Registration Verification Code', $body);
                } else {
                    require_once __DIR__ . '/SmsService.php';
                    $sms = new SmsService($this->db);
                    $result = $sms->send(
                        $destination,
                        'Your registration verification code is ' . $code . '. It expires in 10 minutes.',
                        'Registration Verification Code'
                    );
                }
                if (empty($result['success'])) {
                    throw new Exception('Unable to send the ' . $channel . ' verification code. Please try again later.');
                }
                $_SESSION['pending_signup_verification']['resend_available_at'][$channel] =
                    time() + self::OTP_RESEND_COOLDOWN_SECONDS;
            }

            return ['success' => true];
        } catch (Exception $e) {
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    public function resendSignupOtp(string $channel): array
    {
        try {
            $pending = $_SESSION['pending_signup_verification'] ?? [];
            $userId = (int) ($pending['user_id'] ?? 0);
            if ($userId <= 0 || !in_array($channel, ['email', 'phone'], true)) {
                throw new Exception('Your signup verification session has expired. Please register again.');
            }

            $now = time();
            $availableAt = (int) ($pending['resend_available_at'][$channel] ?? 0);
            if ($now < $availableAt) {
                throw new Exception('Please wait ' . ($availableAt - $now) . ' second(s) before requesting another code.');
            }

            $account = $this->db->fetchOne(
                'SELECT email, phone, email_verified_at, phone_verified_at FROM users WHERE id = ? LIMIT 1',
                [$userId],
                'i'
            );
            $verifiedColumn = $channel === 'email' ? 'email_verified_at' : 'phone_verified_at';
            $destination = trim((string) ($account[$channel] ?? ''));
            if (!$account || ($channel === 'email' && !filter_var($destination, FILTER_VALIDATE_EMAIL)) || ($channel === 'phone' && $destination === '')) {
                throw new Exception('A valid ' . $channel . ' destination is required to resend the verification code.');
            }
            if (!empty($account[$verifiedColumn])) {
                throw new Exception('This ' . $channel . ' contact is already verified.');
            }

            $code = (string) random_int(100000, 999999);
            $this->db->execute(
                "INSERT INTO user_2fa_codes (user_id, channel, purpose, otp_hash, expires_at, attempts, created_at) VALUES (?, ?, 'signup', ?, DATE_ADD(NOW(), INTERVAL ? SECOND), 0, NOW())",
                [$userId, $channel, password_hash($code, PASSWORD_BCRYPT), self::OTP_EXPIRY_SECONDS],
                'issi'
            );
            $otpId = (int) $this->db->lastInsertId();

            if ($channel === 'email') {
                require_once __DIR__ . '/EmailService.php';
                $emailService = new EmailService($this->db);
                $body = $emailService->buildStyledEmail(
                    'Complete Your Registration',
                    '<p>Your email verification code is:</p><p style="font-size:30px;font-weight:800;letter-spacing:4px;color:#1d4ed8;">' . htmlspecialchars($code) . '</p><p>This code expires in 10 minutes.</p>'
                );
                $result = $emailService->send($destination, 'Your Registration Verification Code', $body);
            } else {
                require_once __DIR__ . '/SmsService.php';
                $sms = new SmsService($this->db);
                $result = $sms->send(
                    $destination,
                    'Your registration verification code is ' . $code . '. It expires in 10 minutes.',
                    'Registration Verification Code'
                );
            }

            if (empty($result['success'])) {
                $this->db->execute(
                    "UPDATE user_2fa_codes SET consumed_at = NOW() WHERE id = ? AND user_id = ? AND consumed_at IS NULL",
                    [$otpId, $userId],
                    'ii'
                );
                throw new Exception('Unable to resend the ' . $channel . ' verification code. Please try again later.');
            }

            $this->db->execute(
                "UPDATE user_2fa_codes SET consumed_at = NOW() WHERE user_id = ? AND purpose = 'signup' AND channel = ? AND id <> ? AND consumed_at IS NULL",
                [$userId, $channel, $otpId],
                'isi'
            );
            $_SESSION['pending_signup_verification']['resend_available_at'][$channel] = $now + self::OTP_RESEND_COOLDOWN_SECONDS;
            return ['success' => true, 'message' => 'A new ' . $channel . ' verification code has been sent.'];
        } catch (Exception $e) {
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    public function verifySignupOtp(string $channel, string $otp)
    {
        try {
            $pending = $_SESSION['pending_signup_verification'] ?? [];
            $userId = (int) ($pending['user_id'] ?? 0);
            if ($userId <= 0 || !in_array($channel, ['email', 'phone'], true)) {
                throw new Exception('Your signup verification session has expired. Please register again.');
            }
            $account = $this->db->fetchOne(
                'SELECT email, phone, email_verified_at, phone_verified_at FROM users WHERE id = ? LIMIT 1',
                [$userId],
                'i'
            );
            if (!$account) {
                throw new Exception('Your signup verification session has expired. Please register again.');
            }
            $verifiedColumn = $channel === 'email' ? 'email_verified_at' : 'phone_verified_at';
            if (!empty($account[$verifiedColumn])) {
                $verificationState = $this->db->fetchOne(
                    'SELECT email_verified_at, phone_verified_at, phone FROM users WHERE id = ?',
                    [$userId],
                    'i'
                );
                $phoneRequired = trim((string) ($verificationState['phone'] ?? '')) !== '';
                $complete = !empty($verificationState['email_verified_at'])
                    && (!$phoneRequired || !empty($verificationState['phone_verified_at']));
                if ($complete) {
                    unset($_SESSION['pending_signup_verification']);
                }
                return ['success' => true, 'complete' => $complete, 'message' => 'This ' . $channel . ' contact is already verified.'];
            }
            $destination = trim((string) ($account[$channel] ?? ''));
            if (($channel === 'email' && !filter_var($destination, FILTER_VALIDATE_EMAIL))
                || ($channel === 'phone' && $destination === '')) {
                throw new Exception('No valid ' . $channel . ' contact was provided for this registration.');
            }
            if (!preg_match('/^\d{6}$/', trim($otp))) {
                throw new Exception('Enter a valid 6-digit verification code.');
            }
            $row = $this->db->fetchOne(
                "SELECT id, otp_hash, expires_at, attempts FROM user_2fa_codes WHERE user_id = ? AND purpose = 'signup' AND channel = ? AND consumed_at IS NULL ORDER BY id DESC LIMIT 1",
                [$userId, $channel],
                'is'
            );
            if (!$row || strtotime($row['expires_at']) < time()) {
                throw new Exception('That verification code has expired. Use Resend Code to get a new one.');
            }
            if ((int) $row['attempts'] >= self::OTP_MAX_ATTEMPTS || !password_verify(trim($otp), $row['otp_hash'])) {
                $this->db->execute("UPDATE user_2fa_codes SET attempts = attempts + 1 WHERE id = ?", [(int) $row['id']], 'i');
                throw new Exception('Invalid verification code.');
            }
            $this->db->execute("UPDATE user_2fa_codes SET consumed_at = NOW() WHERE id = ?", [(int) $row['id']], 'i');
            $column = $channel === 'email' ? 'email_verified_at' : 'phone_verified_at';
            $this->db->execute("UPDATE users SET {$column} = NOW() WHERE id = ?", [$userId], 'i');
            $verified = $this->db->fetchOne(
                "SELECT email_verified_at, phone_verified_at, phone FROM users WHERE id = ?",
                [$userId],
                'i'
            );
            $phoneRequired = trim((string) ($verified['phone'] ?? '')) !== '';
            if (!empty($verified['email_verified_at']) && (!$phoneRequired || !empty($verified['phone_verified_at']))) {
                unset($_SESSION['pending_signup_verification']);
                return ['success' => true, 'complete' => true];
            }
            return ['success' => true, 'complete' => false];
        } catch (Exception $e) {
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    /**
     * Authenticate a user.
     *
     * @param bool $skipOtp Temporarily bypasses new-device OTP when explicitly enabled by a login surface.
     */
    public function login(string $username, string $password, ?array $allowedRoles = null, bool $skipOtp = false, bool $rememberLogin = false)
    {
        try {
            $normalizedUsername = strtolower(trim($username));
            $attemptKey = hash('sha256', implode("\0", [
                $normalizedUsername,
                (string) ($_SERVER['REMOTE_ADDR'] ?? ''),
                substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 1000),
            ]));
            $loginAttempt = $this->db->fetchOne(
                "SELECT failed_attempts, locked_until FROM login_attempts WHERE attempt_key = ? LIMIT 1",
                [$attemptKey],
                's'
            );
            $lockUntil = !empty($loginAttempt['locked_until'])
                ? strtotime((string) $loginAttempt['locked_until'])
                : false;

            if ($lockUntil !== false && $lockUntil > time()) {
                throw new Exception(
                    'Too many failed login attempts. Please wait '
                    . (int) (self::LOGIN_LOCKOUT_SECONDS / 60)
                    . ' minutes before trying again.'
                );
            }

            $user = $this->db->fetchOne(
                "SELECT id, username, email, password, first_name, last_name, fullname, role, is_active, status, barangay, phone, email_verified_at, phone_verified_at, image_path, official_provider_key, temp_password_required FROM users WHERE username = ? LIMIT 1",
                [$username],
                "s"
            );

            if (!$user) {
                password_verify($password, '$2y$10$7vIhJr6vGqvR4w1Q0KxVjO8jE1fL9i3sV2cU8n4b6mA0yZ7tE5kXa');
                $attempts = $this->recordFailedLoginAttempt($attemptKey);
                if ($attempts >= self::LOGIN_MAX_ATTEMPTS) {
                    throw new Exception(
                        'Too many failed login attempts. Please wait '
                        . (int) (self::LOGIN_LOCKOUT_SECONDS / 60)
                        . ' minutes before trying again.'
                    );
                }
                throw new Exception("Wrong username or password.");
            }

            $user = self::normalizeNameParts($user);

            if (!password_verify($password, $user['password'])) {
                $attempts = $this->recordFailedLoginAttempt($attemptKey);
                if ($attempts >= self::LOGIN_MAX_ATTEMPTS) {
                    $this->sendActivityAlertEmail(
                        $user,
                        'Security Alert: Login Locked',
                        'Your account had multiple failed login attempts and has been temporarily locked for 15 minutes.'
                    );
                    throw new Exception(
                        'Too many failed login attempts. Please wait '
                        . (int) (self::LOGIN_LOCKOUT_SECONDS / 60)
                        . ' minutes before trying again.'
                    );
                }

                throw new Exception("Wrong username or password.");
            }

            if (isset($user['is_active']) && $user['is_active'] == 0) {
                throw new Exception("Your account has been deactivated. Please contact support.");
            }

            $role = $user['role'];
            // Auto-convert legacy admin role to lydo
            if (strtolower(trim((string) $role)) === 'admin') {
                $role = self::ROLE_LYDO;
                $this->db->execute("UPDATE users SET role = 'lydo' WHERE id = ?", [$user['id']], "i");
            }
            $status = $user['status'] ?? 'Active';
            $tempPasswordRequired = $role !== self::ROLE_YOUTH
                && (int) ($user['temp_password_required'] ?? 0) === 1;

            if ($allowedRoles !== null) {
                if (is_string($allowedRoles)) {
                    $allowedRoles = [$allowedRoles];
                }

                if (!in_array($role, $allowedRoles, true)) {
                    throw new Exception('This account is not allowed to sign in on this page.');
                }
            }

            if (!in_array($role, self::LOGIN_ROLES, true)) {
                throw new Exception('This account has an invalid role.');
            }

            if (in_array($role, self::PROVIDER_ROLES, true) && $status !== 'Active') {
                throw new Exception("Your account is pending approval or not yet active.");
            }
            if (in_array($role, self::PROVIDER_ROLES, true) && !$this->isOfficialProvider($user)) {
                throw new Exception('Provider self-registration is no longer available. Please contact LYDO for the official PESO or TESDA account.');
            }

            if (in_array($role, ['sk_chairman', 'lydo']) && $status === 'Suspended') {
                throw new Exception("Your account is suspended. Please contact the system administrator.");
            }

            if ($role === 'youth' && $status === 'Declined') {
                throw new Exception("Your registration has been declined. Please contact your SK Chairman for next steps.");
            }

            // 'Action Required' youth accounts are allowed to log in (read-only intent: fix and
            // resubmit their profile via my-profile.php). Blocking login here would make the
            // "Return for Correction" flow impossible to complete.
            if ($status !== 'Active' && !($role === 'youth' && in_array($status, ['Pending', 'Action Required'], true))) {
                throw new Exception("Your account is not active. Please contact the system administrator.");
            }

            $this->db->execute(
                "DELETE FROM login_attempts WHERE attempt_key = ?",
                [$attemptKey],
                's'
            );

            $emailVerified = !empty($user['email_verified_at']);
            $phoneRequired = trim((string) ($user['phone'] ?? '')) !== '';
            $phoneVerified = !$phoneRequired || !empty($user['phone_verified_at']);
            if ($role === self::ROLE_YOUTH && (!$emailVerified || !$phoneVerified)) {
                $this->forceLoginUser($user);
                $_SESSION['contact_verification_required'] = true;
                $_SESSION['pending_signup_verification'] = [
                    'user_id' => (int) $user['id'],
                    'created_at' => time(),
                    'resend_available_at' => ['email' => 0, 'phone' => 0],
                ];

                return [
                    'success' => true,
                    'requires_contact_verification' => true,
                    'message' => 'Verify your contact information to continue.',
                    'user' => [
                        'id' => $user['id'],
                        'username' => $user['username'],
                        'first_name' => $user['first_name'] ?? '',
                        'last_name' => $user['last_name'] ?? '',
                        'fullname' => $user['fullname'],
                        'role' => $role,
                    ],
                ];
            }

            $ipAddress = $_SERVER['REMOTE_ADDR'] ?? '';
            $userAgent = substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 1000);
            $isNewDevice = !$this->isKnownLoginContext((int) $user['id'], $ipAddress, $userAgent);

            if (!$isNewDevice || $skipOtp) {
                $this->replaceRememberLoginCookie((int) $user['id'], $rememberLogin);

                if (session_status() === PHP_SESSION_ACTIVE) {
                    session_regenerate_id(true);
                }

                $_SESSION['user_id'] = (int) $user['id'];
                $_SESSION['username'] = $user['username'];
                $_SESSION['first_name'] = $user['first_name'] ?? '';
                $_SESSION['last_name'] = $user['last_name'] ?? '';
                $_SESSION['fullname'] = $user['fullname'];
                $_SESSION['role'] = $role;
                $_SESSION['email'] = $user['email'];
                $_SESSION['status'] = $status;
                $_SESSION['barangay'] = $user['barangay'] ?? null;
                $_SESSION['temp_password_required'] = $tempPasswordRequired ? 1 : 0;
                // Mark header caches as fresh so the first post-login page load
                // doesn't waste a round-trip re-fetching what we already know.
                $_SESSION['_status_checked_at'] = time();
                $this->cacheSessionProfileImage($user['image_path'] ?? null);

                $this->user_id = (int) $user['id'];
                $this->username = $user['username'];
                $this->email = $user['email'];
                $this->firstName = $user['first_name'] ?? '';
                $this->lastName = $user['last_name'] ?? '';
                $this->role = $role;


                return [
                    'success' => true,
                    'requires_otp' => false,
                    'message' => 'Login successful.',
                    'user' => [
                        'id' => $user['id'],
                        'username' => $user['username'],
                        'first_name' => $user['first_name'] ?? '',
                        'last_name' => $user['last_name'] ?? '',
                        'fullname' => $user['fullname'],
                        'role' => $role
                    ]
                ];
            }

            $pendingUser = [
                'id' => (int) $user['id'],
                'username' => $user['username'],
                'first_name' => $user['first_name'] ?? '',
                'last_name' => $user['last_name'] ?? '',
                'fullname' => $user['fullname'],
                'email' => $user['email'],
                'role' => $role,
                'status' => $status,
                'barangay' => $user['barangay'] ?? null,
                'image_path' => $user['image_path'] ?? null,
                'temp_password_required' => $tempPasswordRequired ? 1 : 0,
                'is_new_device' => $isNewDevice,
            ];

            $otpResult = $this->startEmailOtpLogin($pendingUser, $rememberLogin);
            if (!$otpResult['success']) {
                throw new Exception($otpResult['message']);
            }

            return [
                'success' => true,
                'requires_otp' => true,
                'message' => 'A verification code has been sent to your email address.',
                'user' => [
                    'id' => $user['id'],
                    'username' => $user['username'],
                    'first_name' => $user['first_name'] ?? '',
                    'last_name' => $user['last_name'] ?? '',
                    'fullname' => $user['fullname'],
                    'role' => $role
                ]
            ];
        } catch (Exception $e) {
            return [
                'success' => false,
                'message' => $e->getMessage()
            ];
        }
    }

    private function recordFailedLoginAttempt(string $attemptKey): int
    {
        $this->db->execute(
            "INSERT INTO login_attempts (attempt_key, failed_attempts, locked_until)
             VALUES (?, 1, NULL)
             ON DUPLICATE KEY UPDATE
                failed_attempts = CASE
                    WHEN locked_until IS NOT NULL AND locked_until <= NOW() THEN 1
                    WHEN locked_until > NOW() THEN failed_attempts
                    ELSE failed_attempts + 1
                END,
                locked_until = CASE
                    WHEN locked_until IS NOT NULL AND locked_until <= NOW() THEN NULL
                    WHEN locked_until > NOW() THEN locked_until
                    WHEN failed_attempts >= " . self::LOGIN_MAX_ATTEMPTS . " THEN DATE_ADD(NOW(), INTERVAL " . self::LOGIN_LOCKOUT_SECONDS . " SECOND)
                    ELSE NULL
                END",
            [$attemptKey],
            's'
        );

        $loginAttempt = $this->db->fetchOne(
            "SELECT failed_attempts FROM login_attempts WHERE attempt_key = ? LIMIT 1",
            [$attemptKey],
            's'
        );
        if (!$loginAttempt) {
            throw new Exception('Unable to record the failed login attempt.');
        }

        return (int) $loginAttempt['failed_attempts'];
    }

    /**
     * Check if user is logged in
     */
    public function isLoggedIn()
    {
        return isset($_SESSION['user_id']);
    }

    private function cacheSessionProfileImage(?string $imagePath): void
    {
        $imagePath = trim((string) $imagePath);
        if ($imagePath !== '') {
            $_SESSION['image_path'] = $imagePath;
            $_SESSION['_image_cached'] = 1;
            return;
        }

        unset($_SESSION['image_path'], $_SESSION['_image_cached']);
    }

    /**
     * Get current user ID
     */
    public function getCurrentUserId()
    {
        return $_SESSION['user_id'] ?? null;
    }

    /**
     * Get current user info
     */
    public function getCurrentUser()
    {
        if (!$this->isLoggedIn()) {
            return null;
        }

        return [
            'id' => $_SESSION['user_id'],
            'username' => $_SESSION['username'],
            'first_name' => $_SESSION['first_name'] ?? '',
            'last_name' => $_SESSION['last_name'] ?? '',
            'fullname' => $_SESSION['fullname'],
            'role' => $_SESSION['role'],
            'email' => $_SESSION['email']
        ];
    }

    /**
     * Logout user
     */
    public function logout()
    {
        try {
            $this->revokeCurrentRememberLogin();
        } finally {
            session_destroy();
        }
        return [
            'success' => true,
            'message' => 'Logged out successfully'
        ];
    }

    /**
     * Restore an authenticated session from the opt-in persistent-login cookie.
     */
    public function restoreRememberedLogin(): void
    {
        if (isset($_SESSION['user_id']) || isset($_SESSION['pending_auth'])) {
            return;
        }

        $cookie = $_COOKIE[self::REMEMBER_LOGIN_COOKIE] ?? '';
        if (!is_string($cookie) || !preg_match('/^([a-f0-9]{32}):([a-f0-9]{64})$/', $cookie, $matches)) {
            if ($cookie !== '') {
                $this->expireRememberLoginCookie();
            }
            return;
        }

        $selector = $matches[1];
        $validator = $matches[2];
        $remembered = $this->db->fetchOne(
            "SELECT r.id, r.user_id, r.validator_hash, r.expires_at,
                    u.username, u.first_name, u.last_name, u.fullname, u.email, u.role, u.status, u.is_active,
                    u.barangay, u.image_path, u.official_provider_key, u.temp_password_required
             FROM user_remember_tokens r
             JOIN users u ON u.id = r.user_id
             WHERE r.selector = ?
             LIMIT 1",
            [$selector],
            's'
        );

        if (
            !$remembered
            || strtotime((string) ($remembered['expires_at'] ?? '')) <= time()
            || !password_verify($validator, (string) ($remembered['validator_hash'] ?? ''))
            || !$this->isAccountAllowedToRestore($remembered)
        ) {
            if ($remembered) {
                $this->db->execute("DELETE FROM user_remember_tokens WHERE id = ?", [(int) $remembered['id']], 'i');
            }
            $this->expireRememberLoginCookie();
            return;
        }

        $this->rotateRememberLoginToken((int) $remembered['id'], $selector);

        if (session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
        }

        $_SESSION['user_id'] = (int) $remembered['user_id'];
        $_SESSION['username'] = $remembered['username'];
        $remembered = self::normalizeNameParts($remembered);
        $_SESSION['first_name'] = $remembered['first_name'] ?? '';
        $_SESSION['last_name'] = $remembered['last_name'] ?? '';
        $_SESSION['fullname'] = $remembered['fullname'];
        $_SESSION['role'] = $remembered['role'];
        $_SESSION['email'] = $remembered['email'];
        $_SESSION['status'] = $remembered['status'];
        $_SESSION['barangay'] = $remembered['barangay'] ?? null;
        $_SESSION['temp_password_required'] = ($remembered['role'] ?? '') !== self::ROLE_YOUTH
            ? (int) ($remembered['temp_password_required'] ?? 0)
            : 0;
        // Mark status cache as fresh — data was just loaded from DB
        $_SESSION['_status_checked_at'] = time();
        $this->cacheSessionProfileImage($remembered['image_path'] ?? null);

        $this->user_id = (int) $remembered['user_id'];
        $this->username = $remembered['username'];
        $this->firstName = $remembered['first_name'] ?? '';
        $this->lastName = $remembered['last_name'] ?? '';
        $this->email = $remembered['email'];
        $this->role = $remembered['role'];

    }

    private function isAccountAllowedToRestore(array $user): bool
    {
        if ((int) ($user['is_active'] ?? 0) !== 1) {
            return false;
        }

        $role = (string) ($user['role'] ?? '');
        $status = (string) ($user['status'] ?? '');
        if (!in_array($role, [
            self::ROLE_LYDO,
            self::ROLE_SK_CHAIRMAN,
            self::ROLE_YOUTH,
            self::ROLE_EMPLOYER,
            self::ROLE_TRAINING_PROVIDER,
        ], true)) {
            return false;
        }

        if ($status !== 'Active' && !($role === self::ROLE_YOUTH && $status === 'Action Required')) {
            return false;
        }

        return !in_array($role, self::PROVIDER_ROLES, true) || $this->isOfficialProvider($user);
    }

    private function replaceRememberLoginCookie(int $userId, bool $remember): void
    {
        $hasCookie = array_key_exists(self::REMEMBER_LOGIN_COOKIE, $_COOKIE);
        $cookie = $_COOKIE[self::REMEMBER_LOGIN_COOKIE] ?? '';
        if (is_string($cookie) && preg_match('/^([a-f0-9]{32}):[a-f0-9]{64}$/', $cookie, $matches)) {
            $this->db->execute(
                "DELETE FROM user_remember_tokens WHERE selector = ?",
                [$matches[1]],
                's'
            );
        }

        if (!$remember) {
            if ($hasCookie) {
                $this->expireRememberLoginCookie();
            }
            return;
        }

        $this->issueRememberLoginCookie($userId);
    }

    private function issueRememberLoginCookie(int $userId): void
    {
        $selector = bin2hex(random_bytes(16));
        $validator = bin2hex(random_bytes(32));
        $validatorHash = password_hash($validator, PASSWORD_DEFAULT);
        $expiresAt = time() + (self::REMEMBER_LOGIN_DAYS * 86400);

        $this->db->execute(
            "DELETE FROM user_remember_tokens WHERE user_id = ? AND expires_at <= NOW()",
            [$userId],
            'i'
        );
        $this->db->execute(
            "INSERT INTO user_remember_tokens (user_id, selector, validator_hash, expires_at)
             VALUES (?, ?, ?, FROM_UNIXTIME(?))",
            [$userId, $selector, $validatorHash, $expiresAt],
            'issi'
        );

        if (!$this->setRememberLoginCookie($selector . ':' . $validator, $expiresAt)) {
            $this->db->execute("DELETE FROM user_remember_tokens WHERE selector = ?", [$selector], 's');
            throw new RuntimeException('Unable to set the remembered-login cookie. Sign in again without selecting Remember me.');
        }
    }

    private function rotateRememberLoginToken(int $tokenId, string $oldSelector): void
    {
        $selector = bin2hex(random_bytes(16));
        $validator = bin2hex(random_bytes(32));
        $validatorHash = password_hash($validator, PASSWORD_DEFAULT);
        $expiresAt = time() + (self::REMEMBER_LOGIN_DAYS * 86400);

        $updated = $this->db->execute(
            "UPDATE user_remember_tokens
             SET selector = ?, validator_hash = ?, expires_at = FROM_UNIXTIME(?), last_used_at = NOW()
             WHERE id = ? AND selector = ?",
            [$selector, $validatorHash, $expiresAt, $tokenId, $oldSelector],
            'ssiis'
        );
        if ($updated !== 1) {
            throw new RuntimeException('Remembered login could not be renewed. Please sign in again.');
        }

        if (!$this->setRememberLoginCookie($selector . ':' . $validator, $expiresAt)) {
            $this->db->execute("DELETE FROM user_remember_tokens WHERE selector = ?", [$selector], 's');
            throw new RuntimeException('Unable to renew the remembered-login cookie. Please sign in again.');
        }
    }

    private function setRememberLoginCookie(string $value, int $expiresAt): bool
    {
        return setcookie(self::REMEMBER_LOGIN_COOKIE, $value, [
            'expires' => $expiresAt,
            'path' => '/',
            'secure' => $this->isSecureCookieRequest(),
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
    }

    private function expireRememberLoginCookie(): void
    {
        if (!setcookie(self::REMEMBER_LOGIN_COOKIE, '', [
            'expires' => time() - 3600,
            'path' => '/',
            'secure' => $this->isSecureCookieRequest(),
            'httponly' => true,
            'samesite' => 'Lax',
        ])) {
            throw new RuntimeException('Unable to clear the remembered-login cookie.');
        }

        unset($_COOKIE[self::REMEMBER_LOGIN_COOKIE]);
    }

    private function isSecureCookieRequest(): bool
    {
        return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || (!empty($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https')
            || (!empty($_SERVER['HTTP_X_FORWARDED_SSL']) && $_SERVER['HTTP_X_FORWARDED_SSL'] === 'on')
            || (isset($_SERVER['SERVER_PORT']) && (int) $_SERVER['SERVER_PORT'] === 443);
    }

    private function revokeCurrentRememberLogin(): void
    {
        $cookie = $_COOKIE[self::REMEMBER_LOGIN_COOKIE] ?? '';
        if (is_string($cookie) && preg_match('/^([a-f0-9]{32}):[a-f0-9]{64}$/', $cookie, $matches)) {
            $this->db->execute(
                "DELETE FROM user_remember_tokens WHERE selector = ?",
                [$matches[1]],
                's'
            );
        }

        $this->expireRememberLoginCookie();
    }

    private function revokeAllRememberedLogins(int $userId): void
    {
        $this->db->execute("DELETE FROM user_remember_tokens WHERE user_id = ?", [$userId], 'i');
        $this->expireRememberLoginCookie();
    }

    /**
     * Update user profile
     */
    public function updatePersonalProfile(int $user_id, string $firstName, string $lastName, string $email, ?string $phone = null)
    {
        try {
            $firstName = trim($firstName);
            $lastName = trim($lastName);
            if ($firstName === '' || $lastName === '') {
                throw new Exception('First name and last name are required.');
            }
            $fullname = self::formatName([
                'first_name' => $firstName,
                'last_name' => $lastName,
            ]);
            $fullNameLength = function_exists('mb_strlen') ? mb_strlen($fullname, 'UTF-8') : strlen($fullname);
            if ($fullNameLength > 100) {
                throw new Exception('First name and last name must total no more than 100 characters.');
            }
            if ($phone !== null && trim($phone) !== '') {
                $phoneDigits = preg_replace('/\D+/', '', trim($phone)) ?? '';
                if (strlen($phoneDigits) !== 11) {
                    throw new Exception('Enter a valid 11-digit phone number.');
                }
            }
            $existing = $this->db->fetchOne(
                "SELECT email, fullname, role FROM users WHERE id = ? LIMIT 1",
                [$user_id],
                "i"
            );

            if ($phone === null) {
                $query = "UPDATE users SET first_name = ?, last_name = ?, fullname = ?, email = ? WHERE id = ?";
                $this->db->execute($query, [$firstName, $lastName, $fullname, $email, $user_id], "ssssi");
            } else {
                $query = "UPDATE users SET first_name = ?, last_name = ?, fullname = ?, email = ?, phone = ? WHERE id = ?";
                $this->db->execute($query, [$firstName, $lastName, $fullname, $email, $phone, $user_id], "sssssi");
            }

            if (($existing['role'] ?? '') === self::ROLE_YOUTH) {
                if ($phone === null) {
                    $this->db->execute(
                        "UPDATE osy_profiles SET first_name = ?, last_name = ?, email = ?, updated_at = NOW() WHERE created_by = ?",
                        [$firstName, $lastName, $email, $user_id],
                        "sssi"
                    );
                } else {
                    $this->db->execute(
                        "UPDATE osy_profiles SET first_name = ?, last_name = ?, email = ?, phone = ?, updated_at = NOW() WHERE created_by = ?",
                        [$firstName, $lastName, $email, $phone, $user_id],
                        "ssssi"
                    );
                }
                if (class_exists('Cache')) {
                    (new Cache())->forgetPrefix('profiles_');
                    (new Cache())->forgetPrefix('dashboard_');
                    (new Cache())->forgetPrefix('reports_');
                    (new Cache())->forgetPrefix('verify_youth_');
                }
            }

            if ($existing && isset($existing['email']) && strcasecmp((string) $existing['email'], (string) $email) !== 0) {
                $this->sendActivityAlertEmail(
                    [
                        'id' => (int) $user_id,
                        'email' => (string) $email,
                        'fullname' => (string) $fullname,
                    ],
                    'Security Alert: Email Address Changed',
                    'Your account email address was changed. If this was not you, please secure your account immediately.'
                );
            }

            return [
                'success' => true,
                'message' => 'Profile updated successfully'
            ];
        } catch (Exception $e) {
            return [
                'success' => false,
                'message' => $e->getMessage()
            ];
        }
    }

    public function updateOrganizationProfile(int $user_id, string $organizationName, string $email, ?string $phone = null)
    {
        try {
            $organizationName = trim($organizationName);
            $organizationNameLength = function_exists('mb_strlen')
                ? mb_strlen($organizationName, 'UTF-8')
                : strlen($organizationName);
            if ($organizationName === '' || $organizationNameLength > 100) {
                throw new Exception('Organization name must be no more than 100 characters.');
            }
            if ($phone !== null && trim($phone) !== '') {
                $phoneDigits = preg_replace('/\D+/', '', trim($phone)) ?? '';
                if (strlen($phoneDigits) !== 11) {
                    throw new Exception('Enter a valid 11-digit phone number.');
                }
            }
            $existing = $this->db->fetchOne(
                "SELECT email FROM users WHERE id = ? LIMIT 1",
                [$user_id],
                "i"
            );

            if ($phone === null) {
                $query = "UPDATE users SET fullname = ?, email = ? WHERE id = ?";
                $this->db->execute($query, [$organizationName, $email, $user_id], "ssi");
            } else {
                $query = "UPDATE users SET fullname = ?, email = ?, phone = ? WHERE id = ?";
                $this->db->execute($query, [$organizationName, $email, $phone, $user_id], "sssi");
            }

            if ($existing && isset($existing['email']) && strcasecmp((string) $existing['email'], (string) $email) !== 0) {
                $this->sendActivityAlertEmail(
                    [
                        'id' => (int) $user_id,
                        'email' => (string) $email,
                        'fullname' => (string) $organizationName,
                    ],
                    'Security Alert: Email Address Changed',
                    'Your account email address was changed. If this was not you, please secure your account immediately.'
                );
            }

            return [
                'success' => true,
                'message' => 'Profile updated successfully'
            ];
        } catch (Exception $e) {
            return [
                'success' => false,
                'message' => $e->getMessage()
            ];
        }
    }

    public function updateProfile(int $user_id, string $fullname, string $email, ?string $phone = null)
    {
        return $this->updateOrganizationProfile($user_id, $fullname, $email, $phone);
    }

    public function updateUsername(int $userId, string $username): array
    {
        $username = trim($username);

        if (strlen($username) < 3 || strlen($username) > 50) {
            return ['success' => false, 'message' => 'Username must be between 3 and 50 characters.'];
        }
        if (!preg_match('/^[A-Za-z0-9._-]+$/', $username)) {
            return ['success' => false, 'message' => 'Username may contain only letters, numbers, periods, underscores, and hyphens.'];
        }

        try {
            $existing = $this->db->fetchOne(
                "SELECT id FROM users WHERE username = ? AND id <> ? LIMIT 1",
                [$username, $userId],
                "si"
            );
            if ($existing) {
                return ['success' => false, 'message' => 'Username already exists.'];
            }

            $this->db->execute(
                "UPDATE users SET username = ? WHERE id = ?",
                [$username, $userId],
                "si"
            );
            return ['success' => true, 'message' => 'Username updated successfully.', 'username' => $username];
        } catch (Exception $e) {
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    /**
     * Save details that are specific to a non-youth account role.
     */
    public function updateRoleProfile(int $user_id, string $role, array $data): array
    {
        $roleFields = [
            'admin' => ['job_title', 'department', 'office_location', 'bio'],
            'lydo' => ['job_title', 'department', 'office_location', 'bio'],
            'sk_chairman' => ['official_position', 'term_start', 'term_end', 'office_contact'],
            'employer' => ['organization_name', 'industry', 'organization_address', 'website', 'hiring_focus'],
            'training_provider' => ['organization_name', 'accreditation', 'organization_address', 'website', 'training_specializations'],
        ];

        if (!isset($roleFields[$role])) {
            return ['success' => false, 'message' => 'This role cannot edit role-specific profile details.'];
        }

        try {
            $currentUser = $this->db->fetchOne(
                "SELECT role FROM users WHERE id = ? LIMIT 1",
                [$user_id],
                'i'
            );
            if (!$currentUser || $currentUser['role'] !== $role) {
                throw new Exception('The account role changed. Refresh the page and try again.');
            }

            $fields = $roleFields[$role];
            $values = array_map(
                static fn(string $field) => ($data[$field] ?? '') === '' ? null : $data[$field],
                $fields
            );
            $columns = implode(', ', array_map(static fn(string $field) => "`{$field}`", $fields));
            $placeholders = implode(', ', array_fill(0, count($fields), '?'));
            $updates = implode(', ', array_map(
                static fn(string $field) => "`{$field}` = VALUES(`{$field}`)",
                $fields
            ));

            $query = "INSERT INTO `user_role_profiles` (`user_id`, `role`, {$columns})
                      VALUES (?, ?, {$placeholders})
                      ON DUPLICATE KEY UPDATE `role` = VALUES(`role`), {$updates}";
            $this->db->execute(
                $query,
                array_merge([$user_id, $role], $values),
                'is' . str_repeat('s', count($fields))
            );

            return ['success' => true, 'message' => 'Role profile details saved successfully.'];
        } catch (Exception $e) {
            error_log('Role profile update failed: ' . $e->getMessage());
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    /**
     * Ensure the schema required by non-youth account profiles is available.
     */
    public function ensureAccountProfileSchema(): void
    {
        static $checked = null;
        if ($checked || file_exists(dirname(__DIR__) . '/.schema_upgraded')) {
            $checked = true;
            return;
        }

        $userColumns = array_column($this->db->fetchAll("SHOW COLUMNS FROM `users`"), 'Field');
        if (!in_array('phone', $userColumns, true)) {
            $this->db->execute("ALTER TABLE `users` ADD COLUMN `phone` varchar(20) DEFAULT NULL AFTER `email`");
        }
        if (!in_array('image_path', $userColumns, true)) {
            $this->db->execute("ALTER TABLE `users` ADD COLUMN `image_path` varchar(255) DEFAULT NULL");
        }

        $roleProfileTable = $this->db->fetchOne("SHOW TABLES LIKE 'user_role_profiles'");
        if ($roleProfileTable) {
            $profileColumns = array_column($this->db->fetchAll("SHOW COLUMNS FROM `user_role_profiles`"), 'Field');
            $missingColumnDefinitions = [
                'role' => "varchar(32) NOT NULL DEFAULT ''",
                'job_title' => 'varchar(150) DEFAULT NULL',
                'department' => 'varchar(150) DEFAULT NULL',
                'office_location' => 'varchar(255) DEFAULT NULL',
                'bio' => 'text DEFAULT NULL',
                'official_position' => 'varchar(150) DEFAULT NULL',
                'term_start' => 'date DEFAULT NULL',
                'term_end' => 'date DEFAULT NULL',
                'office_contact' => 'varchar(50) DEFAULT NULL',
                'organization_name' => 'varchar(180) DEFAULT NULL',
                'industry' => 'varchar(120) DEFAULT NULL',
                'organization_address' => 'varchar(255) DEFAULT NULL',
                'website' => 'varchar(255) DEFAULT NULL',
                'hiring_focus' => 'text DEFAULT NULL',
                'accreditation' => 'varchar(180) DEFAULT NULL',
                'training_specializations' => 'text DEFAULT NULL',
                'updated_at' => 'datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP',
            ];
            foreach ($missingColumnDefinitions as $column => $definition) {
                if (!in_array($column, $profileColumns, true)) {
                    $this->db->execute("ALTER TABLE `user_role_profiles` ADD COLUMN `{$column}` {$definition}");
                }
            }

            return;
        }

        $this->db->execute("CREATE TABLE IF NOT EXISTS `user_role_profiles` (
            `user_id` int(11) NOT NULL,
            `role` varchar(32) NOT NULL,
            `job_title` varchar(150) DEFAULT NULL,
            `department` varchar(150) DEFAULT NULL,
            `office_location` varchar(255) DEFAULT NULL,
            `bio` text DEFAULT NULL,
            `official_position` varchar(150) DEFAULT NULL,
            `term_start` date DEFAULT NULL,
            `term_end` date DEFAULT NULL,
            `office_contact` varchar(50) DEFAULT NULL,
            `organization_name` varchar(180) DEFAULT NULL,
            `industry` varchar(120) DEFAULT NULL,
            `organization_address` varchar(255) DEFAULT NULL,
            `website` varchar(255) DEFAULT NULL,
            `hiring_focus` text DEFAULT NULL,
            `accreditation` varchar(180) DEFAULT NULL,
            `training_specializations` text DEFAULT NULL,
            `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (`user_id`),
            KEY `idx_user_role_profiles_role` (`role`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    }

    /**
     * Keep youth verification account states available on older installations.
     */
    public function ensureYouthVerificationSchema(): void
    {
        static $checked = null;
        if ($checked || file_exists(dirname(__DIR__) . '/.schema_upgraded')) {
            $checked = true;
            return;
        }

        $statusColumn = $this->db->fetchOne("SHOW COLUMNS FROM `users` LIKE 'status'");
        if ($statusColumn && stripos((string) ($statusColumn['Type'] ?? ''), 'action required') === false) {
            $this->db->execute(
                "ALTER TABLE `users`
                 MODIFY COLUMN `status` ENUM('Active','Pending','Declined','Suspended','Action Required')
                 DEFAULT 'Active'"
            );
        }
    }

    public function ensureProviderDocumentSchema(): void
    {
        static $checked = null;
        if ($checked || file_exists(dirname(__DIR__) . '/.schema_upgraded')) {
            $checked = true;
            return;
        }

        $column = $this->db->fetchOne("SHOW COLUMNS FROM `users` LIKE 'provider_document_path'");
        if (!$column) {
            $this->db->execute("ALTER TABLE `users` ADD COLUMN `provider_document_path` TEXT DEFAULT NULL AFTER `provider_type`");
            return;
        }

        if (stripos((string) ($column['Type'] ?? ''), 'text') === false) {
            $this->db->execute("ALTER TABLE `users` MODIFY COLUMN `provider_document_path` TEXT DEFAULT NULL");
        }
    }

    /**
     * Upload and update user profile image
     */
    public function updateProfileImage(int $user_id, array $file): array
    {
        $storedUploadPath = null;
        $databaseUpdated = false;
        try {
            if (!isset($file) || ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
                throw new Exception('No image file selected.');
            }
            if ($file['error'] !== UPLOAD_ERR_OK) {
                throw new Exception('File upload failed (error ' . $file['error'] . ').');
            }
            if ($file['size'] > 5242880) {
                throw new Exception('Image size exceeds 5MB limit.');
            }

            $ext = strtolower(pathinfo($file['name'] ?? '', PATHINFO_EXTENSION));
            $allowedImageTypes = [
                'image/jpeg' => ['jpg', 'jpeg'],
                'image/png' => ['png'],
                'image/gif' => ['gif'],
                'image/webp' => ['webp'],
            ];
            $fileInfo = new finfo(FILEINFO_MIME_TYPE);
            $mimeType = $fileInfo->file($file['tmp_name'] ?? '');
            if (!isset($allowedImageTypes[$mimeType]) || !in_array($ext, $allowedImageTypes[$mimeType], true)) {
                throw new Exception('Invalid image format. Allowed formats: JPG, PNG, GIF, WEBP.');
            }

            $filename = 'profile_user_' . $user_id . '_' . bin2hex(random_bytes(6)) . '.' . $ext;

            require_once __DIR__ . '/ImageOptimizer.php';
            ImageOptimizer::compressUploadedImage($file['tmp_name'], 900, 82);

            $relativePath = 'uploads/profiles/' . $filename;
            $storedUploadPath = $relativePath;
            UploadStorage::storeFile($file['tmp_name'], $relativePath, $mimeType);
            $this->db->execute("UPDATE users SET image_path = ? WHERE id = ?", [$relativePath, $user_id], 'si');
            $databaseUpdated = true;
            $_SESSION['image_path']    = $relativePath;
            $_SESSION['_image_cached'] = 1; // mark header image cache as warm

            // If user has an osy_profiles record, also update that
            try {
                $this->db->execute(
                    "UPDATE osy_profiles p
                     JOIN users u ON u.id = p.created_by AND u.role = 'youth'
                     SET p.image_path = ?
                     WHERE p.created_by = ?",
                    [$relativePath, $user_id],
                    'si'
                );
            } catch (Throwable $e) {
                // ignore
            }

            require_once __DIR__ . '/Cache.php';
            (new Cache())->forgetProfileImageData($user_id);

            return [
                'success' => true,
                'message' => 'Profile photo updated successfully',
                'image_path' => $relativePath
            ];
        } catch (Throwable $e) {
            if ($storedUploadPath !== null && !$databaseUpdated) {
                try {
                    if (!UploadStorage::delete($storedUploadPath)) {
                        error_log('Unable to clean up a profile image after the user update failed.');
                    }
                } catch (Throwable $cleanupException) {
                    error_log('Unable to clean up a profile image after the user update failed: ' . $cleanupException->getMessage());
                }
            }
            return [
                'success' => false,
                'message' => $e->getMessage()
            ];
        }
    }

    /**
     * Get all users
     */
    public function getAllUsers()
    {
        $query = "SELECT id, username, email, first_name, last_name,
                         CASE WHEN NULLIF(TRIM(CONCAT_WS(' ', first_name, last_name)), '') IS NOT NULL
                              THEN TRIM(CONCAT_WS(' ', first_name, last_name))
                              ELSE fullname END AS fullname,
                         role, created_at
                  FROM users ORDER BY created_at DESC";
        return $this->db->fetchAll($query);
    }

    /**
     * Check if user has permission
     */
    public function hasRole(string $role)
    {
        return isset($_SESSION['role']) && $_SESSION['role'] == $role;
    }

    /**
     * Change user password
     */
    public function changePassword(int $user_id, string $current_password, string $new_password)
    {
        try {
            $user = $this->db->fetchOne(
                "SELECT username, email, first_name, last_name, fullname, role, password FROM users WHERE id = ? LIMIT 1",
                [$user_id],
                "i"
            );

            if (!$user) {
                throw new Exception("User not found");
            }

            $user = self::normalizeNameParts($user);
            if (!password_verify($current_password, $user['password'])) {
                throw new Exception("Current password is incorrect");
            }

            $passwordValidation = $this->validateStrongPassword($new_password, [
                'username' => $user['username'] ?? '',
                'email' => $user['email'] ?? '',
                'first_name' => $user['first_name'] ?? '',
                'last_name' => $user['last_name'] ?? '',
                'fullname' => $user['fullname'] ?? '',
            ]);
            if (!$passwordValidation['valid']) {
                throw new Exception($passwordValidation['message']);
            }

            if ($this->isPasswordReused((int) $user_id, $new_password)) {
                throw new Exception('You cannot reuse any of your last 5 passwords.');
            }

            $hashed = password_hash($new_password, PASSWORD_BCRYPT);
            $query = "UPDATE users SET password = ?, temp_password_required = 0 WHERE id = ?";
            $this->db->execute($query, [$hashed, $user_id], "si");
            $this->rememberPassword((int) $user_id, $hashed);

            $this->sendActivityAlertEmail(
                [
                    'id' => (int) $user_id,
                    'email' => $user['email'] ?? '',
                    'fullname' => $user['fullname'] ?? $user['username'] ?? 'User',
                ],
                'Security Alert: Password Changed',
                'Your account password was changed. If this was not you, please contact support immediately.'
            );

            // Revoke all trusted devices when password changes — forces re-verification on all browsers
            $this->revokeAllTrustedDevices((int) $user_id);
            $this->revokeAllRememberedLogins((int) $user_id);

            return [
                'success' => true,
                'message' => 'Password changed successfully'
            ];
        } catch (Exception $e) {
            return [
                'success' => false,
                'message' => $e->getMessage()
            ];
        }
    }

    public function updatePasswordForSignupEdit(int $userId, string $newPassword): array
    {
        try {
            $user = $this->db->fetchOne(
                "SELECT username, email, first_name, last_name, fullname, role FROM users WHERE id = ? LIMIT 1",
                [$userId],
                'i'
            );
            if (!$user || ($user['role'] ?? '') !== self::ROLE_YOUTH) {
                throw new Exception('Youth account not found.');
            }

            $user = self::normalizeNameParts($user);
            $passwordValidation = $this->validateStrongPassword($newPassword, [
                'username' => $user['username'] ?? '',
                'email' => $user['email'] ?? '',
                'first_name' => $user['first_name'] ?? '',
                'last_name' => $user['last_name'] ?? '',
                'fullname' => $user['fullname'] ?? '',
            ]);
            if (!$passwordValidation['valid']) {
                throw new Exception($passwordValidation['message']);
            }
            if ($this->isPasswordReused($userId, $newPassword)) {
                throw new Exception('You cannot reuse any of your last 5 passwords.');
            }

            $hashedPassword = password_hash($newPassword, PASSWORD_BCRYPT);
            if (!$hashedPassword || !$this->db->execute(
                'UPDATE users SET password = ?, temp_password_required = 0 WHERE id = ? AND role = ?',
                [$hashedPassword, $userId, self::ROLE_YOUTH],
                'sis'
            )) {
                throw new Exception('Unable to update the password.');
            }

            $this->rememberPassword($userId, $hashedPassword);
            $this->revokeAllTrustedDevices($userId);
            $this->revokeAllRememberedLogins($userId);

            return ['success' => true, 'message' => 'Password updated successfully.'];
        } catch (Exception $e) {
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    /**
     * Create a new system user or provider account.
     * Provider accounts (employer / training_provider) are created with
     * is_active = 0 and status = 'Pending' so they cannot log in until
     * a LYDO admin explicitly approves them via approveProvider().
     */
    public function createUser(array $data)
    {
        try {
            $role = trim((string) ($data['role'] ?? ''));
            $isProvider = in_array($role, self::PROVIDER_ROLES, true);
            $firstName = trim((string) ($data['first_name'] ?? ''));
            $lastName = trim((string) ($data['last_name'] ?? ''));
            $fullname = trim((string) ($data['fullname'] ?? ''));
            if ($isProvider) {
                $fullname = trim((string) ($data['organization_name'] ?? $fullname));
            } else {
                if ($firstName === '' || $lastName === '') {
                    $legacyNameParts = self::splitLegacyName($fullname);
                    $firstName = $firstName !== '' ? $firstName : $legacyNameParts['first_name'];
                    $lastName = $lastName !== '' ? $lastName : $legacyNameParts['last_name'];
                }
                $fullname = self::formatName([
                    'first_name' => $firstName,
                    'last_name' => $lastName,
                    'organization_name' => $isProvider ? $fullname : '',
                ], '');
            }

            $required = ['username', 'email', 'role'];
            foreach ($required as $field) {
                if (empty($data[$field])) {
                    throw new Exception("{$field} is required");
                }
            }
            if ($fullname === '') {
                throw new Exception($isProvider ? 'organization_name is required' : 'First name and last name are required');
            }
            $fullNameLength = function_exists('mb_strlen') ? mb_strlen($fullname, 'UTF-8') : strlen($fullname);
            if ($fullNameLength > 100) {
                throw new Exception($isProvider ? 'Organization name must be no more than 100 characters' : 'First name and last name must total no more than 100 characters');
            }
            $phone = trim((string) ($data['phone'] ?? ''));
            if ($phone !== '') {
                $phoneDigits = preg_replace('/\D+/', '', $phone) ?? '';
                if (strlen($phoneDigits) !== 11) {
                    throw new Exception('Enter a valid 11-digit phone number');
                }
            }

            $existing = $this->db->fetchOne(
                "SELECT id FROM users WHERE username = ? OR email = ? LIMIT 1",
                [$data['username'], $data['email']],
                'ss'
            );
            if ($existing) {
                throw new Exception('Username or email already exists');
            }

            $validRoles = [
                self::ROLE_LYDO,
                self::ROLE_SK_CHAIRMAN,
                self::ROLE_YOUTH,
            ];
            if (!in_array($role, $validRoles, true)) {
                throw new Exception('Invalid role specified');
            }

            $passwordPlain = $data['password'] ?? $this->generateStrongTemporaryPassword();
            $passwordValidation = $this->validateStrongPassword($passwordPlain, [
                'username' => $data['username'] ?? '',
                'email'    => $data['email']    ?? '',
                'first_name' => $firstName,
                'last_name' => $lastName,
            ]);
            if (!$passwordValidation['valid']) {
                throw new Exception($passwordValidation['message']);
            }

            $hashedPassword = password_hash($passwordPlain, PASSWORD_BCRYPT);

            // Providers start inactive (is_active = 0) and in Pending status.
            // They can only log in after LYDO approves them (sets is_active = 1, status = 'Active').
            $isActive   = 1;
            $status     = $data['status'] ?? 'Active';

            // Wrap the insert + password-history in a transaction so a failure
            // in either step does not leave the DB in a partial state.
            $this->db->beginTransaction();
            try {
                $query = "INSERT INTO users
                    (username, email, phone, password, first_name, last_name, fullname, role, is_active, status,
                     barangay, provider_type, official_provider_key, provider_document_path,
                     temp_password_required, approval_remark, created_by, created_at)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())";
                $this->db->execute($query, [
                    $data['username'],
                    $data['email'],
                    $data['phone'] ?? null,
                    $hashedPassword,
                    $isProvider ? null : $firstName,
                    $isProvider ? null : $lastName,
                    $fullname,
                    $role,
                    $isActive,
                    $status,
                    $data['barangay'] ?? null,
                    $data['provider_type'] ?? null,
                    $data['official_provider_key'] ?? null,
                    $data['provider_document_path'] ?? null,
                    $data['temp_password_required'] ?? (($role === self::ROLE_YOUTH || $isProvider) ? 0 : 1),
                    $data['approval_remark'] ?? null,
                    $data['created_by'] ?? null,
                ], 'ssssssssisssssisi');

                $createdId = $this->db->lastInsertId();
                $this->rememberPassword((int) $createdId, $hashedPassword);

                if (isset($data['role_profile']) && is_array($data['role_profile'])) {
                    $profileResult = $this->updateRoleProfile((int) $createdId, $role, $data['role_profile']);
                    if (!$profileResult['success']) {
                        throw new Exception($profileResult['message']);
                    }
                }

                $this->db->commit();
            } catch (Exception $inner) {
                $this->db->rollback();
                throw $inner;
            }

            return [
                'success'  => true,
                'message'  => 'User created successfully',
                'user_id'  => $createdId,
                'id'       => $createdId,
                'password' => $passwordPlain,
            ];
        } catch (Exception $e) {
            return [
                'success' => false,
                'message' => $e->getMessage(),
            ];
        }
    }

    /**
     * Update provider approval status.
     * Approving sets is_active = 1 so the provider can log in.
     * Declining or suspending sets is_active = 0 to block access.
     */
    public function approveProvider(int $user_id, string $status = 'Active', ?string $remark = null)
    {
        try {
            $user = $this->db->fetchOne(
                "SELECT role, status FROM users WHERE id = ? LIMIT 1",
                [$user_id],
                'i'
            );
            if (!$user || !in_array($user['role'], self::PROVIDER_ROLES, true)) {
                throw new Exception('Provider account not found');
            }

            if ($user['status'] !== 'Pending') {
                throw new Exception('Only pending provider registrations can be approved or declined.');
            }

            $validStatuses = ['Active', 'Pending', 'Declined', 'Suspended'];
            if (!in_array($status, $validStatuses, true)) {
                throw new Exception('Invalid status');
            }

            // is_active follows the approval decision:
            //   Active   → 1 (can log in)
            //   anything else → 0 (blocked)
            $isActive = ($status === 'Active') ? 1 : 0;

            $this->db->execute(
                "UPDATE users SET status = ?, is_active = ?, approval_remark = ? WHERE id = ?",
                [$status, $isActive, $remark, $user_id],
                'sisi'
            );

            return [
                'success' => true,
                'message' => 'Provider approval status updated successfully',
            ];
        } catch (Exception $e) {
            return [
                'success' => false,
                'message' => $e->getMessage(),
            ];
        }
    }

    /**
     * Mark a user record as requiring a password reset
     */
    public function setTempPasswordRequired(int $user_id, bool $required = true)
    {
        try {
            $query = "UPDATE users SET temp_password_required = ? WHERE id = ?";
            $this->db->execute($query, [$required ? 1 : 0, $user_id], "ii");

            return [
                'success' => true,
                'message' => 'Password reset flag updated successfully'
            ];
        } catch (Exception $e) {
            return [
                'success' => false,
                'message' => $e->getMessage()
            ];
        }
    }

    /**
     * Get users by role
     */
    public function getUsersByRole(string $role, array $filters = [])
    {
        $query = "SELECT * FROM users WHERE role = ?";
        $params = [$role];
        $types = 's';

        if (isset($filters['status'])) {
            $query .= " AND status = ?";
            $params[] = $filters['status'];
            $types .= 's';
        }

        if (isset($filters['barangay'])) {
            $query .= " AND barangay = ?";
            $params[] = $filters['barangay'];
            $types .= 's';
        }

        if (isset($filters['approval_remark'])) {
            $query .= " AND approval_remark LIKE ?";
            $params[] = '%' . $filters['approval_remark'] . '%';
            $types .= 's';
        }

        $query .= " ORDER BY created_at DESC";

        return $this->db->fetchAll($query, $params, $types);
    }

    public function isOtpVerificationPending()
    {
        $pendingAuth = $_SESSION['pending_auth'] ?? null;
        $pendingUser = is_array($pendingAuth['user'] ?? null) ? $pendingAuth['user'] : null;
        $role = self::normalizeLoginRole($pendingUser['role'] ?? null);
        $loginRole = $pendingAuth['login_role'] ?? null;

        return is_array($pendingAuth)
            && is_array($pendingUser)
            && !empty($pendingUser['id'])
            && is_string($role)
            && in_array($role, self::LOGIN_ROLES, true)
            && $loginRole === $role;
    }

    public function getPendingOtpIdentityLabel()
    {
        if (!$this->isOtpVerificationPending()) {
            return '';
        }

        $email = $_SESSION['pending_auth']['user']['email'] ?? '';
        if ($email === '' || strpos($email, '@') === false) {
            return 'your email';
        }

        [$local, $domain] = explode('@', $email, 2);
        $maskedLocal = strlen($local) <= 2
            ? substr($local, 0, 1) . '*'
            : substr($local, 0, 2) . str_repeat('*', max(1, strlen($local) - 2));
        return $maskedLocal . '@' . $domain;
    }

    public function verifyEmailOtpForPendingLogin(string $otp, bool $trustDevice = false)
    {
        try {
            if (!$this->isOtpVerificationPending()) {
                throw new Exception('Your verification session has expired. Please log in again.');
            }

            $otp = trim($otp);
            if (!preg_match('/^\d{6}$/', $otp)) {
                throw new Exception('Enter a valid 6-digit verification code.');
            }

            $pendingUser = $_SESSION['pending_auth']['user'];
            $userId = (int) $pendingUser['id'];
            $loginRole = self::normalizeLoginRole(
                $_SESSION['pending_auth']['login_role'] ?? ($pendingUser['role'] ?? null)
            );
            $pendingRole = self::normalizeLoginRole($pendingUser['role'] ?? null);
            if (
                $loginRole === null
                || $pendingRole === null
                || $loginRole !== $pendingRole
            ) {
                unset($_SESSION['pending_auth']);
                throw new Exception('Verification session role is invalid. Please log in again.');
            }

            $account = $this->db->fetchOne(
                "SELECT id, role FROM users WHERE id = ? LIMIT 1",
                [$userId],
                'i'
            );
            $accountRole = self::normalizeLoginRole($account['role'] ?? null);
            if (!$account || $accountRole === null || $accountRole !== $pendingRole) {
                unset($_SESSION['pending_auth']);
                throw new Exception('The account role changed. Please log in again.');
            }

            if (($account['role'] ?? '') === 'admin') {
                $this->db->execute("UPDATE users SET role = 'lydo' WHERE id = ?", [$userId], "i");
            }
            $_SESSION['pending_auth']['login_role'] = $accountRole;
            $_SESSION['pending_auth']['user']['role'] = $accountRole;

            $otpRow = $this->db->fetchOne(
                "SELECT id, otp_hash, expires_at, attempts FROM user_2fa_codes WHERE user_id = ? AND consumed_at IS NULL ORDER BY id DESC LIMIT 1",
                [$userId],
                'i'
            );

            if (!$otpRow) {
                throw new Exception('Verification code not found. Please request a new code.');
            }

            if ((int) $otpRow['attempts'] >= self::OTP_MAX_ATTEMPTS) {
                unset($_SESSION['pending_auth']);
                throw new Exception('Too many verification attempts. Please log in again.');
            }

            $expiresAt = strtotime((string) $otpRow['expires_at']);
            if ($expiresAt !== false && $expiresAt < time()) {
                throw new Exception('Verification code expired. Please request a new code.');
            }

            if (!password_verify($otp, $otpRow['otp_hash'])) {
                $this->db->execute(
                    "UPDATE user_2fa_codes SET attempts = attempts + 1 WHERE id = ?",
                    [(int) $otpRow['id']],
                    'i'
                );
                throw new Exception('Invalid verification code.');
            }

            $this->db->execute(
                "UPDATE user_2fa_codes SET consumed_at = NOW() WHERE id = ?",
                [(int) $otpRow['id']],
                'i'
            );

            if ($trustDevice) {
                $_SESSION['pending_auth']['trust_device'] = true;
            }

            $this->completeLoginSessionFromPendingAuth();

            return [
                'success' => true,
                'message' => 'Verification successful.'
            ];
        } catch (Exception $e) {
            return [
                'success' => false,
                'message' => $e->getMessage()
            ];
        }
    }

    public function resendEmailOtpForPendingLogin()
    {
        try {
            if (!$this->isOtpVerificationPending()) {
                throw new Exception('Your verification session has expired. Please log in again.');
            }

            $nextAllowedAt = (int) ($_SESSION['pending_auth']['resend_available_at'] ?? 0);
            if ($nextAllowedAt > time()) {
                $wait = $nextAllowedAt - time();
                throw new Exception('Please wait ' . $wait . ' second(s) before requesting another code.');
            }

            $pendingUser = $_SESSION['pending_auth']['user'];
            $otpResult = $this->sendEmailOtpCode($pendingUser);
            if (!$otpResult['success']) {
                throw new Exception($otpResult['message']);
            }

            $_SESSION['pending_auth']['resend_available_at'] = time() + self::OTP_RESEND_COOLDOWN_SECONDS;

            return [
                'success' => true,
                'message' => 'A new verification code has been sent to your email.'
            ];
        } catch (Exception $e) {
            return [
                'success' => false,
                'message' => $e->getMessage()
            ];
        }
    }

    private function startEmailOtpLogin(array $pendingUser, bool $rememberLogin = false)
    {
        $canonicalRole = self::normalizeLoginRole($pendingUser['role'] ?? null);
        if ($canonicalRole === null) {
            return [
                'success' => false,
                'message' => 'This account has an invalid role.'
            ];
        }
        $pendingUser['role'] = $canonicalRole;
        $pendingUser['temp_password_required'] = $canonicalRole !== self::ROLE_YOUTH
            ? (int) ($pendingUser['temp_password_required'] ?? 0)
            : 0;

        if (empty($pendingUser['email']) || !filter_var($pendingUser['email'], FILTER_VALIDATE_EMAIL)) {
            return [
                'success' => false,
                'message' => 'A valid email address is required to complete login verification.'
            ];
        }

        $otpResult = $this->sendEmailOtpCode($pendingUser);
        if (!$otpResult['success']) {
            return $otpResult;
        }

        $_SESSION['pending_auth'] = [
            'user' => $pendingUser,
            'login_role' => $pendingUser['role'],
            'remember_login' => $rememberLogin,
            'resend_available_at' => time() + self::OTP_RESEND_COOLDOWN_SECONDS,
            'created_at' => time(),
        ];

        return [
            'success' => true
        ];
    }

    private function sendEmailOtpCode(array $pendingUser)
    {
        $userId = (int) ($pendingUser['id'] ?? 0);
        $email = trim((string) ($pendingUser['email'] ?? ''));
        if ($userId <= 0 || $email === '') {
            return [
                'success' => false,
                'message' => 'Unable to send verification code. Missing account details.'
            ];
        }

        $otpCode = (string) random_int(100000, 999999);
        $otpHash = password_hash($otpCode, PASSWORD_BCRYPT);

        $this->db->execute(
            "UPDATE user_2fa_codes SET consumed_at = NOW() WHERE user_id = ? AND consumed_at IS NULL",
            [$userId],
            'i'
        );

        $this->db->execute(
            "INSERT INTO user_2fa_codes (user_id, otp_hash, expires_at, attempts, created_at) VALUES (?, ?, DATE_ADD(NOW(), INTERVAL ? SECOND), 0, NOW())",
            [$userId, $otpHash, self::OTP_EXPIRY_SECONDS],
            'isi'
        );

        require_once __DIR__ . '/EmailService.php';
        $emailService = new EmailService($this->db);
        $subject = 'Your Login Verification Code';
        $body = $emailService->buildStyledEmail(
            'Email Verification Required',
            '<p>Hello,</p><p>Your one-time verification code is:</p><p style="font-size:30px;font-weight:800;letter-spacing:4px;margin:16px 0;color:#1d4ed8;">' . htmlspecialchars($otpCode) . '</p><p>This code expires in 10 minutes.</p><p>If you did not attempt to log in, please change your password immediately.</p>'
        );

        $sendResult = $emailService->send($email, $subject, $body);
        if (!$sendResult['success']) {
            return [
                'success' => false,
                'message' => 'Unable to send verification code email right now. Please try again later.'
            ];
        }

        return [
            'success' => true
        ];
    }

    private function completeLoginSessionFromPendingAuth()
    {
        $pendingUser = $_SESSION['pending_auth']['user'] ?? null;
        if (!$pendingUser || empty($pendingUser['id'])) {
            throw new Exception('Verification session is invalid.');
        }
        $pendingUser = self::normalizeNameParts($pendingUser);

        $role = self::normalizeLoginRole($pendingUser['role'] ?? null);
        $loginRole = self::normalizeLoginRole($_SESSION['pending_auth']['login_role'] ?? null);
        if (
            !is_string($role)
            || !in_array($role, self::LOGIN_ROLES, true)
            || $loginRole !== $role
        ) {
            unset($_SESSION['pending_auth']);
            throw new Exception('Verification session role is invalid. Please log in again.');
        }

        $this->replaceRememberLoginCookie(
            (int) $pendingUser['id'],
            !empty($_SESSION['pending_auth']['remember_login'])
        );

        if (session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
        }

        $_SESSION['user_id'] = (int) $pendingUser['id'];
        $_SESSION['username'] = $pendingUser['username'];
        $_SESSION['first_name'] = $pendingUser['first_name'] ?? '';
        $_SESSION['last_name'] = $pendingUser['last_name'] ?? '';
        $_SESSION['fullname'] = $pendingUser['fullname'];
        $_SESSION['role'] = $pendingUser['role'];
        $_SESSION['email'] = $pendingUser['email'];
        $_SESSION['status'] = $pendingUser['status'];
        $_SESSION['barangay'] = $pendingUser['barangay'] ?? null;
        $_SESSION['_status_checked_at'] = time();
        $this->cacheSessionProfileImage($pendingUser['image_path'] ?? null);
        $_SESSION['temp_password_required'] = ($pendingUser['role'] ?? '') !== self::ROLE_YOUTH
            ? (int) ($pendingUser['temp_password_required'] ?? 0)
            : 0;

        $this->user_id = (int) $pendingUser['id'];
        $this->username = $pendingUser['username'];
        $this->email = $pendingUser['email'];
        $this->firstName = $pendingUser['first_name'] ?? '';
        $this->lastName = $pendingUser['last_name'] ?? '';
        $this->role = $pendingUser['role'];


        // Set a fallback cookie so getLoginPageForRole() can redirect back to
        // the correct portal if the session cookie is ever lost mid-redirect.
        $secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || (!empty($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https');
        setcookie('last_login_role', $pendingUser['role'], [
            'expires'  => time() + (90 * 86400),
            'path'     => '/',
            'secure'   => $secure,
            'httponly' => false,   // readable by JS for portal detection
            'samesite' => 'Lax',
        ]);

        // Issue trusted device cookie if the user checked "Remember this device"
        if (!empty($_SESSION['pending_auth']['trust_device'])) {
            $ip    = $_SERVER['REMOTE_ADDR'] ?? '';
            $agent = $_SERVER['HTTP_USER_AGENT'] ?? '';
            $this->issueTrustedDeviceCookie((int) $pendingUser['id'], $ip, $agent);
        }

        if (!empty($pendingUser['is_new_device'])) {
            $ip = $_SERVER['REMOTE_ADDR'] ?? 'Unknown IP';
            $agent = $_SERVER['HTTP_USER_AGENT'] ?? 'Unknown browser';
            $this->sendActivityAlertEmail(
                $pendingUser,
                'Security Alert: New Login Activity',
                'We noticed a login from a new browser or network. IP: ' . htmlspecialchars($ip) . '. Browser: ' . htmlspecialchars(substr($agent, 0, 120)) . '. If this was not you, reset your password immediately.'
            );
        }

        unset($_SESSION['pending_auth']);
    }

    /**
     * Directly log in a user from a known user record (e.g. after signup verification).
     * Does NOT require pending_auth — the caller must have already verified identity.
     *
     * @param array $userRecord  Row from `users` table (must include id, username, email, role, and status)
     */
    public function forceLoginUser(array $userRecord): void
    {
        $userRecord = self::normalizeNameParts($userRecord);
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
        }
        unset($_SESSION['contact_verification_required']);

        $_SESSION['user_id']  = (int) $userRecord['id'];
        $_SESSION['username'] = $userRecord['username'];
        $_SESSION['first_name'] = $userRecord['first_name'] ?? '';
        $_SESSION['last_name'] = $userRecord['last_name'] ?? '';
        $_SESSION['fullname'] = $userRecord['fullname'] ?? '';
        $_SESSION['role']     = $userRecord['role'];
        $_SESSION['email']    = $userRecord['email'];
        $_SESSION['status']   = $userRecord['status'] ?? 'Active';
        $_SESSION['barangay'] = $userRecord['barangay'] ?? null;
        $_SESSION['temp_password_required'] = ($userRecord['role'] !== self::ROLE_YOUTH)
            ? (int) ($userRecord['temp_password_required'] ?? 0)
            : 0;

        $this->user_id  = (int) $userRecord['id'];
        $this->username = $userRecord['username'];
        $this->email    = $userRecord['email'];
        $this->firstName = $userRecord['first_name'] ?? '';
        $this->lastName = $userRecord['last_name'] ?? '';
        $this->role     = $userRecord['role'];

        $secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || (!empty($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https');
        setcookie('last_login_role', $userRecord['role'], [
            'expires'  => time() + (90 * 86400),
            'path'     => '/',
            'secure'   => $secure,
            'httponly' => false,
            'samesite' => 'Lax',
        ]);

    }

    private function validateStrongPassword(
        string $password,
        array $context = [],
        int $minimumLength = self::PASSWORD_MIN_LENGTH
    )
    {
        $password = (string) $password;

        if (strlen($password) < $minimumLength) {
            return [
                'valid' => false,
                'message' => 'Password must be at least ' . $minimumLength . ' characters long.'
            ];
        }

        if (!preg_match('/[A-Z]/', $password) || !preg_match('/[a-z]/', $password)) {
            return [
                'valid' => false,
                'message' => 'Password must include both uppercase and lowercase letters.'
            ];
        }

        if (!preg_match('/\d/', $password)) {
            return [
                'valid' => false,
                'message' => 'Password must include at least one number.'
            ];
        }

        if (!preg_match('/[^a-zA-Z0-9]/', $password)) {
            return [
                'valid' => false,
                'message' => 'Password must include at least one symbol.'
            ];
        }

        $lower = strtolower(trim($password));
        if (in_array($lower, $this->commonWeakPasswords, true)) {
            return [
                'valid' => false,
                'message' => 'This password is too common or weak. Please choose a stronger password.'
            ];
        }

        $keywords = [];
        if (!empty($context['username'])) {
            $keywords[] = strtolower((string) $context['username']);
        }
        if (!empty($context['email']) && strpos((string) $context['email'], '@') !== false) {
            $keywords[] = strtolower(substr((string) $context['email'], 0, strpos((string) $context['email'], '@')));
        }
        foreach (['first_name', 'last_name', 'fullname', 'organization_name'] as $nameField) {
            if (!empty($context[$nameField])) {
                $name = strtolower((string) $context[$nameField]);
                foreach (preg_split('/\s+/', $name) as $part) {
                    if ($part !== '') {
                        $keywords[] = $part;
                    }
                }
            }
        }

        foreach (array_unique($keywords) as $keyword) {
            if (strlen($keyword) >= 3 && strpos($lower, $keyword) !== false) {
                return [
                    'valid' => false,
                    'message' => 'Password must not contain your personal account details.'
                ];
            }
        }

        return ['valid' => true, 'message' => 'OK'];
    }

    private function isPasswordReused(int $userId, string $plainPassword)
    {
        $rows = $this->db->fetchAll(
            "SELECT password_hash FROM user_password_history WHERE user_id = ? ORDER BY id DESC LIMIT 5",
            [(int) $userId],
            'i'
        );

        foreach ($rows as $row) {
            if (!empty($row['password_hash']) && password_verify($plainPassword, $row['password_hash'])) {
                return true;
            }
        }

        return false;
    }

    private function rememberPassword(int $userId, string $hash)
    {
        $this->db->execute(
            "INSERT INTO user_password_history (user_id, password_hash, created_at) VALUES (?, ?, NOW())",
            [(int) $userId, $hash],
            'is'
        );

        $this->db->execute(
            "DELETE FROM user_password_history WHERE user_id = ? AND id NOT IN (SELECT id FROM (SELECT id FROM user_password_history WHERE user_id = ? ORDER BY id DESC LIMIT 5) t)",
            [(int) $userId, (int) $userId],
            'ii'
        );
    }

    private function generateStrongTemporaryPassword()
    {
        $upper = 'ABCDEFGHJKLMNPQRSTUVWXYZ';
        $lower = 'abcdefghijkmnopqrstuvwxyz';
        $digits = '23456789';
        $symbols = '!@#$%^&*()-_=+?';

        $passwordChars = [
            $upper[random_int(0, strlen($upper) - 1)],
            $lower[random_int(0, strlen($lower) - 1)],
            $digits[random_int(0, strlen($digits) - 1)],
            $symbols[random_int(0, strlen($symbols) - 1)],
        ];

        $all = $upper . $lower . $digits . $symbols;
        while (count($passwordChars) < 14) {
            $passwordChars[] = $all[random_int(0, strlen($all) - 1)];
        }

        shuffle($passwordChars);
        return implode('', $passwordChars);
    }

    /**
     * Check whether the current browser already has a valid trusted-device cookie
     * for this user. Returns true (skip OTP) or false (require OTP).
     */
    private function isKnownLoginContext(int $userId, string $ipAddress, string $userAgent): bool
    {
        $token = $_COOKIE[self::TRUSTED_DEVICE_COOKIE] ?? '';
        if ($token === '' || strlen($token) < 32) {
            return false;
        }

        // Find all non-expired device rows for this user and verify the token
        $rows = $this->db->fetchAll(
            "SELECT id, token_hash FROM user_trusted_devices
             WHERE user_id = ? AND expires_at > NOW()
             ORDER BY last_used_at DESC LIMIT 5",
            [$userId],
            'i'
        );

        foreach ($rows as $row) {
            if (password_verify($token, (string) $row['token_hash'])) {
                // Refresh last_used_at silently
                $this->db->execute(
                    "UPDATE user_trusted_devices SET last_used_at = NOW(), ip_address = ? WHERE id = ?",
                    [$ipAddress, (int) $row['id']],
                    'si'
                );
                return true;
            }
        }

        return false;
    }

    /**
     * Issue a new 90-day trusted device cookie and persist its hash to DB.
     * Called from completeLoginSessionFromPendingAuth() when user opts in.
     */
    private function issueTrustedDeviceCookie(int $userId, string $ipAddress, string $userAgent): void
    {
        // Generate a cryptographically secure 48-byte token → 64 hex chars
        $token     = bin2hex(random_bytes(48));
        $tokenHash = password_hash($token, PASSWORD_BCRYPT);
        $expiryTs  = time() + (self::TRUSTED_DEVICE_DAYS * 86400);

        // Build a human-readable label from the UA (best-effort)
        $deviceLabel = $this->parseDeviceLabel($userAgent);

        // Purge old expired entries for this user first
        $this->db->execute(
            "DELETE FROM user_trusted_devices WHERE user_id = ? AND expires_at <= NOW()",
            [$userId], 'i'
        );

        $this->db->execute(
            "INSERT INTO user_trusted_devices (user_id, token_hash, device_label, ip_address, expires_at)
             VALUES (?, ?, ?, ?, FROM_UNIXTIME(?))",
            [$userId, $tokenHash, $deviceLabel, $ipAddress, $expiryTs],
            'isssi'
        );

        // Set HttpOnly, Secure (when HTTPS), SameSite=Strict cookie
        $secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
        setcookie(self::TRUSTED_DEVICE_COOKIE, $token, [
            'expires'  => $expiryTs,
            'path'     => '/',
            'secure'   => $secure,
            'httponly' => true,
            'samesite' => 'Strict',
        ]);
    }

    /** Very lightweight browser/OS label parser – no external library needed. */
    private function parseDeviceLabel(string $userAgent): string
    {
        $ua = $userAgent;
        $os = 'Unknown OS';
        $browser = 'Unknown Browser';

        if (preg_match('/Windows NT/i', $ua))         $os = 'Windows';
        elseif (preg_match('/Mac OS X/i', $ua))        $os = 'macOS';
        elseif (preg_match('/Android/i', $ua))         $os = 'Android';
        elseif (preg_match('/iPhone|iPad/i', $ua))     $os = 'iOS';
        elseif (preg_match('/Linux/i', $ua))           $os = 'Linux';

        if (preg_match('/Edg\//i', $ua))               $browser = 'Edge';
        elseif (preg_match('/OPR\//i', $ua))           $browser = 'Opera';
        elseif (preg_match('/Chrome\//i', $ua))        $browser = 'Chrome';
        elseif (preg_match('/Firefox\//i', $ua))       $browser = 'Firefox';
        elseif (preg_match('/Safari\//i', $ua))        $browser = 'Safari';

        return "{$browser} on {$os}";
    }

    /**
     * Return a list of trusted devices for a user (for profile settings display).
     */
    public function getTrustedDevices(int $userId): array
    {
        return $this->db->fetchAll(
            "SELECT id, device_label, ip_address, created_at, last_used_at, expires_at
             FROM user_trusted_devices
             WHERE user_id = ? AND expires_at > NOW()
             ORDER BY last_used_at DESC",
            [$userId], 'i'
        );
    }

    /**
     * Revoke a specific trusted device for the current user.
     * Also clears the cookie if the revoked device matches the current one.
     */
    public function revokeTrustedDevice(int $userId, int $deviceId): bool
    {
        $affected = $this->db->execute(
            "DELETE FROM user_trusted_devices WHERE id = ? AND user_id = ?",
            [$deviceId, $userId], 'ii'
        );
        return $affected > 0;
    }

    /**
     * Revoke ALL trusted devices for a user (e.g. on password change).
     * Also clears the browser cookie.
     */
    public function revokeAllTrustedDevices(int $userId): void
    {
        $this->db->execute(
            "DELETE FROM user_trusted_devices WHERE user_id = ?",
            [$userId], 'i'
        );
        // Expire the cookie in the current browser
        setcookie(self::TRUSTED_DEVICE_COOKIE, '', [
            'expires'  => time() - 3600,
            'path'     => '/',
            'httponly' => true,
            'samesite' => 'Strict',
        ]);
    }

    private function sendActivityAlertEmail(array $userData, string $subject, string $message)
    {
        $userId = (int) ($userData['id'] ?? 0);
        $email = (string) ($userData['email'] ?? '');
        if ($userId <= 0 || $email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return;
        }


        require_once __DIR__ . '/EmailService.php';
        $emailService = new EmailService($this->db);
        $name = htmlspecialchars(self::formatName($userData, (string) ($userData['username'] ?? 'User')));
        $body = $emailService->buildStyledEmail(
            'Account Activity Alert',
            '<p>Hello ' . $name . ',</p><p>' . htmlspecialchars($message) . '</p><p>Time: ' . date('Y-m-d H:i:s') . '</p>'
        );
        $emailService->send($email, $subject, $body);
    }

    public function initiatePasswordReset(string $usernameOrEmail)
    {
        $user = $this->db->fetchOne("SELECT id, email, username FROM users WHERE username = ? OR email = ? LIMIT 1", [$usernameOrEmail, $usernameOrEmail], "ss");
        if (!$user) {
            return ['success' => true];
        }

        $otpCode = (string) random_int(100000, 999999);
        $otpHash = password_hash($otpCode, PASSWORD_BCRYPT);

        $this->db->execute(
            "UPDATE user_2fa_codes SET consumed_at = NOW() WHERE user_id = ? AND consumed_at IS NULL",
            [$user['id']],
            'i'
        );
        $this->db->execute(
            "INSERT INTO user_2fa_codes (user_id, otp_hash, expires_at, attempts, created_at) VALUES (?, ?, DATE_ADD(NOW(), INTERVAL ? SECOND), 0, NOW())",
            [$user['id'], $otpHash, self::OTP_EXPIRY_SECONDS],
            'isi'
        );

        require_once __DIR__ . '/EmailService.php';
        $emailService = new EmailService($this->db);
        $subject = 'Password Reset Verification Code';
        $body = $emailService->buildStyledEmail(
            'Password Reset Verification',
            '<p>Hello,</p><p>You requested a password reset. Your verification code is:</p><p style="font-size:30px;font-weight:800;letter-spacing:4px;margin:16px 0;color:#1d4ed8;">' . htmlspecialchars($otpCode) . '</p><p>This code expires in 10 minutes. If you did not request this, please ignore this email.</p>'
        );

        $sendResult = $emailService->send($user['email'], $subject, $body);
        if (!$sendResult['success']) {
            unset($_SESSION['pwd_reset']);
            return ['success' => false, 'message' => $sendResult['message'] ?? 'Unable to send the password reset code at this time.'];
        }

        $_SESSION['pwd_reset'] = [
            'user_id' => $user['id'],
            'email' => $user['email'],
            'verified' => false,
            'resend_available_at' => time() + self::OTP_RESEND_COOLDOWN_SECONDS,
        ];

        return ['success' => true];
    }

    /**
     * Resend the password reset OTP (respecting cooldown).
     * Returns an array with 'success' and 'message'.
     */
    public function resendPasswordResetOtp()
    {
        // Ensure a password reset session exists
        if (empty($_SESSION['pwd_reset']['user_id'])) {
            return ['success' => false, 'message' => 'Session expired. Please request a new password reset.'];
        }
        $userId = (int) $_SESSION['pwd_reset']['user_id'];
        $now = time();
        $availableAt = $_SESSION['pwd_reset']['resend_available_at'] ?? 0;
        if ($now < $availableAt) {
            $seconds = $availableAt - $now;
            return ['success' => false, 'message' => "Please wait $seconds seconds before resending the code."];
        }
        // Retrieve email from session data
        $email = $_SESSION['pwd_reset']['email'] ?? '';
        if (empty($email) || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return ['success' => false, 'message' => 'Invalid session email.'];
        }
        // Generate new OTP
        $otpCode = (string) random_int(100000, 999999);
        $otpHash = password_hash($otpCode, PASSWORD_BCRYPT);
        // Invalidate previous unused codes
        $this->db->execute(
            "UPDATE user_2fa_codes SET consumed_at = NOW() WHERE user_id = ? AND consumed_at IS NULL",
            [$userId],
            'i'
        );
        // Insert new OTP
        $this->db->execute(
            "INSERT INTO user_2fa_codes (user_id, otp_hash, expires_at, attempts, created_at) VALUES (?, ?, DATE_ADD(NOW(), INTERVAL ? SECOND), 0, NOW())",
            [$userId, $otpHash, self::OTP_EXPIRY_SECONDS],
            'isi'
        );
        // Send email
        require_once __DIR__ . '/EmailService.php';
        $emailService = new EmailService($this->db);
        $subject = 'Password Reset Verification Code (Resend)';
        $body = $emailService->buildStyledEmail(
            'Password Reset Verification',
            '<p>Hello,</p>' .
                '<p>You requested a new password reset code. Your verification code is:</p>' .
                '<p style="font-size:30px;font-weight:800;letter-spacing:4px;margin:16px 0;color:#1d4ed8;">' . htmlspecialchars($otpCode) . '</p>' .
                '<p>This code expires in 10 minutes. If you did not request this, please ignore this email.</p>'
        );
        $sendResult = $emailService->send($email, $subject, $body);
        if (!$sendResult['success']) {
            return ['success' => false, 'message' => $sendResult['message'] ?? 'Unable to resend the verification code right now.'];
        }
        // Update cooldown timestamp
        $_SESSION['pwd_reset']['resend_available_at'] = $now + self::OTP_RESEND_COOLDOWN_SECONDS;
        return ['success' => true, 'message' => 'A new verification code has been sent to your email.'];
    }

    public function verifyPasswordResetOtp(string $otp)
    {
        try {
            if (empty($_SESSION['pwd_reset']['user_id'])) {
                throw new Exception('Session expired. Please request a new password reset.');
            }

            $userId = (int) $_SESSION['pwd_reset']['user_id'];
            $otp = trim($otp);
            if (!preg_match('/^\d{6}$/', $otp)) {
                throw new Exception('Enter a valid 6-digit verification code.');
            }

            $otpRow = $this->db->fetchOne(
                "SELECT id, otp_hash, expires_at, attempts FROM user_2fa_codes WHERE user_id = ? AND consumed_at IS NULL ORDER BY id DESC LIMIT 1",
                [$userId],
                'i'
            );

            if (!$otpRow) {
                throw new Exception('Verification code not found. Please request a new code.');
            }
            if ((int) $otpRow['attempts'] >= self::OTP_MAX_ATTEMPTS) {
                unset($_SESSION['pwd_reset']);
                throw new Exception('Too many verification attempts. Please try again later.');
            }

            $expiresAt = strtotime((string) $otpRow['expires_at']);
            if ($expiresAt !== false && $expiresAt < time()) {
                throw new Exception('Verification code expired. Please request a new code.');
            }

            if (!password_verify($otp, $otpRow['otp_hash'])) {
                $this->db->execute("UPDATE user_2fa_codes SET attempts = attempts + 1 WHERE id = ?", [(int) $otpRow['id']], 'i');
                throw new Exception('Invalid verification code.');
            }

            $this->db->execute("UPDATE user_2fa_codes SET consumed_at = NOW() WHERE id = ?", [(int) $otpRow['id']], 'i');

            $_SESSION['pwd_reset']['verified'] = true;
            return ['success' => true, 'message' => 'Verification successful.'];
        } catch (Exception $e) {
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    public function completePasswordReset(string $newPassword)
    {
        try {
            if (empty($_SESSION['pwd_reset']['user_id']) || empty($_SESSION['pwd_reset']['verified'])) {
                throw new Exception('Session expired or not verified. Please start over.');
            }

            $userId = (int) $_SESSION['pwd_reset']['user_id'];

            $userRow = $this->db->fetchOne("SELECT username, email, first_name, last_name, fullname, role FROM users WHERE id = ? LIMIT 1", [$userId], "i");
            if (!$userRow) {
                throw new Exception("User not found.");
            }
            $userRow = self::normalizeNameParts($userRow);
            $passwordValidation = $this->validateStrongPassword($newPassword, [
                'username' => $userRow['username'] ?? '',
                'email' => $userRow['email'] ?? '',
                'first_name' => $userRow['first_name'] ?? '',
                'last_name' => $userRow['last_name'] ?? '',
                'fullname' => $userRow['fullname'] ?? '',
            ]);
            if (!$passwordValidation['valid']) {
                throw new Exception($passwordValidation['message']);
            }
            if ($this->isPasswordReused($userId, $newPassword)) {
                throw new Exception('You cannot reuse any of your last 5 passwords.');
            }

            $hashed = password_hash($newPassword, PASSWORD_BCRYPT);
            $this->db->execute("UPDATE users SET password = ?, temp_password_required = 0 WHERE id = ?", [$hashed, $userId], "si");
            $this->rememberPassword($userId, $hashed);
            $this->revokeAllRememberedLogins($userId);

            unset($_SESSION['pwd_reset']);

            return ['success' => true, 'message' => 'Password reset successfully. You can now log in.'];
        } catch (Exception $e) {
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }
}
