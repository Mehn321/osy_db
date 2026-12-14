<?php
/**
 * API: System Data
 * Serves administrative lists for:
 *   - manage-sk-chairmen.php (LYDO)
 *   - verify-youth.php (SK Chairman)
 */
require_once __DIR__ . '/../init.php';
require_once __DIR__ . '/../Classes/Cache.php';
require_once __DIR__ . '/../Classes/User.php';

header('Content-Type: application/json');

if (!$user->isLoggedIn()) {
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

$role     = $_SESSION['role'] ?? '';
$userId   = $_SESSION['user_id'] ?? 0;

session_write_close(); // Release session lock for parallel AJAX requests

$barangay = $_SESSION['barangay'] ?? '';
$cache    = new Cache(60);

try {
    $view = $_GET['view'] ?? '';

    // ── SK Chairmen list (LYDO only) ─────────────────────────────────────
    if ($view === 'sk_chairmen') {
        if ($role !== 'lydo') { echo json_encode(['success' => false, 'message' => 'Unauthorized']); exit; }

        $userModel = new User($database);
        $userModel->ensureAccountProfileSchema();

        $cacheKey = 'sk_chairmen_list_v3';
        $data = $cache->remember($cacheKey, function () use ($database) {
            return $database->fetchAll(
                "SELECT u.id, u.username, u.first_name, u.last_name,
                        CASE WHEN NULLIF(TRIM(CONCAT_WS(' ', u.first_name, u.last_name)), '') IS NOT NULL
                             THEN TRIM(CONCAT_WS(' ', u.first_name, u.last_name))
                             ELSE u.fullname END AS fullname,
                        u.email, u.phone, u.barangay, u.created_at,
                        urp.official_position, urp.term_start, urp.term_end, urp.office_contact
                 FROM users u
                 LEFT JOIN user_role_profiles urp ON urp.user_id = u.id AND urp.role = 'sk_chairman'
                 WHERE u.role = 'sk_chairman'
                 ORDER BY u.barangay ASC"
            );
        }, 60);

        echo json_encode(['success' => true, 'sk_chairmen' => $data]);
        exit;
    }

    // ── Verify youth (SK Chairman only) ──────────────────────────────────
    if ($view === 'verify_youth') {
        if ($role !== 'sk_chairman') { echo json_encode(['success' => false, 'message' => 'Unauthorized']); exit; }

        $cacheKey  = 'verify_youth_pending_' . md5($barangay);

        $osyProfile = new OSYProfile($database);
        $data = $cache->remember($cacheKey, function () use ($osyProfile, $barangay) {
            $regularProfiles = $osyProfile->getPendingByBarangay($barangay);

            $transfers = $osyProfile->getPendingTransfersToBarangay($barangay);

            return array_merge($transfers, $regularProfiles);
        }, 30);

        echo json_encode(['success' => true, 'profiles' => $data]);
        exit;
    }

    echo json_encode(['success' => false, 'message' => 'Unknown view']);

} catch (Exception $e) {
    error_log("API get_system_data error: " . $e->getMessage());
    echo json_encode(['success' => false, 'message' => 'Error fetching system data: ' . $e->getMessage()]);
}
