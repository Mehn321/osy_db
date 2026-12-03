<?php
/**
 * Authenticated Thumbnail Endpoint
 *
 * Serves resized, disk-cached thumbnails (WebP/JPEG) for uploaded profile photos
 * so tables and avatars download ~3 KB instead of multi-megabyte originals.
 */
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../Classes/ImageOptimizer.php';
require_once __DIR__ . '/../Classes/UploadStorage.php';

if (!isset($_SESSION['user_id'])) {
    http_response_code(401);
    exit('Unauthorized');
}

// Release session lock immediately so parallel table avatar requests never block each other.
session_write_close();

$src = trim((string) ($_GET['src'] ?? ''));
$width = isset($_GET['w']) && is_numeric($_GET['w']) ? (int) $_GET['w'] : 96;

if ($src === '') {
    http_response_code(400);
    exit('Missing image source.');
}

// Thumbnails are only used for profile photos; private documents use authorized document routes.
$cleanSrc = ltrim(str_replace(['\\', "\0"], ['/', ''], $src), '/');
if (!UploadStorage::isProfileImageKey($cleanSrc)) {
    http_response_code(403);
    exit('Forbidden image path.');
}

try {
    $candidate = UploadStorage::getLocalPath($cleanSrc);
} catch (InvalidArgumentException $exception) {
    http_response_code(403);
    exit('Forbidden image path.');
}
if ($candidate === null) {
    http_response_code(404);
    exit('Image not found.');
}

$mime = ImageOptimizer::detectMime($candidate);
if (!in_array($mime, ['image/jpeg', 'image/png', 'image/gif', 'image/webp'], true)) {
    http_response_code(415);
    exit('Unsupported image type.');
}

ImageOptimizer::serveImage($candidate, $width, 'private, max-age=604800');
