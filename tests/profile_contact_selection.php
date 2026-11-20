<?php

require_once __DIR__ . '/../Classes/OSYProfile.php';

function assertProfileContactSelection(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$reflection = new ReflectionClass(OSYProfile::class);
$profile = $reflection->newInstanceWithoutConstructor();
$profileSelect = $reflection->getMethod('profileSelect');
$profileSelect->setAccessible(true);
$query = $profileSelect->invoke($profile, '1=1');

assertProfileContactSelection(
    strpos($query, "COALESCE(NULLIF(p.email, ''), u.email) AS email") !== false,
    'A profile email must take precedence over the linked user email.'
);
assertProfileContactSelection(
    strpos($query, 'p.phone AS phone') !== false,
    'Profile reads must work when the users table has no phone column.'
);
assertProfileContactSelection(
    strpos($query, "NULLIF(p.image_path, '') AS image_path") !== false,
    'Profile reads must work when the users table has no image_path column.'
);

$hasUserPhone = $reflection->getProperty('usersHavePhoneColumn');
$hasUserPhone->setAccessible(true);
$hasUserPhone->setValue($profile, true);
$hasUserImagePath = $reflection->getProperty('usersHaveImagePathColumn');
$hasUserImagePath->setAccessible(true);
$hasUserImagePath->setValue($profile, true);
$query = $profileSelect->invoke($profile, '1=1');

assertProfileContactSelection(
    strpos($query, "COALESCE(NULLIF(p.phone, ''), u.phone) AS phone") !== false,
    'A profile phone must take precedence when the linked users table has phone data.'
);
assertProfileContactSelection(
    strpos($query, "COALESCE(NULLIF(u.image_path, ''), NULLIF(p.image_path, '')) AS image_path") !== false,
    'A linked user image must remain the fallback when that column exists.'
);

echo "Profile contact selection checks passed.\n";
