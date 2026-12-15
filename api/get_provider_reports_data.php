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
$validApplicationStatuses = $isEmployer
    ? ['Accepted', 'Rejected', 'Pending', 'Hired', 'Fired']
    : ['Accepted', 'Rejected', 'Pending', 'Cancelled', 'Training Started', 'Training Completed'];
$dateMode = ($_GET['date_mode'] ?? 'all_time') === 'date_range' ? 'date_range' : 'all_time';
$startDate = trim((string) ($_GET['start_date'] ?? ''));
$endDate = trim((string) ($_GET['end_date'] ?? ''));
$postingStatus = (string) ($_GET['posting_status'] ?? 'All Status');
$applicationStatus = (string) ($_GET['application_status'] ?? 'All Applications');
foreach ([$startDate, $endDate] as $dateValue) {
    if ($dateValue === '') {
        continue;
    }
    $date = DateTime::createFromFormat('!Y-m-d', $dateValue);
    if (!$date || $date->format('Y-m-d') !== $dateValue) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Invalid date filter.']);
        exit;
    }
}
if ($dateMode === 'date_range' && $startDate !== '' && $endDate !== '' && $startDate > $endDate) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'The start date cannot be later than the end date.']);
    exit;
}
$filters = compact('dateMode', 'startDate', 'endDate', 'postingStatus', 'applicationStatus');

