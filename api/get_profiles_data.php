<?php
/**
 * API: Profiles Data
 * Serves paginated/filtered profile lists for:
 *   - profiles.php (LYDO — all profiles)
 *   - sk-barangay-youth.php (SK Chairman — barangay-scoped)
 *   - profile-detail.php (single profile by ID)
 */
require_once __DIR__ . '/../init.php';
// Read-only endpoint: release session lock so concurrent requests don't block.
session_write_close();
require_once __DIR__ . '/../Classes/Cache.php';

header('Content-Type: application/json');

if (!$user->isLoggedIn()) {
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

$role     = $_SESSION['role'] ?? '';
$barangay = $_SESSION['barangay'] ?? '';
$cache    = new Cache(60);

if (!in_array($role, ['lydo', 'sk_chairman'], true)) {
    echo json_encode(['success' => false, 'message' => 'Forbidden']);
    exit;
}

try {
    // ── Single profile detail ──────────────────────────────────────────────
    if (isset($_GET['profile_id'])) {
        $osyProfile = new OSYProfile($database);
        $id = (int)$_GET['profile_id'];
        $profile = $osyProfile->getById($id);
        if (!$profile) {
            echo json_encode(['success' => false, 'message' => 'Profile not found']);
            exit;
        }
        if ($role === 'sk_chairman' && $profile['barangay'] !== $barangay) {
            echo json_encode(['success' => false, 'message' => 'Unauthorized barangay']);
            exit;
        }
        unset(
            $profile['created_by'],
            $profile['linked_user_id'],
            $profile['active_linked_user_id'],
            $profile['govt_id_number'],
            $profile['govt_id_image'],
            $profile['identity_document_path'],
            $profile['certificate_document_path']
        );
        echo json_encode(['success' => true, 'profile' => $profile]);
        exit;
    }

        $filters = [
            'profile_type' => $_GET['profile_type'] ?? 'All Types',
            'barangay'     => $_GET['barangay']      ?? 'All Barangays',
            'gender'       => $_GET['gender']        ?? 'All Genders',
            'education'    => $_GET['education']     ?? 'Any Level',
            'status'       => $_GET['status']        ?? 'All Status',
            'profile_visibility' => $_GET['profile_visibility'] ?? 'active',
            'search'       => $_GET['search']        ?? '',
            'verification_status' => $_GET['verification_status'] ?? '',
            'youth_classification' => $_GET['youth_classification'] ?? 'All Classifications',
            'work_status'          => $_GET['work_status'] ?? 'All Work Status',
            'youth_age_group'      => $_GET['youth_age_group'] ?? 'All Age Groups',
        ];

    // SK chairman is always scoped to their barangay
    if ($role === 'sk_chairman') {
        $filters['barangay'] = $barangay;
    } else {
        $_SESSION['lydo_profiles_filters'] = array_intersect_key($filters, [
            'profile_type' => true,
            'barangay' => true,
            'gender' => true,
            'education' => true,
            'status' => true,
            'profile_visibility' => true,
            'youth_classification' => true,
            'work_status' => true,
            'youth_age_group' => true,
            'search' => true,
        ]);
    }

    $page   = max(1, (int)($_GET['page'] ?? 1));
    $limit  = min(100, max(10, (int)($_GET['limit'] ?? 50)));
    $offset = ($page - 1) * $limit;

    // Build a deterministic cache key from filters + pagination
    $cacheKey = 'profiles_' . md5($role . $barangay . serialize($filters) . $page . $limit);

    $result = $cache->remember($cacheKey, function () use ($database, $filters, $limit, $offset, $role) {
        $osyProfile = new OSYProfile($database);
        $total    = $osyProfile->getFilteredCount($filters);
        $profiles = $osyProfile->getAll($filters, $limit, $offset);
        if ($role === 'sk_chairman') {
            foreach ($profiles as &$profile) {
                unset(
                    $profile['created_by'],
                    $profile['linked_user_id'],
                    $profile['active_linked_user_id'],
                    $profile['govt_id_number'],
                    $profile['govt_id_image'],
                    $profile['identity_document_path'],
                    $profile['certificate_document_path']
                );
            }
            unset($profile);
        }
        return ['total' => $total, 'profiles' => $profiles];
    }, 60);

    echo json_encode([
        'success'    => true,
        'page'       => $page,
        'limit'      => $limit,
        'total'      => $result['total'],
        'totalPages' => (int)ceil($result['total'] / $limit),
        'profiles'   => $result['profiles'],
    ]);

} catch (Exception $e) {
    echo json_encode(['success' => false, 'message' => 'Error fetching profiles']);
}
