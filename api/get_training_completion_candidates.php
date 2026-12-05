<?php
require_once __DIR__ . '/../init.php';

header('Content-Type: application/json');

if (!$user->isLoggedIn()) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

$role = $_SESSION['role'] ?? '';
if (!in_array($role, ['lydo', 'training_provider'], true)) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'You are not allowed to manage training outcomes.']);
    exit;
}

$opportunityId = filter_input(INPUT_GET, 'opportunity_id', FILTER_VALIDATE_INT);
if (!$opportunityId || $opportunityId < 1) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'A valid training program is required.']);
    exit;
}

if ($role !== 'lydo') {
    try {
        (new User($database))->assertOfficialProvider((int) $_SESSION['user_id'], $role);
    } catch (Throwable $e) {
        http_response_code(403);
        echo json_encode(['success' => false, 'message' => $e->getMessage()]);
        exit;
    }
}

try {
    $program = $database->fetchOne(
        "SELECT id, type, provider_id FROM opportunities WHERE id = ? LIMIT 1",
        [$opportunityId],
        'i'
    );
    if (!$program || $program['type'] === 'Job Opening') {
        http_response_code(404);
        echo json_encode(['success' => false, 'message' => 'Training program not found.']);
        exit;
    }
    if ($role !== 'lydo' && (int) $program['provider_id'] !== (int) $_SESSION['user_id']) {
        http_response_code(403);
        echo json_encode(['success' => false, 'message' => 'You can only manage outcomes for your own programs.']);
        exit;
    }

    $candidates = $database->fetchAll(
        "SELECT m.id, p.first_name, p.last_name, p.barangay
         FROM osy_matches m
         JOIN osy_profiles p ON p.id = m.osy_id
         WHERE m.opportunity_id = ? AND m.status = 'Training Started'
         ORDER BY p.last_name, p.first_name, m.id",
        [$opportunityId],
        'i'
    );
} catch (Throwable $e) {
    error_log('Training completion candidate lookup failed: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Unable to load training students. Please try again.']);
    exit;
}

echo json_encode(['success' => true, 'candidates' => $candidates]);
