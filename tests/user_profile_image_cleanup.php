<?php

require_once __DIR__ . '/../Classes/Database.php';
require_once __DIR__ . '/../Classes/User.php';

class UserProfileImageCleanupTestDatabase extends Database
{
    public function __construct()
    {
    }

    public function execute(string $query, array $params = [], string $types = ''): int
    {
        throw new RuntimeException('Simulated profile image database failure.');
    }
}

function assertUserProfileImageCleanup(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$uploadsRoot = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'osy-user-image-' . bin2hex(random_bytes(8));
if (!mkdir($uploadsRoot, 0700, true)) {
    throw new RuntimeException('Unable to create a temporary profile image directory.');
}

$sourcePath = $uploadsRoot . DIRECTORY_SEPARATOR . 'source.png';
file_put_contents(
    $sourcePath,
    base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/r9sAAAAASUVORK5CYII=')
);
putenv('UPLOAD_STORAGE=local');
putenv('UPLOADS_LOCAL_ROOT=' . $uploadsRoot);
$_SESSION = [];

try {
    $userReflection = new ReflectionClass(User::class);
    $user = $userReflection->newInstanceWithoutConstructor();
    $databaseProperty = $userReflection->getProperty('db');
    $databaseProperty->setAccessible(true);
    $databaseProperty->setValue($user, new UserProfileImageCleanupTestDatabase());

    $result = $user->updateProfileImage(42, [
        'name' => 'avatar.png',
        'tmp_name' => $sourcePath,
        'error' => UPLOAD_ERR_OK,
        'size' => filesize($sourcePath),
    ]);

    $storedImages = glob($uploadsRoot . DIRECTORY_SEPARATOR . 'profiles' . DIRECTORY_SEPARATOR . '*') ?: [];
    assertUserProfileImageCleanup(
        empty($result['success']) && $storedImages === [],
        'A new profile image must be deleted if its database update fails.'
    );
} finally {
    if (is_file($sourcePath)) {
        unlink($sourcePath);
    }
    $profileDirectory = $uploadsRoot . DIRECTORY_SEPARATOR . 'profiles';
    if (is_dir($profileDirectory)) {
        rmdir($profileDirectory);
    }
    rmdir($uploadsRoot);
    putenv('UPLOAD_STORAGE');
    putenv('UPLOADS_LOCAL_ROOT');
}

echo "User profile image cleanup checks passed.\n";
