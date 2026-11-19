<?php
/**
 * API: Quick-update a youth profile's status field.
 * Restricted to sk_chairman (own barangay) and lydo.
 *
 * POST body (JSON or form):
 *   profile_id  int     required
 *   status      string  required  — one of the allowed status values
 */
require_once __DIR__ . '/../init.php';
require_once __DIR__ . '/../Classes/AuditLog.php';

header('Content-Type: application/json');

if (!$user->isLoggedIn()) {
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

$role = $_SESSION['role'] ?? '';
if (!in_array($role, ['sk_chairman', 'lydo'], true)) {
    echo json_encode(['success' => false, 'message' => 'Forbidden']);
    exit;
}

// Accept JSON or form-encoded body
$body = json_decode(file_get_contents('php://input'), true);
$profileId = intval($body['profile_id'] ?? $_POST['profile_id'] ?? 0);
$newStatus  = trim($body['status']     ?? $_POST['status']     ?? '');

$allowed = ['Active', 'Inactive', 'Pending', 'Action Required', 'Verified'];
if (!$profileId || !in_array($newStatus, $allowed, true)) {
    echo json_encode(['success' => false, 'message' => 'Invalid profile_id or status value.']);
    exit;
}

$osyProfile = new OSYProfile($database);
$profile    = $osyProfile->getById($profileId);

if (!$profile) {
    echo json_encode(['success' => false, 'message' => 'Profile not found.']);
    exit;
}

// SK chairmen may only update profiles in their own barangay
if ($role === 'sk_chairman' && $profile['barangay'] !== ($_SESSION['barangay'] ?? '')) {
    echo json_encode(['success' => false, 'message' => 'Access denied: not your barangay.']);
    exit;
}

$result = $osyProfile->update($profileId, ['status' => $newStatus]);

if ($result['success']) {
    (new Cache(60))->forgetPrefix('profiles_');
    (new AuditLog($database))->logAction(
        $_SESSION['user_id'],
        $role,
        'Quick-updated youth profile status',
        'OSYProfile',
        $profileId,
        json_encode(['status' => $newStatus])
    );
    echo json_encode(['success' => true, 'status' => $newStatus]);
} else {
    echo json_encode(['success' => false, 'message' => $result['message'] ?? 'Update failed.']);
}
