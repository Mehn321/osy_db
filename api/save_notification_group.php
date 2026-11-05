<?php
// api/save_notification_group.php
header('Content-Type: application/json');
require_once __DIR__ . '/../init.php';

if (!$user->isLoggedIn() || ($_SESSION['role'] ?? '') !== 'lydo') {
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

// Only allow POST requests
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'Method not allowed']);
    exit;
}

$groupName = trim($_POST['group_name'] ?? '');
$submittedIds = $_POST['user_ids'] ?? [];

if ($groupName === '' || !is_array($submittedIds) || empty($submittedIds)) {
    echo json_encode(['success' => false, 'message' => 'Group name and at least one account are required.']);
    exit;
}

$transactionStarted = false;
try {
    $userIds = array_values(array_unique(array_filter(
        array_map('intval', $submittedIds),
        static fn(int $id): bool => $id > 0
    )));
    if (!$userIds) {
        throw new InvalidArgumentException('Select at least one valid active account.');
    }

    $placeholders = implode(',', array_fill(0, count($userIds), '?'));
    $activeUsers = $database->fetchAll(
        "SELECT id FROM users WHERE id IN ({$placeholders}) AND status = 'Active' AND COALESCE(is_active, 1) = 1",
        $userIds,
        str_repeat('i', count($userIds))
    );
    $activeIds = array_map('intval', array_column($activeUsers, 'id'));
    if (count($activeIds) !== count($userIds)) {
        throw new InvalidArgumentException('All group members must be active user accounts.');
    }

    $database->beginTransaction();
    $transactionStarted = true;
    $database->execute(
        'INSERT INTO notification_groups (name, created_by) VALUES (?, ?)',
        [$groupName, $user->getCurrentUserId()],
        'si'
    );
    $groupId = (int) $database->lastInsertId();
    $memberPlaceholders = implode(',', array_fill(0, count($userIds), '(?, ?)'));
    $params = [];
    foreach ($userIds as $userId) {
        $params[] = $groupId;
        $params[] = $userId;
    }
    $database->execute(
        'INSERT INTO notification_group_users (group_id, user_id) VALUES ' . $memberPlaceholders,
        $params,
        str_repeat('ii', count($userIds))
    );
    $database->commit();
    $transactionStarted = false;

    echo json_encode(['success' => true, 'group_id' => $groupId]);
} catch (Throwable $e) {
    if ($transactionStarted) {
        $database->rollback();
    }
    http_response_code($e instanceof InvalidArgumentException ? 400 : 500);
    error_log('Unable to save notification group: ' . $e);
    echo json_encode(['success' => false, 'message' => $e instanceof InvalidArgumentException ? $e->getMessage() : 'Unable to save the notification group.']);
}
