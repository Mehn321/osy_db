<?php
header('X-Content-Type-Options: nosniff');
require_once __DIR__ . '/../init.php';

$id = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT);
if (!$id || $id <= 0) {
    http_response_code(400);
    exit;
}

require_once __DIR__ . '/../Classes/AttachmentService.php';
$attachmentService = new AttachmentService($database);
$attachment = $attachmentService->getById((int) $id);
if (!$attachment) {
    http_response_code(404);
    exit;
}

$hasValidShareToken = AttachmentService::hasValidShareToken($attachment, $_GET['token'] ?? null);

if (!$user->isLoggedIn() && !$hasValidShareToken) {
    $recipientUserId = AttachmentService::getRecipientUserId($attachment);
    if ($recipientUserId === null && $attachment['entity_type'] === 'notification') {
        $notification = $database->fetchOne(
            'SELECT id, recipient_type, recipient_id FROM notifications WHERE id = ? LIMIT 1',
            [(int) $attachment['entity_id']],
            'i'
        );
        if (!$notification) {
            $recipientUserId = (int) $attachment['entity_id'];
        } elseif ($notification['recipient_type'] === 'Specific') {
            $recipientUserId = (int) $notification['recipient_id'];
        } elseif (in_array($notification['recipient_type'], ['All', 'OSY'], true)) {
            $recipientUserId = 0;
        } elseif ($notification['recipient_type'] === 'Role') {
            $roleRecipient = $database->fetchOne(
                'SELECT role FROM notification_role_recipients WHERE notification_id = ? AND role = ? LIMIT 1',
                [(int) $notification['id'], 'youth'],
                'is'
            );
            $recipientUserId = $roleRecipient ? 0 : null;
        }
    }

    $recipientRole = null;
    if ($recipientUserId > 0) {
        $recipient = $database->fetchOne('SELECT role FROM users WHERE id = ? LIMIT 1', [$recipientUserId], 'i');
        $recipientRole = $recipient['role'] ?? null;
    } elseif ($recipientUserId === 0) {
        $recipientRole = 'youth';
    }
    if ($recipientRole !== 'youth') {
        http_response_code(401);
        exit;
    }

    $_SESSION['pending_attachment_download_id'] = (int) $id;
    header('Location: ../pages/youth-login.php?attachment=1');
    exit;
}

$pendingAttachmentId = filter_var($_SESSION['pending_attachment_download_id'] ?? null, FILTER_VALIDATE_INT);
if ($pendingAttachmentId === (int) $id) {
    unset($_SESSION['pending_attachment_download_id']);
}

$sessionUserId = (int) ($_SESSION['user_id'] ?? 0);
$sessionRole = (string) ($_SESSION['role'] ?? '');
$recipientUserId = AttachmentService::getRecipientUserId($attachment);
$hasRecipientScope = $recipientUserId !== null;
$authorized = $hasValidShareToken || AttachmentService::isRecipient($attachment, $sessionUserId);

if (!$hasValidShareToken && !$hasRecipientScope && $attachment['entity_type'] === 'notification') {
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

$attachmentPath = $attachmentService->getLocalPath($attachment);
if ($attachmentPath === null || !is_file($attachmentPath)) {
    http_response_code(404);
    exit;
}

header('Cache-Control: private, no-store');
header('Content-Type: ' . $attachment['mime_type']);
header('Content-Length: ' . (string) $attachment['file_size']);
header('Content-Disposition: inline; filename="' . str_replace(['"', "\r", "\n"], '', $attachment['original_name']) . '"');
readfile($attachmentPath);
