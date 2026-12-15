<?php

/**
 * Export: Provider Report Download
 * Generates a CSV spreadsheet for employer or training_provider.
 * Always scoped to the logged-in provider's own data.
 *
 * GET params:
 *   type = 'summary'    — Postings summary (one row per posting)
 *   type = 'applicants' — Full applicant list across all postings
 */
require_once __DIR__ . '/../init.php';

if (!$user->isLoggedIn()) {
    header('Location: ../pages/login.php');
    exit;
}

requireRole(['employer', 'training_provider', 'lydo', 'admin']);

$userRole      = $_SESSION['role'];
$isLydoOrAdmin = in_array($userRole, ['lydo', 'admin'], true);
$isTrainingProvider = $userRole === 'training_provider';

if ($isLydoOrAdmin && isset($_GET['provider_id']) && ctype_digit((string)$_GET['provider_id'])) {
    $targetProviderId = (int)$_GET['provider_id'];
    $providerUser = $database->fetchOne(
        "SELECT u.id, COALESCE(NULLIF(urp.organization_name, ''), u.fullname) AS organization_name,
                u.role, u.provider_type
         FROM users u
         LEFT JOIN user_role_profiles urp ON urp.user_id = u.id
         WHERE u.id = ?",
        [$targetProviderId],
        'i'
    );
    if ($providerUser) {
        $userId      = (int)$providerUser['id'];
        $isEmployer  = ($providerUser['provider_type'] === 'employer' || $providerUser['role'] === 'employer');
        $isTrainingProvider = !$isEmployer;
        $providerName = $providerUser['organization_name'] ?? 'Provider';
        $roleLabel   = $isEmployer ? 'Employer' : 'Training Provider';
        $whereClause = "WHERE o.provider_id = ?";
        $params      = [$userId];
        $types       = "i";
    } else {
        $userId      = (int)$_SESSION['user_id'];
        $isEmployer  = false;
        $providerName = 'All Providers';
        $roleLabel   = 'Provider';
        $whereClause = "WHERE 1=1";
        $params      = [];
        $types       = "";
    }
} elseif ($isLydoOrAdmin) {
    $userId      = (int)$_SESSION['user_id'];
    $isEmployer  = false;
    $providerName = 'All Providers';
    $roleLabel   = 'Provider';
    $whereClause = "WHERE 1=1";
    $params      = [];
    $types       = "";
} else {
    $userId      = (int) $_SESSION['user_id'];
    $isEmployer  = ($userRole === 'employer');
    $providerAccount = $database->fetchOne(
        "SELECT COALESCE(NULLIF(urp.organization_name, ''), u.fullname) AS organization_name
         FROM users u
         LEFT JOIN user_role_profiles urp ON urp.user_id = u.id
         WHERE u.id = ?",
        [(int) $_SESSION['user_id']],
        'i'
    );
    $providerName = $providerAccount['organization_name'] ?? 'Provider';
    $roleLabel   = $isEmployer ? 'Employer' : 'Training Provider';
    $whereClause = "WHERE o.provider_id = ?";
    $params      = [$userId];
    $types       = "i";
}

