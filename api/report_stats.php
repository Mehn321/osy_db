<?php
require_once __DIR__ . '/../init.php';

header('Content-Type: application/json');

if (!$user->isLoggedIn() || !in_array($_SESSION['role'] ?? '', ['lydo', 'sk_chairman'], true)) {
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

session_write_close(); // Allow parallel requests

$role = $_SESSION['role'] ?? '';
$filters = [
    'start_date' => $_GET['start_date'] ?? '',
    'end_date' => $_GET['end_date'] ?? '',
    'barangay' => $_GET['barangay'] ?? '',
    'gender' => $_GET['gender'] ?? '',
    'profile_type' => $_GET['profile_type'] ?? '',
    'education' => $_GET['education'] ?? '',
    'status' => $_GET['status'] ?? '',
    'verification_status' => $_GET['verification_status'] ?? '',
];
if (($_GET['date_mode'] ?? '') === 'all_time') {
    $filters['start_date'] = '';
    $filters['end_date'] = '';
}
if ($role === 'sk_chairman') {
    $filters['barangay'] = $_SESSION['barangay'] ?? '';
}
$startDate = $filters['start_date'];
$endDate = $filters['end_date'];

$where = " WHERE 1=1";
$params = [];
$types = "";

if (!empty($startDate)) {
    $where .= " AND created_at >= ?";
    $params[] = $startDate . ' 00:00:00';
    $types .= "s";
}
if (!empty($endDate)) {
    $where .= " AND created_at <= ?";
    $params[] = $endDate . ' 23:59:59';
    $types .= "s";
}

$filterColumns = [
    'barangay' => ['column' => 'barangay', 'ignored' => ['', 'All', 'All Barangays']],
    'gender' => ['column' => 'gender', 'ignored' => ['', 'All', 'All Genders']],
    'profile_type' => ['column' => 'profile_type', 'ignored' => ['', 'All', 'All Types']],
    'education' => ['column' => 'education_level', 'ignored' => ['', 'All', 'Any Level']],
    'status' => ['column' => 'status', 'ignored' => ['', 'All', 'All Status']],
    'verification_status' => ['column' => 'verification_status', 'ignored' => ['', 'All', 'All Verification']],
];
foreach ($filterColumns as $filter => $definition) {
    if (!in_array($filters[$filter], $definition['ignored'], true)) {
        if ($filter === 'status') {
            $normalizedStatus = strtolower(trim((string) $filters[$filter]));
            if ($normalizedStatus === 'pending') {
                $where .= " AND LOWER(TRIM(COALESCE(verification_status, ''))) = 'pending'"
                    . " AND status IN ('Active', 'Employed', 'In Training')";
            } elseif ($normalizedStatus === 'active') {
                $where .= " AND status = 'Active'"
                    . " AND LOWER(TRIM(COALESCE(verification_status, ''))) <> 'pending'";
            } elseif ($normalizedStatus === 'deactivated') {
                $where .= " AND status IN ('Deactivated', 'Inactive')";
            } else {
                $where .= " AND {$definition['column']} = ?";
                $params[] = $filters[$filter];
                $types .= 's';
            }
        } else {
            $where .= " AND {$definition['column']} = ?";
            $params[] = $filters[$filter];
            $types .= 's';
        }
    }
}

try {
    $reportPhase = 'profile_types';
    // 1. Profile Types
    $profileTypeExpression = "COALESCE(NULLIF(TRIM(profile_type), ''), 'Unspecified')";
    $queryTypes = "SELECT type_label AS type, COUNT(*) AS count FROM (SELECT {$profileTypeExpression} AS type_label FROM osy_profiles {$where}) AS profile_type_summary GROUP BY type_label";
    if (!empty($params)) {
        $profileTypes = $database->fetchAll($queryTypes, $params, $types);
    } else {
        $profileTypes = $database->fetchAll($queryTypes);
    }

    $reportPhase = 'employment_status';
    // 2. Engagement / employment status
    $statusExpression = "CASE
        WHEN LOWER(TRIM(COALESCE(engagement_status, ''))) LIKE '%working student%' OR LOWER(TRIM(COALESCE(engagement_status, ''))) LIKE '%working and studying%' THEN 'Working Student'
        WHEN LOWER(TRIM(COALESCE(engagement_status, ''))) IN ('studying', 'student', 'in school') OR LOWER(TRIM(COALESCE(engagement_status, ''))) LIKE '%studying%' THEN 'Student'
        WHEN LOWER(TRIM(COALESCE(engagement_status, ''))) IN ('working', 'employed', 'full-time work', 'part-time work', 'self-employed') THEN 'Employed'
        WHEN LOWER(TRIM(COALESCE(engagement_status, ''))) IN ('unemployed', 'seeking employment', 'currently looking for a job') OR LOWER(TRIM(COALESCE(engagement_status, ''))) LIKE '%looking for a job%' THEN 'Unemployed'
        WHEN LOWER(TRIM(COALESCE(engagement_status, ''))) = 'in training' THEN 'In Training'
        WHEN LOWER(TRIM(COALESCE(engagement_status, ''))) = 'homemaker' THEN 'Homemaker'
        WHEN NULLIF(TRIM(engagement_status), '') IS NOT NULL THEN TRIM(engagement_status)
        WHEN status = 'Employed' THEN 'Employed'
        WHEN status = 'In Training' THEN 'In Training'
        ELSE 'Unspecified'
    END";
    // Group in a derived table so GROUP BY never collides with the osy_profiles.status column under ONLY_FULL_GROUP_BY.
    $queryStatus = "SELECT status_label AS status, COUNT(*) AS count FROM (SELECT {$statusExpression} AS status_label FROM osy_profiles {$where}) AS engagement_summary GROUP BY status_label";
    if (!empty($params)) {
        $employmentStatus = $database->fetchAll($queryStatus, $params, $types);
    } else {
        $employmentStatus = $database->fetchAll($queryStatus);
    }

    $reportPhase = 'monthly_registrations';
    // 3. Monthly registrations (last 12 months, or filtered range)
    $queryMonthly = "SELECT month_label AS month, COUNT(*) AS count FROM (SELECT DATE_FORMAT(created_at, '%Y-%m') AS month_label FROM osy_profiles {$where}) AS monthly_summary GROUP BY month_label ORDER BY month_label ASC";
    if (!empty($params)) {
        $monthlyRegistrations = $database->fetchAll($queryMonthly, $params, $types);
    } else {
        $monthlyRegistrations = $database->fetchAll($queryMonthly);
    }
    
    $report = new Report($database);
    $reportPhase = 'matching_stats';
    $stats = $report->generateMatchingStats($filters);
    $reportPhase = 'profiling_count';
    $profilingCount = count($report->getYouthProfilingProfiles($filters));

    echo json_encode([
        'success' => true,
        'profile_types' => $profileTypes,
        'employment_status' => $employmentStatus,
        'monthly_registrations' => $monthlyRegistrations,
        'stats' => $stats,
        'profilingCount' => $profilingCount
    ]);
} catch (Throwable $e) {
    error_log('Report statistics API error during ' . ($reportPhase ?? 'initialization') . ': ' . $e->getMessage());
    echo json_encode([
        'success' => false,
        'message' => 'Unable to generate report statistics.'
    ]);
}
