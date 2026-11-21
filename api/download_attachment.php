<?php
header('X-Content-Type-Options: nosniff');
require_once __DIR__ . '/../init.php';

if (!$user->isLoggedIn()) {
    http_response_code(401);
    exit;
}

$id = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT);
if (!$id || $id <= 0) {
    http_response_code(400);
    exit;
}

require_once __DIR__ . '/../Classes/AttachmentService.php';
$attachmentService = new AttachmentService($database);
$attachment = $attachmentService->getPathById((int) $id);
if (!$attachment) {
    http_response_code(404);
    exit;
}

$sessionUserId = (int) ($_SESSION['user_id'] ?? 0);
$sessionRole = (string) ($_SESSION['role'] ?? '');
$authorized = false;

if ($attachment['entity_type'] === 'message') {
    $message = $database->fetchOne(
        'SELECT * FROM messages WHERE id = ? LIMIT 1',
        [(int) $attachment['entity_id']],
        'i'
    );
    if ($message) {
        $isStaffSender = $message['sender_type'] === 'admin' && (int) $message['sender_id'] === $sessionUserId;
        $isStaffRecipient = $message['recipient_type'] === 'admin' && (int) $message['recipient_id'] === $sessionUserId;
        $youthProfile = null;
        if ($message['sender_type'] === 'osy') {
            $youthProfile = $database->fetchOne(
                'SELECT created_by FROM osy_profiles WHERE id = ? LIMIT 1',
                [(int) $message['sender_id']],
                'i'
            );
        } elseif ($message['recipient_type'] === 'osy') {
            $youthProfile = $database->fetchOne(
                'SELECT created_by FROM osy_profiles WHERE id = ? LIMIT 1',
                [(int) $message['recipient_id']],
                'i'
            );
        }
        $isYouthParty = $youthProfile && (int) $youthProfile['created_by'] === $sessionUserId;
        $authorized = in_array($sessionRole, ['lydo', 'sk_chairman', 'employer', 'training_provider'], true)
            ? ($isStaffSender || $isStaffRecipient)
            : $isYouthParty;
    }
} elseif ($attachment['entity_type'] === 'notification') {
    $notification = $database->fetchOne(
        'SELECT * FROM notifications WHERE id = ? LIMIT 1',
        [(int) $attachment['entity_id']],
        'i'
    );
    if ($notification) {
        $isCreator = (int) ($notification['created_by'] ?? 0) === $sessionUserId;
        $isRecipient = $notification['recipient_type'] === 'Specific'
            && (int) $notification['recipient_id'] === $sessionUserId;
        $authorized = $isCreator || $isRecipient;
        if (!$authorized && $notification['recipient_type'] === 'All') {
            $authorized = in_array($sessionRole, ['youth', 'lydo', 'sk_chairman', 'employer', 'training_provider'], true);
        }
        if (!$authorized && $notification['recipient_type'] === 'OSY') {
            $authorized = $sessionRole === 'youth';
        }
        if (!$authorized && $notification['recipient_type'] === 'Role') {
            $roleMatches = $database->fetchOne(
                'SELECT role FROM notification_role_recipients WHERE notification_id = ? AND role = ? LIMIT 1',
                [(int) $notification['id'], $sessionRole],
                'is'
            );
            $authorized = $roleMatches !== null;
        }
    } elseif ((int) $attachment['entity_id'] > 0) {
        $eligible = $database->fetchOne(
            "SELECT p.id
             FROM opportunities o
             JOIN osy_matches m ON m.opportunity_id = o.id
             JOIN osy_profiles p ON p.id = m.osy_id
             WHERE o.id = ? AND o.provider_id = ? AND p.created_by = ?
             LIMIT 1",
            [(int) $attachment['entity_id'], (int) $attachment['uploaded_by'], $sessionUserId],
            'iii'
        );
        $authorized = $eligible !== null
            || (int) $attachment['uploaded_by'] === $sessionUserId
            || (int) $attachment['entity_id'] === $sessionUserId;
    }
}

if (!$authorized) {
    http_response_code(403);
    exit;
}

header('Content-Type: ' . $attachment['mime_type']);
header('Content-Length: ' . (string) $attachment['file_size']);
header('Content-Disposition: inline; filename="' . str_replace(['"', "\r", "\n"], '', $attachment['original_name']) . '"');
readfile($attachment['path']);