$type = $_GET['type'] ?? 'summary';  // 'summary' | 'applicants'
$dateMode = ($_GET['date_mode'] ?? 'all_time') === 'date_range' ? 'date_range' : 'all_time';
$startDate = trim((string) ($_GET['start_date'] ?? ''));
$endDate = trim((string) ($_GET['end_date'] ?? ''));
$postingStatus = (string) ($_GET['posting_status'] ?? 'All Status');
$applicationStatus = (string) ($_GET['application_status'] ?? 'All Applications');
if (!in_array($type, ['summary', 'applicants'], true)) {
    http_response_code(400);
    exit('Invalid export type.');
}
foreach ([$startDate, $endDate] as $dateValue) {
    if ($dateValue === '') {
        continue;
    }
    $date = DateTime::createFromFormat('!Y-m-d', $dateValue);
    if (!$date || $date->format('Y-m-d') !== $dateValue) {
        http_response_code(400);
        exit('Invalid date filter.');
    }
}
if ($dateMode === 'date_range' && $startDate !== '' && $endDate !== '' && $startDate > $endDate) {
    http_response_code(400);
    exit('The start date cannot be later than the end date.');
}
$matchJoin = '';
$matchWhere = '';
if ($dateMode === 'date_range') {
    if ($startDate !== '') {
        $whereClause .= " AND o.created_at >= '" . $database->escape($startDate) . " 00:00:00'";
    }
    if ($endDate !== '') {
        $whereClause .= " AND o.created_at <= '" . $database->escape($endDate) . " 23:59:59'";
    }
    if ($startDate !== '') {
        $matchJoin .= " AND m.created_at >= '" . $database->escape($startDate) . " 00:00:00'";
    }
    if ($endDate !== '') {
        $matchJoin .= " AND m.created_at <= '" . $database->escape($endDate) . " 23:59:59'";
    }
}
if (in_array($postingStatus, ['Open', 'Closed', 'Expired', 'Pending', 'Training Started', 'Training Completed'], true)) {
    if ($postingStatus === 'Open') {
        $whereClause .= " AND o.status = 'Open'
            AND (o.deadline IS NULL OR o.deadline >= CURDATE())
            AND EXISTS (
                SELECT 1 FROM users active_provider
                WHERE active_provider.id = o.provider_id
                    AND active_provider.status = 'Active'
                    AND active_provider.is_active = 1
            )";
    } elseif ($postingStatus === 'Expired') {
        $whereClause .= " AND o.status = 'Open' AND o.deadline < CURDATE()";
    } else {
        $whereClause .= " AND o.status = '" . $database->escape($postingStatus) . "'";
    }
}
$validApplicationStatuses = $isTrainingProvider
    ? ['Accepted', 'Rejected', 'Pending', 'Cancelled', 'Training Started', 'Training Completed']
    : ['Accepted', 'Rejected', 'Pending', 'Hired', 'Fired'];
if (in_array($applicationStatus, $validApplicationStatuses, true)) {
    $matchWhere = " AND m.status = '" . $database->escape($applicationStatus) . "'";
}

// Clear any output buffers before streaming
while (ob_get_level() > 0) ob_end_clean();

$dateGenerated = date('F j, Y g:i A');
$dateStamp     = date('Ymd_His');

// ── Helper ────────────────────────────────────────────────────────────────────
function safe(mixed $val): string
{
    return $val !== null ? (string)$val : '';
}

