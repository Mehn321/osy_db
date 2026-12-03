<?php

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../Classes/UploadStorage.php';

if (!UploadStorage::isR2Enabled()) {
    fwrite(STDERR, "Set UPLOAD_STORAGE=r2 before running this migration.\n");
    exit(1);
}

$uploadsRoot = UploadStorage::getUploadRoot();
if (!is_dir($uploadsRoot)) {
    fwrite(STDERR, "The local uploads directory does not exist.\n");
    exit(1);
}

$files = [];
$totalBytes = 0;
$iterator = new RecursiveIteratorIterator(
    new RecursiveDirectoryIterator($uploadsRoot, FilesystemIterator::SKIP_DOTS)
);

foreach ($iterator as $file) {
    if (!$file->isFile() || $file->isLink()) {
        continue;
    }

    $files[] = $file->getPathname();
    $totalBytes += $file->getSize();
}

$totalMegabytes = round($totalBytes / 1024 / 1024, 2);
fwrite(STDOUT, count($files) . " file(s), {$totalMegabytes} MB total.\n");

if (!in_array('--execute', $argv, true)) {
    fwrite(STDOUT, "Dry run only. Add --execute to upload these files to the private R2 bucket.\n");
    exit(0);
}

$rootPrefix = rtrim($uploadsRoot, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
$uploaded = 0;
foreach ($files as $filePath) {
    $relativePath = substr($filePath, strlen($rootPrefix));
    $key = 'uploads/' . str_replace(DIRECTORY_SEPARATOR, '/', $relativePath);
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($filePath) ?: 'application/octet-stream';

    try {
        UploadStorage::storeFile($filePath, $key, $mime);
        $uploaded++;
    } catch (Throwable $exception) {
        fwrite(STDERR, "Migration stopped after {$uploaded} file(s): " . $exception->getMessage() . "\n");
        exit(1);
    }
}

fwrite(STDOUT, "Uploaded {$uploaded} file(s) to R2.\n");
