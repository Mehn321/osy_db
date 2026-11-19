<?php
/**
 * API: Quick-update a youth profile's status field.
 * Restricted to sk_chairman (own barangay) and lydo.
 *
 * POST body (JSON or form):
 *   profile_id  int     required
 *   status      string  required  — Active or Deactivated (or Activate / Deactivate)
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
$rawInput = file_get_contents('php://input');
$body = json_decode($rawInput, true);
$profileId = intval($body['profile_id'] ?? $_POST['profile_id'] ?? 0);
$newStatus  = trim($body['status']     ?? $_POST['status']     ?? '');

// Normalization
if ($newStatus === 'Deactivate' || $newStatus === 'Inactive') {
    $newStatus = 'Deactivated';
} elseif ($newStatus === 'Activate') {
    $newStatus = 'Active';
}

$allowed = ['Active', 'Deactivated', 'Pending', 'Action Required', 'Verified'];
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
    // Also synchronize linked user account if exists
    if (!empty($profile['created_by'])) {
        $userStatus = ($newStatus === 'Active') ? 'Active' : 'Deactivated';
        try {
            $database->execute("UPDATE users SET status = ? WHERE id = ?", [$userStatus, $profile['created_by']], "si");
        } catch (Exception $e) {
            error_log("Failed to update user account status: " . $e->getMessage());
        }
    }

    (new Cache(60))->forgetPrefix('profiles_');
    (new AuditLog($database))->logAction(
        $_SESSION['user_id'],
        $role,
        "Changed youth profile status to {$newStatus}",
        'OSYProfile',
        $profileId,
        json_encode(['status' => $newStatus])
    );
    echo json_encode([
        'success'    => true,
        'status'     => $newStatus,
        'profile_id' => $profileId
    ]);
} else {
    echo json_encode(['success' => false, 'message' => $result['message'] ?? 'Update failed.']);
}
