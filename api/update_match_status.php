<?php
require_once __DIR__ . '/../init.php';

header('Content-Type: application/json');

if (!$user->isLoggedIn()) {
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

if (!in_array($_SESSION['role'] ?? '', ['lydo', 'employer', 'training_provider'], true)) {
    echo json_encode(['success' => false, 'message' => 'You are not allowed to make candidate decisions.']);
    exit;
}
if ($_SESSION['role'] !== 'lydo') {
    try {
        (new User($database))->assertOfficialProvider((int) $_SESSION['user_id'], (string) $_SESSION['role']);
    } catch (Throwable $e) {
        echo json_encode(['success' => false, 'message' => $e->getMessage()]);
        exit;
    }
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'Invalid request method']);
    exit;
}

// Read JSON input or standard POST data
// Use cached raw body from init.php (php://input can only be read once)
$rawBody = $GLOBALS['_RAW_INPUT'] ?? file_get_contents('php://input');
$input = json_decode($rawBody, true);
$match_id = $input['match_id'] ?? $_POST['match_id'] ?? null;
$status = $input['status'] ?? $_POST['status'] ?? null;
$csrfToken = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? $input['csrf_token'] ?? $_POST['csrf_token'] ?? '';

if (!is_string($csrfToken) || !validateCsrfToken($csrfToken)) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Invalid security token. Refresh the page and try again.']);
    exit;
}

if (!$match_id || !in_array($status, [
    'Accepted',
    'Rejected',
    'Pending',
    'Cancelled',
    'Training Started',
    'Training Completed',
    'Hired',
    'Fired',
], true)) {
    echo json_encode(['success' => false, 'message' => 'Invalid parameters']);
    exit;
}

require_once __DIR__ . '/../Classes/Matching.php';
$matching = new Matching($database);

if (($_SESSION['role'] ?? '') !== 'lydo') {
    $ownedMatch = $database->fetchOne(
        "SELECT m.id FROM osy_matches m JOIN opportunities o ON o.id = m.opportunity_id WHERE m.id = ? AND o.provider_id = ? AND m.is_application = 1 LIMIT 1",
        [intval($match_id), (int)$_SESSION['user_id']],
        'ii'
    );
    if (!$ownedMatch) {
        echo json_encode(['success' => false, 'message' => 'You can only update matches for your own opportunities.']);
        exit;
    }
}

$result = $matching->updateMatchStatus(intval($match_id), $status);

echo json_encode($result);
