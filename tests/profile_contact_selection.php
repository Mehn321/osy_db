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
$profileColumns = $reflection->getProperty('profileColumns');
$profileColumns->setValue($profile, ['email', 'phone', 'image_path']);
$hasUserEmail = $reflection->getProperty('usersHaveEmailColumn');
$hasUserEmail->setValue($profile, true);
$profileSelect = $reflection->getMethod('profileSelect');
$query = $profileSelect->invoke($profile, '1=1');

assertProfileContactSelection(
    strpos($query, "COALESCE(NULLIF(p.email, ''), u.email) AS email") !== false,
    'A profile email must take precedence over the linked user email.'
);
assertProfileContactSelection(
    strpos($query, "NULLIF(p.phone, '') AS phone") !== false,
    'Profile phone data must be selected when the users table has no phone column.'
);
assertProfileContactSelection(
    strpos($query, "NULLIF(p.image_path, '') AS image_path") !== false,
    'Profile reads must work when the users table has no image_path column.'
);

$hasUserPhone = $reflection->getProperty('usersHavePhoneColumn');
$hasUserPhone->setValue($profile, true);
$hasUserImagePath = $reflection->getProperty('usersHaveImagePathColumn');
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

$profileColumns->setValue($profile, ['id', 'created_by', 'image_path']);
$query = $profileSelect->invoke($profile, '1=1');
assertProfileContactSelection(
    strpos($query, 'u.email AS email') !== false && strpos($query, 'p.email') === false,
    'Profile reads must use the linked user email when the profile table has no email column.'
);
assertProfileContactSelection(
    strpos($query, 'u.phone AS phone') !== false && strpos($query, 'p.phone') === false,
    'Profile reads must use the linked user phone when the profile table has no phone column.'
);

$profileListSelect = $reflection->getMethod('profileListSelect');
$query = $profileListSelect->invoke($profile, '1=1');
assertProfileContactSelection(
    strpos($query, 'identity_document_path') === false
        && strpos($query, 'certificate_document_path') === false,
    'Paginated profile lists must omit document fields to keep responses lightweight.'
);

echo "Profile contact selection checks passed.\n";
