<?php
// api/update_notification_group.php

header('Content-Type: application/json');
require_once __DIR__ . '/../init.php';

if (!$user->isLoggedIn() || ($_SESSION['role'] ?? '') !== 'lydo') {
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'Method not allowed']);
    exit;
}

$groupId = $_POST['group_id'] ?? null;
$groupName = trim($_POST['group_name'] ?? '');
$submittedIds = $_POST['user_ids'] ?? [];

if (!$groupId || $groupName === '' || !is_array($submittedIds) || empty($submittedIds)) {
    echo json_encode(['success' => false, 'message' => 'Group ID, name, and at least one account are required.']);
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
    if (count($activeUsers) !== count($userIds)) {
        throw new InvalidArgumentException('All group members must be active user accounts.');
    }

    // Verify ownership
    $group = $database->fetchOne("SELECT id FROM notification_groups WHERE id = ? AND created_by = ?", [$groupId, $user->getCurrentUserId()], 'ii');
    if (!$group) {
        echo json_encode(['success' => false, 'message' => 'Group not found or access denied.']);
        exit;
    }

    $database->beginTransaction();
    $transactionStarted = true;
    // Update name
    $database->execute('UPDATE notification_groups SET name = ? WHERE id = ?', [$groupName, $groupId], 'si');

    // Replace both account-based and legacy profile-based membership.
    $database->execute('DELETE FROM notification_group_users WHERE group_id = ?', [$groupId], 'i');
    $database->execute('DELETE FROM group_members WHERE group_id = ?', [$groupId], 'i');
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

    echo json_encode(['success' => true]);
} catch (Throwable $e) {
    if ($transactionStarted) {
        $database->rollback();
    }
    http_response_code($e instanceof InvalidArgumentException ? 400 : 500);
    error_log('Unable to update notification group: ' . $e);
    echo json_encode(['success' => false, 'message' => $e instanceof InvalidArgumentException ? $e->getMessage() : 'Unable to update the notification group.']);
}