// ─────────────────────────────────────────────────────────────────────────────
//  SUMMARY REPORT  (one row per posting)
// ─────────────────────────────────────────────────────────────────────────────
if ($type === 'summary') {
    $rows = $database->fetchAll(
        "SELECT o.id, o.title, o.type,
                CASE WHEN o.status = 'Open' AND o.deadline < CURDATE()
                     THEN 'Expired' ELSE o.status END AS status,
                o.location,
                o.total_slots, o.deadline, o.created_at,
                COUNT(m.id)                                              AS total_applications,
                SUM(CASE WHEN m.status = 'Accepted'  THEN 1 ELSE 0 END) AS accepted,
                SUM(CASE WHEN m.status = 'Rejected'  THEN 1 ELSE 0 END) AS rejected,
                SUM(CASE WHEN m.status = 'Pending'   THEN 1 ELSE 0 END) AS pending,
                SUM(CASE WHEN m.status = 'Hired'     THEN 1 ELSE 0 END) AS hired,
                SUM(CASE WHEN m.status = 'Fired'     THEN 1 ELSE 0 END) AS fired,
                SUM(CASE WHEN m.status = 'Training Started'   THEN 1 ELSE 0 END) AS training_started,
                SUM(CASE WHEN m.status = 'Training Completed' THEN 1 ELSE 0 END) AS training_completed
         FROM opportunities o
         LEFT JOIN osy_matches m ON m.opportunity_id = o.id {$matchJoin} {$matchWhere}
         {$whereClause}
         GROUP BY o.id
         ORDER BY o.created_at DESC",
        $params,
        $types
    );

    $label    = $isEmployer ? 'Job-Opportunities' : 'Training-Programs';
    $filename = "{$roleLabel}_{$label}_Summary_{$dateStamp}.csv";

    header('Content-Type: text/csv; charset=utf-8');
    header("Content-Disposition: attachment; filename=\"{$filename}\"");
    header('Cache-Control: no-cache, no-store, must-revalidate');
    header('Pragma: no-cache');
    header('Expires: 0');

    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF"); // UTF-8 BOM for Excel

    // ── Cover rows ──────────────────────────────────────────────────────────
    fputcsv($out, [($isEmployer ? 'Job Opportunities' : 'Training Programs') . ' — Summary Report']);
    fputcsv($out, ["Provider: {$providerName}"]);
    fputcsv($out, ["Generated: {$dateGenerated}"]);
    fputcsv($out, []);  // blank row

    // ── Column headers ──────────────────────────────────────────────────────
    fputcsv($out, [
        '#',
        $isEmployer ? 'Job Title' : 'Program Name',
        'Type',
        'Status',
        'Location',
        'Total Slots',
        'Deadline',
        'Date Posted',
        'Total Applications',
        'Accepted',
        'Rejected',
        'Pending',
        $isTrainingProvider ? 'Training Started' : 'Hired',
        $isTrainingProvider ? 'Training Completed' : 'Fired',
        'Acceptance Rate (%)',
    ]);

    // ── Data rows ───────────────────────────────────────────────────────────
    foreach ($rows as $i => $r) {
        $total = max(1, (int)$r['total_applications']);
        $rate  = $r['total_applications'] > 0
            ? round(((int)$r['accepted'] / $total) * 100, 1)
            : 0;

        fputcsv($out, [
            $i + 1,
            safe($r['title']),
            safe($r['type']),
            safe($r['status']),
            safe($r['location']),
            safe($r['total_slots']),
            $r['deadline'] ? date('Y-m-d', strtotime($r['deadline'])) : 'No deadline',
            $r['created_at'] ? date('Y-m-d', strtotime($r['created_at'])) : '',
            (int)$r['total_applications'],
            (int)$r['accepted'],
            (int)$r['rejected'],
            (int)$r['pending'],
            (int)($isTrainingProvider ? $r['training_started'] : $r['hired']),
            (int)($isTrainingProvider ? $r['training_completed'] : $r['fired']),
            $rate,
        ]);
    }

    // ── Totals row ──────────────────────────────────────────────────────────
    if (!empty($rows)) {
        $totals = array_reduce($rows, function ($carry, $r) use ($isTrainingProvider) {
            $carry['apps']     += (int)$r['total_applications'];
            $carry['accepted'] += (int)$r['accepted'];
            $carry['rejected'] += (int)$r['rejected'];
            $carry['pending']  += (int)$r['pending'];
            $carry['hired']    += (int)$r['hired'];
            $carry['fired']    += (int)$r['fired'];
            $carry['training_started'] += (int)$r['training_started'];
            $carry['training_completed'] += (int)$r['training_completed'];
            return $carry;
        }, ['apps' => 0, 'accepted' => 0, 'rejected' => 0, 'pending' => 0, 'hired' => 0, 'fired' => 0, 'training_started' => 0, 'training_completed' => 0]);

        $overallRate = $totals['apps'] > 0
            ? round(($totals['accepted'] / $totals['apps']) * 100, 1)
            : 0;

        fputcsv($out, []);
        fputcsv($out, [
            '',
            'TOTALS',
            '',
            '',
            '',
            '',
            '',
            '',
            $totals['apps'],
            $totals['accepted'],
            $totals['rejected'],
            $totals['pending'],
            $isTrainingProvider ? $totals['training_started'] : $totals['hired'],
            $isTrainingProvider ? $totals['training_completed'] : $totals['fired'],
            $overallRate,
        ]);
    }

    fclose($out);
    exit;
}

