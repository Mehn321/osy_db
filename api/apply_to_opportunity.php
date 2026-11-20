<?php
require_once __DIR__ . '/../init.php';

header('Content-Type: application/json');

if (!$user->isLoggedIn()) {
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'Invalid request method']);
    exit;
}

$opportunity_id = $_POST['opportunity_id'] ?? null;
$action = $_POST['action'] ?? null;

if (!$opportunity_id || ($action !== 'apply' && $action !== 'cancel')) {
    echo json_encode(['success' => false, 'message' => 'Invalid parameters']);
    exit;
}

// Only verified youth can apply or cancel
if ($_SESSION['role'] !== 'youth' || $_SESSION['status'] !== 'Active') {
    echo json_encode(['success' => false, 'message' => 'Only verified youth can apply or cancel opportunities']);
    exit;
}

require_once __DIR__ . '/../Classes/Matching.php';
$matching = new Matching($database);

// Cancellation remains available for an existing application even after closure.
$opportunityDetails = $database->fetchOne(
    "SELECT id, type FROM opportunities WHERE id = ? LIMIT 1",
    [(int) $opportunity_id],
    'i'
);
if (!$opportunityDetails) {
    echo json_encode(['success' => false, 'message' => 'Opportunity not found.']);
    exit;
}

// A youth may apply only to a currently open listing from an active provider.
if ($action === 'apply') {
    $opportunity = $database->fetchOne(
        "SELECT o.id, o.type FROM opportunities o JOIN users u ON u.id = o.provider_id
         WHERE o.id = ? AND o.status = 'Open' AND (o.deadline IS NULL OR o.deadline >= CURDATE())
           AND u.status = 'Active' AND u.is_active = 1 AND o.type <> 'Scholarship' LIMIT 1",
        [(int) $opportunity_id],
        'i'
    );
    if (!$opportunity) {
        echo json_encode(['success' => false, 'message' => 'This opportunity is no longer available for applications.']);
        exit;
    }
}

// Get OSY profile for the logged-in youth
$osyProfileClass = new OSYProfile($database);
$profile = $osyProfileClass->getByUserId($_SESSION['user_id']);
if (!$profile) {
    echo json_encode(['success' => false, 'message' => 'Youth profile not found.']);
    exit;
}

// Check if youth already applied
$existingMatch = $matching->getMatchByYouthAndOpportunity($profile['id'], $opportunity_id);

if ($action === 'cancel') {
    if (!$existingMatch) {
        echo json_encode(['success' => false, 'message' => 'No application found to cancel']);
        exit;
    }

    if ($opportunityDetails['type'] !== 'Job Opening') {
        if (empty($existingMatch['is_application'])) {
            echo json_encode(['success' => false, 'message' => 'Only submitted applications can be cancelled.']);
            exit;
        }
        $currentStatus = $existingMatch['status'] === 'In Progress' ? 'Pending' : $existingMatch['status'];
        if (!in_array($currentStatus, ['Pending', 'Accepted'], true)) {
            echo json_encode(['success' => false, 'message' => 'Only pending or accepted training applications can be cancelled.']);
            exit;
        }
        $database->execute(
            "UPDATE osy_matches SET status = 'Cancelled', updated_at = NOW()
             WHERE id = ? AND osy_id = ? AND is_application = 1",
            [(int) $existingMatch['id'], (int) $profile['id']],
            'ii'
        );
    } else {
        if ($existingMatch['status'] !== 'Pending') {
            echo json_encode(['success' => false, 'message' => 'Only pending job applications can be cancelled']);
            exit;
        }
        $database->execute(
            "DELETE FROM osy_matches WHERE id = ? AND osy_id = ?",
            [(int) $existingMatch['id'], (int) $profile['id']],
            'ii'
        );
    }

    // Log cancellation
    $auditLog = new AuditLog($database);
    $auditLog->logAction($_SESSION['user_id'], $_SESSION['role'], 'cancelled_application', 'opportunity', $opportunity_id, ['action' => 'youth_cancellation']);
    
    echo json_encode(['success' => true, 'message' => 'Application cancelled successfully']);
    exit;
}

if (($profile['eligibility_status'] ?? 'Eligible') !== 'Eligible') {
    echo json_encode(['success' => false, 'message' => 'Youth eligibility for new applications has ended.']);
    exit;
}

if (
    $existingMatch
    && !empty($existingMatch['is_application'])
    && !($opportunityDetails['type'] !== 'Job Opening' && $existingMatch['status'] === 'Cancelled')
) {
    echo json_encode(['success' => false, 'message' => 'You have already applied to this opportunity']);
    exit;
}

$applicationData = [
    'profile_id' => $profile['id'],
    'opportunity_id' => $opportunity_id,
    'status' => 'Pending'
];

if ($opportunityDetails['type'] === 'Job Opening') {
    $job = $database->fetchOne(
        'SELECT * FROM opportunities WHERE id = ? LIMIT 1',
        [(int) $opportunity_id],
        'i'
    );
    if (!$job) {
        echo json_encode(['success' => false, 'message' => 'Opportunity not found.']);
        exit;
    }
    $requiredSkills = $database->fetchAll(
        'SELECT skill FROM opportunity_required_skills WHERE opportunity_id = ?',
        [(int) $opportunity_id],
        'i'
    );
    $breakdown = $matching->calculateProfileBreakdown($profile, $job, $requiredSkills, true);
    $applicationData['match_score'] = $breakdown['score'];
}

$result = $matching->createMatchFromArray($applicationData);

if ($result['success']) {
    // Log the application in audit trail
    $auditLog = new AuditLog($database);
    $auditLog->logAction(
        $_SESSION['user_id'],
        $_SESSION['role'],
        'applied_to_opportunity',
        'opportunity',
        $opportunity_id,
        ['action' => 'youth_application']
    );

    // Send notification to provider
    require_once __DIR__ . '/../Classes/Opportunity.php';
    $opportunityClass = new Opportunity($database);
    $opp = $opportunityClass->getById($opportunity_id);

    if ($opp && $opp['provider_id']) {
        require_once __DIR__ . '/../Classes/Notification.php';
        $notification = new Notification($database);

        // Get youth profile info
        require_once __DIR__ . '/../Classes/OSYProfile.php';
        $osyProfile = new OSYProfile($database);
        $profile = $osyProfile->getByUserId($_SESSION['user_id']);

        if (!$profile) {
            echo json_encode(['success' => false, 'message' => 'Youth profile not found.']);
            exit;
        }

        $youthName = trim($profile['first_name'] . ' ' . $profile['last_name']);

        $notification->sendToUser(
            $opp['provider_id'],
            'New Application Received',
            $youthName . ' has applied to your opportunity: ' . $opp['title'],
            'Opportunity'
        );
    }
}

echo json_encode($result);
