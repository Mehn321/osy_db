<?php
require_once __DIR__ . '/../init.php';
// Read-only endpoint: release session lock so concurrent requests don't block.
session_write_close();

header('Content-Type: application/json');

if (!$user->isLoggedIn()) {
    echo json_encode(['error' => 'Not authenticated']);
    exit;
}
requireRole(['lydo', 'sk_chairman']);

$profile_id = isset($_GET['id']) ? intval($_GET['id']) : 0;
$osyProfile = new OSYProfile($database);

$profile = $osyProfile->getById($profile_id);

if (!$profile) {
    echo json_encode(['error' => 'Profile not found']);
    exit;
}

if ($_SESSION['role'] === 'sk_chairman') {
    if ($profile['barangay'] !== $_SESSION['barangay']) {
        echo json_encode(['error' => 'unauthorized_barangay']);
        exit;
    }
}

$storedSupportingDocs = trim((string) ($profile['identity_document_path'] ?? ''));
$decodedSupportingDocs = $storedSupportingDocs !== '' ? json_decode($storedSupportingDocs, true) : [];
$supportingDocPaths = is_array($decodedSupportingDocs)
    ? array_values(array_filter($decodedSupportingDocs, static fn($path): bool => is_string($path) && trim($path) !== ''))
    : ($storedSupportingDocs !== '' ? [$storedSupportingDocs] : []);

$profile['has_govt_id_document'] = trim((string) ($profile['govt_id_image'] ?? '')) !== '';
$profile['has_certificate_document'] = trim((string) ($profile['certificate_document_path'] ?? '')) !== '';
$profile['supporting_document_count'] = count($supportingDocPaths);

// Staff-facing detail views must not expose internal IDs or highly sensitive
// identity/document fields. ID type and regular profile information remain visible.
unset(
    $profile['created_by'],
    $profile['linked_user_id'],
    $profile['active_linked_user_id'],
    $profile['govt_id_number'],
    $profile['govt_id_image'],
    $profile['identity_document_path'],
    $profile['certificate_document_path']
);

$matching = new Matching($database);
$matches = $matching->getMatchesForOSY($profile_id);

echo json_encode([
    'success' => true,
    'profile' => $profile,
    'matches' => $matches
]);