// ─────────────────────────────────────────────────────────────────────────────
//  APPLICANTS REPORT  (one row per applicant)
// ─────────────────────────────────────────────────────────────────────────────
if ($type === 'applicants') {
    // Check if osy_profiles still has email/phone column for backwards compatibility
    $profileColumns = array_column($database->fetchAll("SHOW COLUMNS FROM osy_profiles"), 'Field');
    $emailSelect    = in_array('email', $profileColumns, true) ? "COALESCE(u.email, p.email)" : "u.email";
    $phoneSelect    = in_array('phone', $profileColumns, true) ? "COALESCE(u.phone, p.phone)" : "u.phone";

    $rows = $database->fetchAll(
        "SELECT o.title                                AS posting_title,
                o.type                                AS posting_type,
                o.status                              AS posting_status,
                p.last_name, p.first_name, p.middle_name, p.suffix,
                p.gender, p.age, p.date_of_birth,
                p.barangay, p.education_level, p.course, p.experience_years,
                p.primary_skill, p.skills, p.certificates, p.work_status, p.engagement_status,
                {$emailSelect}                        AS email,
                {$phoneSelect}                        AS phone,
                m.status                              AS application_status,
                CASE WHEN o.type = 'Job Opening' THEN m.match_score ELSE NULL END AS match_score,
                m.created_at                          AS applied_at
         FROM osy_matches m
         JOIN opportunities o ON o.id = m.opportunity_id
         JOIN osy_profiles  p ON p.id = m.osy_id
         LEFT JOIN users    u ON u.id = p.created_by AND u.role = 'youth'
         {$whereClause}
         {$matchJoin}
         {$matchWhere}
         ORDER BY o.title ASC, m.status ASC, p.last_name ASC, p.first_name ASC",
        $params,
        $types
    );

    $label    = $isEmployer ? 'Job-Applicants' : 'Program-Applicants';
    $filename = "{$roleLabel}_{$label}_List_{$dateStamp}.csv";

    header('Content-Type: text/csv; charset=utf-8');
    header("Content-Disposition: attachment; filename=\"{$filename}\"");
    header('Cache-Control: no-cache, no-store, must-revalidate');
    header('Pragma: no-cache');
    header('Expires: 0');

    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF"); // UTF-8 BOM for Excel

    // ── Cover rows ──────────────────────────────────────────────────────────
    fputcsv($out, [($isEmployer ? 'Job Applicants' : 'Program Applicants') . ' — Full List']);
    fputcsv($out, ["Provider: {$providerName}"]);
    fputcsv($out, ["Generated: {$dateGenerated}"]);
    fputcsv($out, ["Total Records: " . count($rows)]);
    fputcsv($out, []);

    // ── Column headers ──────────────────────────────────────────────────────
    $headers = [
        '#',
        $isEmployer ? 'Job Title' : 'Program Name',
        'Posting Type',
        'Posting Status',
        'Last Name',
        'First Name',
        'Middle Name',
        'Suffix',
        'Sex',
        'Age',
        'Date of Birth',
        'Barangay',
        'Education Level',
        'Course',
        'Years of Experience',
        'Primary Skill',
        'Additional Skills',
        'Certifications',
        'Work Status',
        'Email',
        'Phone',
        'Application Status',
    ];
    if (!$isTrainingProvider) {
        $headers[] = 'Match Score';
    }
    $headers[] = 'Date Applied';
    fputcsv($out, $headers);

    // ── Data rows ───────────────────────────────────────────────────────────
    foreach ($rows as $i => $r) {
        $row = [
            $i + 1,
            safe($r['posting_title']),
            safe($r['posting_type']),
            safe($r['posting_status']),
            safe($r['last_name']),
            safe($r['first_name']),
            safe($r['middle_name']),
            safe($r['suffix']),
            safe($r['gender']),
            safe($r['age']),
            $r['date_of_birth'] ? date('Y-m-d', strtotime($r['date_of_birth'])) : '',
            safe($r['barangay']),
            safe($r['education_level']),
            safe($r['course']),
            $r['experience_years'] !== null ? (string) $r['experience_years'] : '',
            safe($r['primary_skill']),
            safe($r['skills']),
            safe($r['certificates']),
            safe($r['work_status'] ?? $r['engagement_status']),
            safe($r['email']),
            safe($r['phone']),
            safe($r['application_status']),
        ];
        if (!$isTrainingProvider) {
            $row[] = $r['match_score'] !== null ? (int)$r['match_score'] : '';
        }
        $row[] = $r['applied_at'] ? date('Y-m-d', strtotime($r['applied_at'])) : '';
        fputcsv($out, $row);
    }

    fclose($out);
    exit;
}

http_response_code(400);
echo 'Invalid export type.';
