<?php
// api/get_notification_group_members.php
// Returns members of a saved notification group.

header('Content-Type: application/json');
require_once __DIR__ . '/../init.php';

// Ensure user is authenticated
if (!$user->isLoggedIn() || ($_SESSION['role'] ?? '') !== 'lydo') {
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

$groupId = $_GET['group_id'] ?? null;
if (!$groupId) {
    echo json_encode(['success' => false, 'message' => 'group_id parameter is required']);
    exit;
}

try {
    $group = $database->fetchOne(
        'SELECT id FROM notification_groups WHERE id = ? AND created_by = ?',
        [(int) $groupId, $user->getCurrentUserId()],
        'ii'
    );
    if (!$group) {
        http_response_code(404);
        echo json_encode(['success' => false, 'message' => 'Group not found.']);
        exit;
    }

    $rows = $database->fetchAll(
        'SELECT user_id FROM notification_group_users WHERE group_id = ?',
        [(int) $groupId],
        'i'
    );
    $userIds = array_map('intval', array_column($rows, 'user_id'));

    if (!$userIds) {
        $legacyRows = $database->fetchAll(
            "SELECT DISTINCT p.created_by AS user_id
             FROM group_members gm
             JOIN osy_profiles p ON p.id = gm.osy_id
            JOIN users u ON u.id = p.created_by
              AND u.role = 'youth'
              AND u.status = 'Active'
              AND COALESCE(u.is_active, 1) = 1
             WHERE gm.group_id = ?",
            [(int) $groupId],
            'i'
        );
        $userIds = array_map('intval', array_column($legacyRows, 'user_id'));
    }

    echo json_encode(['success' => true, 'user_ids' => $userIds]);
} catch (Exception $e) {
    error_log('Unable to load notification group members: ' . $e);
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Unable to load the notification group.']);
}
