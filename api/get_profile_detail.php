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
