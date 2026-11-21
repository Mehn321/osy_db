<?php
/**
 * API: System Data
 * Serves administrative lists for:
 *   - manage-sk-chairmen.php (LYDO)
 *   - verify-youth.php (SK Chairman)
 *   - provider-approvals.php (LYDO — official provider account profiles)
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

        $cacheKey = 'sk_chairmen_list';
        $data = $cache->remember($cacheKey, function () use ($database) {
            return $database->fetchAll(
                "SELECT u.id, u.username, u.fullname, u.email, u.barangay, u.status, u.created_at
                 FROM users u WHERE u.role = 'sk_chairman'
                 ORDER BY u.barangay ASC"
            );
        }, 60);

        echo json_encode(['success' => true, 'sk_chairmen' => $data]);
        exit;
    }

    // ── Provider approvals (LYDO only) ───────────────────────────────────
    if ($view === 'provider_approvals') {
        if ($role !== 'lydo') { echo json_encode(['success' => false, 'message' => 'Unauthorized']); exit; }

        $userModel = new User($database);
        $userModel->ensureAccountProfileSchema();
        $status   = $_GET['status'] ?? 'Pending';
        $data = $database->fetchAll(
            "SELECT u.id, u.username, u.fullname, u.email, u.phone, u.role, u.status,
                    u.barangay, u.created_at, u.updated_at AS account_updated_at,
                    rp.organization_name, rp.industry, rp.organization_address, rp.website,
                    rp.hiring_focus, rp.accreditation, rp.training_specializations,
                    rp.updated_at AS profile_updated_at
             FROM users u
             LEFT JOIN user_role_profiles rp ON rp.user_id = u.id AND rp.role = u.role
             WHERE u.role IN ('employer','training_provider')
               AND u.official_provider_key IN ('peso', 'tesda')
               AND (? = '' OR u.status = ?)
             ORDER BY u.created_at DESC",
            [$status, $status],
            'ss'
        );

        echo json_encode(['success' => true, 'providers' => $data]);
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
