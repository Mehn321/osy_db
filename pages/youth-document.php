<?php
require_once __DIR__ . '/../init.php';
require_once __DIR__ . '/../Classes/OSYProfile.php';
require_once __DIR__ . '/../Classes/ImageOptimizer.php';

requireLogin();
session_write_close();

$allowedTypes = [
    'govt_id'       => 'govt_id_image',
    'certification' => 'identity_document_path',
    'certificate'   => 'certificate_document_path',
    'profile'       => 'image_path'
];

$type = $_GET['type'] ?? '';
$profileId = isset($_GET['profile_id']) && is_numeric($_GET['profile_id']) ? (int) $_GET['profile_id'] : 0;

if (!isset($allowedTypes[$type]) || $profileId <= 0) {
    http_response_code(400);
    exit('Invalid document request.');
}

$osyProfile = new OSYProfile($database);
$profile = $osyProfile->getById($profileId);

if (!$profile) {
    http_response_code(404);
    exit('Document not found.');
}

// Authorization: LYDO can view any profile's documents. SK Chairman only for their own
// barangay. A youth can only view their own documents. Everyone else is denied.
$role = $_SESSION['role'] ?? '';
$authorized = false;

if ($role === 'lydo') {
    $authorized = true;
} elseif ($role === 'sk_chairman' && (strcasecmp(trim((string)($profile['barangay'] ?? '')), trim((string)($_SESSION['barangay'] ?? ''))) === 0 || (bool) $database->fetchOne("SELECT id FROM youth_barangay_transfers WHERE profile_id = ? AND LOWER(TRIM(to_barangay)) = LOWER(TRIM(?)) AND status = 'Pending' LIMIT 1", [$profileId, $_SESSION['barangay'] ?? ''], 'is'))) {
    $authorized = true;
} elseif ($role === 'youth' && (int) ($profile['linked_user_id'] ?? 0) === (int) ($_SESSION['user_id'] ?? 0)) {
    $authorized = true;
} elseif ($role === 'employer' && in_array($type, ['certification', 'certificate'], true)) {
    $opportunityId = isset($_GET['opportunity_id']) && ctype_digit((string) $_GET['opportunity_id'])
        ? (int) $_GET['opportunity_id']
        : 0;
    if ($opportunityId > 0) {
        $authorized = (bool) $database->fetchOne(
            "SELECT m.id
             FROM osy_matches m
             JOIN opportunities o ON o.id = m.opportunity_id
             JOIN users provider ON provider.id = o.provider_id
             WHERE m.opportunity_id = ?
               AND m.osy_id = ?
               AND m.is_application = 1
               AND o.type = 'Job Opening'
               AND provider.id = ?
               AND provider.role = 'employer'
               AND LOWER(TRIM(provider.official_provider_key)) = 'peso'
               AND provider.status = 'Active'
               AND provider.is_active = 1
             LIMIT 1",
            [$opportunityId, $profileId, (int) ($_SESSION['user_id'] ?? 0)],
            'iii'
        );
    }
}

if (!$authorized) {
    http_response_code(403);
    exit('Access denied.');
}

$column = $allowedTypes[$type];
$storedValue = $profile[$column] ?? '';
$storedPaths = [];
if ($storedValue !== '') {
    $decodedPaths = json_decode((string) $storedValue, true);
    $storedPaths = is_array($decodedPaths) ? array_values(array_filter($decodedPaths, 'is_string')) : [(string) $storedValue];
}
$documentIndex = isset($_GET['index']) && ctype_digit((string) $_GET['index']) ? (int) $_GET['index'] : 0;
$storedPath = $storedPaths[$documentIndex] ?? '';
if (empty($storedPath)) {
    http_response_code(404);
    exit('Document not found.');
}

$subDir = in_array($type, ['certification', 'certificate'], true)
    ? 'certifications'
    : ($type === 'govt_id' ? 'govt_ids' : 'profiles');
$documentPath = null;
try {
    $documentPath = UploadStorage::getLocalPath($storedPath);
} catch (InvalidArgumentException $exception) {
    $documentPath = null;
}

$uploadsBase = realpath(__DIR__ . '/../uploads');
$decodedStoredPath = urldecode($storedPath);
$documentName = basename($decodedStoredPath);

$candidatePaths = [];
if ($uploadsBase) {
    $uploadsBaseWithSeparator = rtrim($uploadsBase, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
    $candidatePaths[] = $uploadsBase . DIRECTORY_SEPARATOR . $subDir . DIRECTORY_SEPARATOR . $documentName;
    $candidatePaths[] = $uploadsBase . DIRECTORY_SEPARATOR . $documentName;
    $normalizedStoredPath = preg_replace('#^[/\\\\]*uploads[/\\\\]+#i', '', $decodedStoredPath);
    if (is_string($normalizedStoredPath) && $normalizedStoredPath !== '') {
        $candidatePaths[] = $uploadsBase . DIRECTORY_SEPARATOR . ltrim($normalizedStoredPath, '/\\');
    }
    $candidatePaths[] = $uploadsBase . DIRECTORY_SEPARATOR . 'govt_ids' . DIRECTORY_SEPARATOR . $documentName;
    $candidatePaths[] = $uploadsBase . DIRECTORY_SEPARATOR . 'certifications' . DIRECTORY_SEPARATOR . $documentName;
    $candidatePaths[] = $uploadsBase . DIRECTORY_SEPARATOR . 'profiles' . DIRECTORY_SEPARATOR . $documentName;
}
$candidatePaths[] = __DIR__ . '/../uploads/' . $subDir . '/' . $documentName;
$candidatePaths[] = __DIR__ . '/../uploads/' . $documentName;
$candidatePaths[] = __DIR__ . '/../' . ltrim($decodedStoredPath, '/\\');
$candidatePaths[] = __DIR__ . '/../uploads/' . ltrim($decodedStoredPath, '/\\');

if ($documentPath === null) {
    foreach ($candidatePaths as $candidate) {
        if (is_file($candidate)) {
            $real = realpath($candidate);
            $isWithinUploads = $real && $uploadsBase
                && (strcasecmp($real, rtrim($uploadsBase, DIRECTORY_SEPARATOR)) === 0
                    || strncasecmp($real, $uploadsBaseWithSeparator, strlen($uploadsBaseWithSeparator)) === 0);
            if ($isWithinUploads) {
                $documentPath = $real;
                break;
            } elseif (!$uploadsBase && is_file($candidate)) {
                $documentPath = $candidate;
                break;
            }
        }
    }
}

if ($documentPath === null || !is_file($documentPath)) {
    http_response_code(404);
    exit('Document not found.');
}

$allowedMimes = ['image/jpeg', 'image/png', 'image/gif', 'image/webp', 'application/pdf'];
$mime = false;
if (class_exists('finfo')) {
    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($documentPath);
}
if (!$mime) {
    $ext = strtolower(pathinfo($documentName, PATHINFO_EXTENSION));
    $mimeMap = [
        'jpg' => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'png' => 'image/png',
        'gif' => 'image/gif',
        'webp' => 'image/webp',
        'pdf' => 'application/pdf',
    ];
    $mime = $mimeMap[$ext] ?? 'application/octet-stream';
}
if (!in_array($mime, $allowedMimes, true)) {
    http_response_code(415);
    exit('Unsupported document type.');
}

$requestedWidth = isset($_GET['w']) && is_numeric($_GET['w']) ? (int) $_GET['w'] : 0;
$downloadName = $type . '-' . $profileId . '.' . pathinfo($documentName, PATHINFO_EXTENSION);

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

