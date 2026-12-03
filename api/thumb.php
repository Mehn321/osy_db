<?php
/**
 * Authenticated Thumbnail Endpoint
 *
 * Serves resized, disk-cached thumbnails (WebP/JPEG) for uploaded profile photos
 * so tables and avatars download ~3 KB instead of multi-megabyte originals.
 */
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../Classes/ImageOptimizer.php';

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

// Restrict strictly to files inside /uploads/
$cleanSrc = ltrim(str_replace(['\\', "\0"], ['/', ''], $src), '/');
if (strpos($cleanSrc, 'uploads/') !== 0) {
    http_response_code(403);
    exit('Forbidden image path.');
}

$uploadsRoot = realpath(__DIR__ . '/../uploads');
$candidate = realpath(__DIR__ . '/../' . $cleanSrc);

if (
    !$uploadsRoot
    || !$candidate
    || !is_file($candidate)
    || strncasecmp($candidate, rtrim($uploadsRoot, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR, strlen(rtrim($uploadsRoot, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR)) !== 0
) {
    http_response_code(404);
    exit('Image not found.');
}

$mime = ImageOptimizer::detectMime($candidate);
if (!in_array($mime, ['image/jpeg', 'image/png', 'image/gif', 'image/webp'], true)) {
    http_response_code(415);
    exit('Unsupported image type.');
}

ImageOptimizer::serveImage($candidate, $width, 'private, max-age=604800');
