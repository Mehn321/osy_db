<?php

require_once __DIR__ . '/../Classes/ProviderDocumentStorage.php';

function assertProviderDocumentStorage(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$uploadsRoot = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'osy-provider-document-' . bin2hex(random_bytes(8));
if (!mkdir($uploadsRoot, 0700, true)) {
    throw new RuntimeException('Unable to create a temporary provider document directory.');
}

putenv('UPLOAD_STORAGE=local');
putenv('UPLOADS_LOCAL_ROOT=' . $uploadsRoot);

try {
    $sourcePath = $uploadsRoot . DIRECTORY_SEPARATOR . 'proof.pdf';
    file_put_contents($sourcePath, "%PDF-1.4\nprovider proof");

    $storedPath = ProviderDocumentStorage::store($sourcePath, 'application/pdf');
    $resolvedPath = UploadStorage::getLocalPath($storedPath);

    assertProviderDocumentStorage(
        strpos($storedPath, '/uploads/providers/provider_doc_') === 0
            && $resolvedPath !== null
            && file_get_contents($resolvedPath) === "%PDF-1.4\nprovider proof",
        'Provider documents must retain their existing logical key and use shared storage.'
    );

    assertProviderDocumentStorage(
        UploadStorage::delete($storedPath) && UploadStorage::getLocalPath($storedPath) === null,
        'Provider documents must be deletable through the shared storage adapter.'
    );

    $unsupportedTypeRejected = false;
    try {
        ProviderDocumentStorage::store($sourcePath, 'text/plain');
    } catch (InvalidArgumentException $exception) {
        $unsupportedTypeRejected = true;
    }
    assertProviderDocumentStorage($unsupportedTypeRejected, 'Unsupported provider document types must be rejected.');
} finally {
    if (is_file($sourcePath ?? '')) {
        unlink($sourcePath);
    }
    if (is_dir($uploadsRoot . DIRECTORY_SEPARATOR . 'providers')) {
        rmdir($uploadsRoot . DIRECTORY_SEPARATOR . 'providers');
    }
    rmdir($uploadsRoot);
    putenv('UPLOAD_STORAGE');
    putenv('UPLOADS_LOCAL_ROOT');
}

echo "Provider document storage checks passed.\n";
