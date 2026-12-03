<?php
require_once __DIR__ . '/../Classes/UploadStorage.php';

function assertUploadStorage(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$uploadsRoot = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'osy-upload-storage-' . bin2hex(random_bytes(8));
if (!mkdir($uploadsRoot, 0700, true)) {
    throw new RuntimeException('Unable to create a temporary storage directory.');
}

putenv('UPLOAD_STORAGE=local');
putenv('UPLOADS_LOCAL_ROOT=' . $uploadsRoot);

try {
    $sourcePath = $uploadsRoot . DIRECTORY_SEPARATOR . 'source.txt';
    file_put_contents($sourcePath, 'private upload test');

    UploadStorage::storeFile($sourcePath, 'uploads/profiles/test.txt', 'text/plain');
    $storedPath = UploadStorage::getLocalPath('uploads/profiles/test.txt');
    assertUploadStorage(
        $storedPath !== null && file_get_contents($storedPath) === 'private upload test',
        'The local adapter must store and retrieve uploads using the existing uploads key format.'
    );

    assertUploadStorage(
        UploadStorage::delete('/uploads/profiles/test.txt')
            && UploadStorage::getLocalPath('uploads/profiles/test.txt') === null,
        'The local adapter must delete stored uploads.'
    );

    assertUploadStorage(
        UploadStorage::isProfileImageKey('uploads/profiles/avatar.jpg'),
        'The thumbnail route must accept profile image keys.'
    );
    assertUploadStorage(
        !UploadStorage::isProfileImageKey('uploads/govt_ids/id.jpg')
            && !UploadStorage::isProfileImageKey('uploads/certifications/proof.pdf')
            && !UploadStorage::isProfileImageKey('uploads/providers/proof.pdf')
            && !UploadStorage::isProfileImageKey('uploads/attachments/document.jpg'),
        'The thumbnail route must reject private document and attachment keys.'
    );

    $traversalRejected = false;
    try {
        UploadStorage::getLocalPath('uploads/../outside.txt');
    } catch (InvalidArgumentException $exception) {
        $traversalRejected = true;
    }
    assertUploadStorage($traversalRejected, 'Upload keys must not escape the uploads directory.');
} finally {
    if (is_file($sourcePath)) {
        unlink($sourcePath);
    }
    if (is_dir($uploadsRoot . DIRECTORY_SEPARATOR . 'profiles')) {
        rmdir($uploadsRoot . DIRECTORY_SEPARATOR . 'profiles');
    }
    rmdir($uploadsRoot);
    putenv('UPLOAD_STORAGE');
    putenv('UPLOADS_LOCAL_ROOT');
}

echo "Upload storage checks passed.\n";