try {
    $cacheKey = "provider_reports_{$userId}_{$role}_" . md5(serialize($filters));

    $data = $cache->remember($cacheKey, function () use ($database, $userId, $isEmployer, $filters, $validApplicationStatuses) {
        $postingWhere = "o.provider_id = ?";
        $postingParams = [$userId];
        $postingTypes = 'i';
        $applicationJoin = '';
        $applicationWhere = '';
        $applicationParams = [];
        $applicationTypes = '';

        if ($filters['dateMode'] === 'date_range') {
            if ($filters['startDate'] !== '') {
                $postingWhere .= " AND o.created_at >= ?";
                $postingParams[] = $filters['startDate'] . ' 00:00:00';
                $postingTypes .= 's';
                $applicationJoin .= " AND m.created_at >= ?";
                $applicationParams[] = $filters['startDate'] . ' 00:00:00';
                $applicationTypes .= 's';
            }
            if ($filters['endDate'] !== '') {
                $postingWhere .= " AND o.created_at <= ?";
                $postingParams[] = $filters['endDate'] . ' 23:59:59';
                $postingTypes .= 's';
                $applicationJoin .= " AND m.created_at <= ?";
                $applicationParams[] = $filters['endDate'] . ' 23:59:59';
                $applicationTypes .= 's';
            }
        }
        if (in_array($filters['postingStatus'], ['Open', 'Closed', 'Expired', 'Pending', 'Training Started', 'Training Completed'], true)) {
            if ($filters['postingStatus'] === 'Open') {
                $postingWhere .= " AND o.status = 'Open'
                    AND (o.deadline IS NULL OR o.deadline >= CURDATE())
                    AND EXISTS (
                        SELECT 1 FROM users active_provider
                        WHERE active_provider.id = o.provider_id
                            AND active_provider.status = 'Active'
                            AND active_provider.is_active = 1
                    )";
            } elseif ($filters['postingStatus'] === 'Expired') {
                $postingWhere .= " AND o.status = 'Open' AND o.deadline < CURDATE()";
            } else {
                $postingWhere .= " AND o.status = ?";
                $postingParams[] = $filters['postingStatus'];
                $postingTypes .= 's';
            }
        }
        if (in_array($filters['applicationStatus'], $validApplicationStatuses, true)) {
            $applicationWhere = " AND m.status = ?";
            $applicationParams[] = $filters['applicationStatus'];
            $applicationTypes .= 's';
        }
        $allApplicationParams = array_merge($postingParams, $applicationParams);
        $allApplicationTypes = $postingTypes . $applicationTypes;
        $applicationScope = $postingWhere . " AND m.is_application = 1" . $applicationJoin . $applicationWhere;

        // ── 1. Summary stats ──────────────────────────────────────────────────
        $totalRow = $database->fetchOne(
            "SELECT COUNT(*) AS total FROM opportunities o WHERE {$postingWhere}",
            $postingParams,
            $postingTypes
        );
        $totalPosted = (int)($totalRow['total'] ?? 0);

        $availableRow = $database->fetchOne(
            "SELECT COUNT(*) AS total
             FROM opportunities o
             WHERE {$postingWhere}
                AND o.status = 'Open'
                AND (o.deadline IS NULL OR o.deadline >= CURDATE())
                AND EXISTS (
                    SELECT 1 FROM users active_provider
                    WHERE active_provider.id = o.provider_id
                        AND active_provider.status = 'Active'
                        AND active_provider.is_active = 1
                )",
            $postingParams,
            $postingTypes
        );
        $totalAvailable = (int)($availableRow['total'] ?? 0);
        $totalNotAvailable = max(0, $totalPosted - $totalAvailable);

        $appsRow = $database->fetchOne(
            "SELECT COUNT(*) AS total
             FROM osy_matches m
             JOIN opportunities o ON o.id = m.opportunity_id
             WHERE {$applicationScope}",
            $allApplicationParams,
            $allApplicationTypes
        );
        $totalApplications = (int)($appsRow['total'] ?? 0);

        $acceptedRow = $database->fetchOne(
            "SELECT COUNT(*) AS total
             FROM osy_matches m
             JOIN opportunities o ON o.id = m.opportunity_id
             WHERE {$applicationScope} AND m.status = 'Accepted'",
            $allApplicationParams,
            $allApplicationTypes
        );
        $totalAccepted = (int)($acceptedRow['total'] ?? 0);

        $hiredRow = $database->fetchOne(
            "SELECT COUNT(*) AS total
             FROM osy_matches m
             JOIN opportunities o ON o.id = m.opportunity_id
             WHERE {$applicationScope} AND m.status = 'Hired'",
            $allApplicationParams,
            $allApplicationTypes
        );
        $totalHired = (int)($hiredRow['total'] ?? 0);

        $firedRow = $database->fetchOne(
            "SELECT COUNT(*) AS total
             FROM osy_matches m
             JOIN opportunities o ON o.id = m.opportunity_id
             WHERE {$applicationScope} AND m.status = 'Fired'",
            $allApplicationParams,
            $allApplicationTypes
        );
        $totalFired = (int)($firedRow['total'] ?? 0);

        $totalTrainingStarted = 0;
        $totalTrainingCompleted = 0;
        if (!$isEmployer) {
            $trainingStartedRow = $database->fetchOne(
                "SELECT COUNT(*) AS total
                 FROM osy_matches m
                 JOIN opportunities o ON o.id = m.opportunity_id
                 WHERE {$applicationScope} AND m.status = 'Training Started'",
                $allApplicationParams,
                $allApplicationTypes
            );
            $totalTrainingStarted = (int)($trainingStartedRow['total'] ?? 0);

            $trainingCompletedRow = $database->fetchOne(
                "SELECT COUNT(*) AS total
                 FROM osy_matches m
                 JOIN opportunities o ON o.id = m.opportunity_id
                 WHERE {$applicationScope} AND m.status = 'Training Completed'",
                $allApplicationParams,
                $allApplicationTypes
            );
            $totalTrainingCompleted = (int)($trainingCompletedRow['total'] ?? 0);
        }

        $pendingRow = $database->fetchOne(
            "SELECT COUNT(*) AS total
             FROM osy_matches m
             JOIN opportunities o ON o.id = m.opportunity_id
             WHERE {$applicationScope} AND m.status = 'Pending'",
            $allApplicationParams,
            $allApplicationTypes
        );
        $totalPending = (int)($pendingRow['total'] ?? 0);

        $acceptanceRate = $totalApplications > 0
            ? round(($totalAccepted / $totalApplications) * 100, 1)
            : 0;

        // ── 2. Applications per posting ───────────────────────────────────────
        $perPosting = $database->fetchAll(
            "SELECT o.id, o.title, o.type,
                    CASE WHEN o.status = 'Open' AND o.deadline < CURDATE()
                         THEN 'Expired' ELSE o.status END AS display_status,
                    o.deadline, o.total_slots,
                    COUNT(CASE WHEN m.is_application = 1 THEN m.id END) AS total_apps,
                    SUM(CASE WHEN m.is_application = 1 AND m.status = 'Accepted'  THEN 1 ELSE 0 END) AS accepted,
                    SUM(CASE WHEN m.is_application = 1 AND m.status = 'Rejected'  THEN 1 ELSE 0 END) AS rejected,
                    SUM(CASE WHEN m.is_application = 1 AND m.status = 'Pending'   THEN 1 ELSE 0 END) AS pending,
                    SUM(CASE WHEN m.is_application = 1 AND m.status = 'Hired'     THEN 1 ELSE 0 END) AS hired,
                    SUM(CASE WHEN m.is_application = 1 AND m.status = 'Fired'     THEN 1 ELSE 0 END) AS fired,
                    SUM(CASE WHEN m.is_application = 1 AND m.status = 'Training Started'   THEN 1 ELSE 0 END) AS training_started,
                    SUM(CASE WHEN m.is_application = 1 AND m.status = 'Training Completed' THEN 1 ELSE 0 END) AS training_completed
             FROM opportunities o
             LEFT JOIN osy_matches m ON m.opportunity_id = o.id
             WHERE {$applicationScope}
             GROUP BY o.id
             ORDER BY total_apps DESC, o.created_at DESC
             LIMIT 20",
            $allApplicationParams,
            $allApplicationTypes
        );

        // ── 3. Application status distribution ───────────────────────────────
        $statusDist = $database->fetchAll(
            "SELECT m.status, COUNT(*) AS count
             FROM osy_matches m
             JOIN opportunities o ON o.id = m.opportunity_id
             WHERE {$applicationScope}
             GROUP BY m.status",
            $allApplicationParams,
            $allApplicationTypes
        );

        // ── 4. Monthly applications (last 6 months) ───────────────────────────
        $monthly = $database->fetchAll(
            "SELECT DATE_FORMAT(m.created_at, '%Y-%m') AS month,
                    COUNT(*) AS count
             FROM osy_matches m
             JOIN opportunities o ON o.id = m.opportunity_id
             WHERE {$applicationScope}
               AND m.created_at >= DATE_SUB(NOW(), INTERVAL 6 MONTH)
             GROUP BY DATE_FORMAT(m.created_at, '%Y-%m')
             ORDER BY month ASC",
            $allApplicationParams,
            $allApplicationTypes
        );

        // ── 5. Top applicant skills ───────────────────────────────────────────
        $topSkills = $database->fetchAll(
            "SELECT p.primary_skill AS skill, COUNT(*) AS count
             FROM osy_matches m
             JOIN opportunities o ON o.id = m.opportunity_id
             JOIN osy_profiles  p ON p.id = m.osy_id
             WHERE {$applicationScope}
               AND p.primary_skill IS NOT NULL
               AND p.primary_skill != ''
             GROUP BY p.primary_skill
             ORDER BY count DESC
             LIMIT 8",
            $allApplicationParams,
            $allApplicationTypes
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
             WHERE {$applicationScope}
             ORDER BY m.created_at DESC
             LIMIT 10",
            $allApplicationParams,
            $allApplicationTypes
        );

        return [
            'summary' => [
                'total_posted'       => $totalPosted,
                'total_available'    => $totalAvailable,
                'total_not_available' => $totalNotAvailable,
                'total_applications' => $totalApplications,
                'total_accepted'     => $totalAccepted,
                'total_hired'        => $totalHired,
                'total_fired'        => $totalFired,
                'total_training_started' => $totalTrainingStarted,
                'total_training_completed' => $totalTrainingCompleted,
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
    error_log('Provider reports data request failed: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Error fetching report data']);
}
