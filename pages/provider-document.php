<?php
require_once __DIR__ . '/../init.php';
require_once __DIR__ . '/../Classes/User.php';
require_once __DIR__ . '/../Classes/ImageOptimizer.php';
require_once __DIR__ . '/../Classes/UploadStorage.php';

requireLogin();
requireRole('lydo');
session_write_close();
$userModel = new User($database);
$userModel->ensureProviderDocumentSchema();

$providerId = isset($_GET['provider_id']) && ctype_digit($_GET['provider_id']) ? (int) $_GET['provider_id'] : 0;
if ($providerId <= 0) {
    http_response_code(400);
    exit('Invalid provider document request.');
}

$provider = $database->fetchOne(
    "SELECT provider_document_path FROM users WHERE id = ? AND role IN ('employer', 'training_provider') LIMIT 1",
    [$providerId],
    'i'
);
if (!$provider || empty($provider['provider_document_path'])) {
    http_response_code(404);
    exit('Provider document not found.');
}

$storedPaths = json_decode((string) $provider['provider_document_path'], true);
$documentPaths = is_array($storedPaths)
    ? array_values(array_filter($storedPaths, static fn($path) => is_string($path) && $path !== ''))
    : [(string) $provider['provider_document_path']];
$documentIndex = isset($_GET['index']) && ctype_digit((string) $_GET['index']) ? (int) $_GET['index'] : 0;
$storedPath = $documentPaths[$documentIndex] ?? '';
if ($storedPath === '') {
    http_response_code(404);
    exit('Provider document not found.');
}

$documentName = basename($storedPath);
try {
    $documentPath = UploadStorage::getLocalPath($storedPath);
    if ($documentPath === null) {
        $documentPath = UploadStorage::getLocalPath('uploads/providers/' . $documentName);
    }
} catch (InvalidArgumentException $exception) {
    $documentPath = null;
}
if ($documentPath === null || !is_file($documentPath)) {
    http_response_code(404);
    exit('Provider document not found.');
}

$mime = (new finfo(FILEINFO_MIME_TYPE))->file($documentPath);
if (!in_array($mime, ['image/jpeg', 'image/png', 'application/pdf'], true)) {
    http_response_code(415);
    exit('Unsupported provider document.');
}

$requestedWidth = isset($_GET['w']) && is_numeric($_GET['w']) ? (int) $_GET['w'] : 0;
$downloadName = 'provider-proof-' . $providerId . '.' . pathinfo($documentName, PATHINFO_EXTENSION);

if ($requestedWidth > 0 && $mime !== 'application/pdf') {
    ImageOptimizer::serveImage($documentPath, $requestedWidth, 'private, no-cache', $downloadName);
}

$etag = '"' . sha1($documentPath . '|' . filesize($documentPath) . '|' . filemtime($documentPath)) . '"';
header('Cache-Control: private, no-cache');
header('ETag: ' . $etag);
if (isset($_SERVER['HTTP_IF_NONE_MATCH']) && trim((string) $_SERVER['HTTP_IF_NONE_MATCH']) === $etag) {
    http_response_code(304);
    exit;
}

header('Content-Type: ' . $mime);
header('Content-Length: ' . filesize($documentPath));
header('Content-Disposition: inline; filename="' . $downloadName . '"');
header('X-Content-Type-Options: nosniff');
readfile($documentPath);
exit;
