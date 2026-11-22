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
$reason     = trim($body['reason']     ?? $_POST['reason']     ?? '');
$reasonNote = trim($body['reason_note'] ?? $_POST['reason_note'] ?? '');

// Normalization
if ($newStatus === 'Deactivate' || $newStatus === 'Inactive') {
    $newStatus = 'Deactivated';
} elseif ($newStatus === 'Activate') {
    $newStatus = 'Active';
}

$allowed = ['Active', 'Deactivated'];
if (!$profileId || !in_array($newStatus, $allowed, true)) {
    echo json_encode(['success' => false, 'message' => 'Invalid profile_id or status value.']);
    exit;
}
if ($newStatus === 'Deactivated' && !in_array($reason, OSYProfile::DEACTIVATION_REASONS, true)) {
    echo json_encode(['success' => false, 'message' => 'Choose a valid reason for deactivation.']);
    exit;
}
if ($newStatus === 'Deactivated' && $reason === 'Other' && $reasonNote === '') {
    echo json_encode(['success' => false, 'message' => 'Add a short note when selecting Other.']);
    exit;
}
if ($newStatus === 'Deactivated' && strlen($reasonNote) > 500) {
    echo json_encode(['success' => false, 'message' => 'The deactivation note must be 500 characters or fewer.']);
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

try {
    $database->beginTransaction();
    $result = $osyProfile->setStatus(
        $profileId,
        $newStatus,
        $reason,
        $reasonNote
    );
    if (!$result['success']) {
        throw new RuntimeException($result['message'] ?? 'Profile status update failed.');
    }

    if (!empty($profile['linked_user_id'])) {
        $userStatus = $newStatus === 'Active' ? 'Active' : 'Suspended';
        $userIsActive = $newStatus === 'Active' ? 1 : 0;
        $database->execute(
            "UPDATE users SET status = ?, is_active = ? WHERE id = ? AND role = 'youth'",
            [$userStatus, $userIsActive, (int) $profile['linked_user_id']],
            'sii'
        );
    }

    (new AuditLog($database))->logAction(
        (int) $_SESSION['user_id'],
        $role,
        $newStatus === 'Deactivated' ? 'Deactivated youth profile' : 'Reactivated youth profile',
        'OSYProfile',
        $profileId,
        json_encode([
            'status' => $newStatus,
            'reason' => $result['deactivation_reason'],
        ])
    );
    if (!$database->commit()) {
        throw new RuntimeException('Could not commit the profile status update.');
    }

    (new Cache(60))->forgetPrefix('profiles_');
    (new Cache(60))->forgetPrefix('dashboard_');
    echo json_encode([
        'success' => true,
        'status' => $newStatus,
        'deactivation_reason' => $result['deactivation_reason'],
        'profile_id' => $profileId,
    ]);
} catch (Throwable $e) {
    $database->rollback();
    http_response_code(500);
    error_log('Youth profile status update failed: ' . $e->getMessage());
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}
