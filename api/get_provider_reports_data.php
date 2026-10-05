<?php
/**
 * API: Provider Reports Data
 * Returns analytics data for employer and training_provider roles only.
 * Scoped strictly to the logged-in provider's own postings.
 */
require_once __DIR__ . '/../init.php';
require_once __DIR__ . '/../Classes/Cache.php';

header('Content-Type: application/json');

if (!$user->isLoggedIn()) {
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

$role   = $_SESSION['role'] ?? '';
$userId = (int)($_SESSION['user_id'] ?? 0);

if (!in_array($role, ['employer', 'training_provider'])) {
    echo json_encode(['success' => false, 'message' => 'Access denied']);
    exit;
}

session_write_close();

$cache = new Cache(60);
$isEmployer = ($role === 'employer');

try {
    $cacheKey = "provider_reports_{$userId}_{$role}";

    $data = $cache->remember($cacheKey, function () use ($database, $userId, $isEmployer) {

        // ── 1. Summary stats ──────────────────────────────────────────────────
        $totalRow = $database->fetchOne(
            "SELECT COUNT(*) AS total FROM opportunities WHERE provider_id = ?",
            [$userId], 'i'
        );
        $totalPosted = (int)($totalRow['total'] ?? 0);

        $openRow = $database->fetchOne(
            "SELECT COUNT(*) AS total FROM opportunities WHERE provider_id = ? AND status = 'Open'",
            [$userId], 'i'
        );
        $totalOpen = (int)($openRow['total'] ?? 0);

        $appsRow = $database->fetchOne(
            "SELECT COUNT(*) AS total
             FROM osy_matches m
             JOIN opportunities o ON o.id = m.opportunity_id
             WHERE o.provider_id = ?",
            [$userId], 'i'
        );
        $totalApplications = (int)($appsRow['total'] ?? 0);

        $acceptedRow = $database->fetchOne(
            "SELECT COUNT(*) AS total
             FROM osy_matches m
             JOIN opportunities o ON o.id = m.opportunity_id
             WHERE o.provider_id = ? AND m.status = 'Accepted'",
            [$userId], 'i'
        );
        $totalAccepted = (int)($acceptedRow['total'] ?? 0);

        $pendingRow = $database->fetchOne(
            "SELECT COUNT(*) AS total
             FROM osy_matches m
             JOIN opportunities o ON o.id = m.opportunity_id
             WHERE o.provider_id = ? AND m.status = 'Pending'",
            [$userId], 'i'
        );
        $totalPending = (int)($pendingRow['total'] ?? 0);

        $acceptanceRate = $totalApplications > 0
            ? round(($totalAccepted / $totalApplications) * 100, 1)
            : 0;

        // ── 2. Applications per posting ───────────────────────────────────────
        $perPosting = $database->fetchAll(
            "SELECT o.id, o.title, o.type, o.status, o.deadline, o.total_slots,
                    COUNT(m.id)                                              AS total_apps,
                    SUM(CASE WHEN m.status = 'Accepted'  THEN 1 ELSE 0 END) AS accepted,
                    SUM(CASE WHEN m.status = 'Rejected'  THEN 1 ELSE 0 END) AS rejected,
                    SUM(CASE WHEN m.status = 'Pending'   THEN 1 ELSE 0 END) AS pending
             FROM opportunities o
             LEFT JOIN osy_matches m ON m.opportunity_id = o.id
             WHERE o.provider_id = ?
             GROUP BY o.id
             ORDER BY total_apps DESC, o.created_at DESC
             LIMIT 20",
            [$userId], 'i'
        );

        // ── 3. Application status distribution ───────────────────────────────
        $statusDist = $database->fetchAll(
            "SELECT m.status, COUNT(*) AS count
             FROM osy_matches m
             JOIN opportunities o ON o.id = m.opportunity_id
             WHERE o.provider_id = ?
             GROUP BY m.status",
            [$userId], 'i'
        );

        // ── 4. Monthly applications (last 6 months) ───────────────────────────
        $monthly = $database->fetchAll(
            "SELECT DATE_FORMAT(m.created_at, '%Y-%m') AS month,
                    COUNT(*) AS count
             FROM osy_matches m
             JOIN opportunities o ON o.id = m.opportunity_id
             WHERE o.provider_id = ?
               AND m.created_at >= DATE_SUB(NOW(), INTERVAL 6 MONTH)
             GROUP BY DATE_FORMAT(m.created_at, '%Y-%m')
             ORDER BY month ASC",
            [$userId], 'i'
        );

        // ── 5. Top applicant skills ───────────────────────────────────────────
        $topSkills = $database->fetchAll(
            "SELECT p.primary_skill AS skill, COUNT(*) AS count
             FROM osy_matches m
             JOIN opportunities o ON o.id = m.opportunity_id
             JOIN osy_profiles  p ON p.id = m.osy_id
             WHERE o.provider_id = ?
               AND p.primary_skill IS NOT NULL
               AND p.primary_skill != ''
             GROUP BY p.primary_skill
             ORDER BY count DESC
             LIMIT 8",
            [$userId], 'i'
        );

        // ── 6. Recent applications (latest 10) ───────────────────────────────
        $recentApps = $database->fetchAll(
            "SELECT m.id, m.status, m.created_at,
                    CONCAT(p.first_name, ' ', p.last_name) AS applicant_name,
                    p.primary_skill,
                    o.title AS posting_title
             FROM osy_matches m
             JOIN opportunities o ON o.id = m.opportunity_id
             JOIN osy_profiles  p ON p.id = m.osy_id
             WHERE o.provider_id = ?
             ORDER BY m.created_at DESC
             LIMIT 10",
            [$userId], 'i'
        );

        return [
            'summary' => [
                'total_posted'       => $totalPosted,
                'total_open'         => $totalOpen,
                'total_closed'       => $totalPosted - $totalOpen,
                'total_applications' => $totalApplications,
                'total_accepted'     => $totalAccepted,
                'total_pending'      => $totalPending,
                'acceptance_rate'    => $acceptanceRate,
            ],
            'per_posting'   => $perPosting,
            'status_dist'   => $statusDist,
            'monthly'       => $monthly,
            'top_skills'    => $topSkills,
            'recent_apps'   => $recentApps,
        ];

    }, 60);

    echo json_encode(['success' => true, 'data' => $data]);

} catch (Exception $e) {
    echo json_encode(['success' => false, 'message' => 'Error fetching report data']);
}
