<?php

/**
 * AJAX API – Broadcast Notification
 * Handles notification logging + optional SMS/Email to recipients.
 * Supports all template variables: {{name}}, {{barangay}}, {{opportunity}},
 * {{company}}, {{course}}, {{percentage}}
 * Returns JSON.
 */
header('Content-Type: application/json');

ini_set('display_errors', '0');
set_error_handler(function (int $severity, string $message, string $file, int $line): bool {
  if (!(error_reporting() & $severity)) {
    return false;
  }

  if (in_array($severity, [E_NOTICE, E_USER_NOTICE, E_DEPRECATED, E_USER_DEPRECATED, E_STRICT], true)) {
    error_log("Notification endpoint notice: {$message} in {$file}:{$line}");
    return true;
  }

  throw new ErrorException($message, 0, $severity, $file, $line);
});

// Catch uncaught exceptions
set_exception_handler(function (Throwable $exception): void {
  error_log('Notification broadcast failed: ' . $exception);
  if (!headers_sent()) {
    http_response_code(500);
    header('Content-Type: application/json');
  }
  echo json_encode([
    'success' => false,
    'message' => 'Unable to send the notification because of a server error. Please try again or contact support.'
  ]);
});

require_once __DIR__ . '/../init.php';

if (!$user->isLoggedIn()) {
  echo json_encode(['success' => false, 'message' => 'Unauthorized']);
  exit;
}

if (($_SESSION['role'] ?? '') !== 'lydo') {
  http_response_code(403);
  echo json_encode(['success' => false, 'message' => 'Only LYDO can use the system-wide broadcast workflow.']);
  exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
  echo json_encode(['success' => false, 'message' => 'Method not allowed']);
  exit;
}

// Validate form nonce exists (but don't consume yet - only consume after successful processing)
$formNonce = $_POST['form_nonce'] ?? '';
if (empty($formNonce)) {
  echo json_encode(['success' => false, 'message' => 'Missing form nonce.']);
  exit;
}

// Verify nonce is valid (check if it matches session)
if (empty($_SESSION['form_nonce']) || !hash_equals($_SESSION['form_nonce'], $formNonce)) {
  echo json_encode(['success' => false, 'message' => 'This request has already been submitted or the session expired.']);
  exit;
}

$title        = trim($_POST['title']        ?? '');
$message_text = trim($_POST['message']      ?? '');
$type         = $_POST['type']              ?? 'System';

// Trim target group to ensure consistent comparison
$rawTargetGroup = $_POST['target_group'] ?? 'All';
if (!is_string($rawTargetGroup)) {
  echo json_encode(['success' => false, 'message' => 'Choose a valid notification audience.']);
  exit;
}
$target_group = trim($rawTargetGroup);

$smsEnabled   = !empty($_POST['send_sms']);
$emailEnabled = !empty($_POST['send_email']);
$inAppEnabled = !empty($_POST['send_in_app']);

if (!$smsEnabled && !$emailEnabled && !$inAppEnabled) {
  echo json_encode(['success' => false, 'message' => 'Select at least one notification delivery method.']);
  exit;
}

// ── Broadcast-wide template variables (same for all recipients) ───────────────
$tplOpportunity = trim($_POST['tpl_opportunity'] ?? '');
$tplCompany     = trim($_POST['tpl_company']     ?? '');
$tplCourse      = trim($_POST['tpl_course']      ?? '');
$tplPercentage  = trim($_POST['tpl_percentage']  ?? '');
$templateId    = (int)($_POST['template_id'] ?? 0);

$target_barangay = trim($_POST['target_barangay'] ?? '');

require_once __DIR__ . '/../Classes/Notification.php';
$notification = new Notification($database);
if (!is_string($type) || !in_array($type, Notification::supportedTypes(), true)) {
  echo json_encode(['success' => false, 'message' => 'Choose a valid notification type.']);
  exit;
}
if (!in_array($target_group, ['All', 'OSY', 'Non-OSY', 'Matched', 'Unemployed', 'Employed', 'In Training', 'Specific', 'Role'], true)) {
  echo json_encode(['success' => false, 'message' => 'Choose a valid notification audience.']);
  exit;
}
if ($templateId > 0) {
  $template = $notification->getTemplateById($templateId);
  if (!$template) {
    echo json_encode(['success' => false, 'message' => 'Selected template was not found.']);
    exit;
  }
  $message_text = $template['body'];
  if (!$title && !empty($template['subject'])) $title = $template['subject'];
}

if (!$title || !$message_text) {
  echo json_encode(['success' => false, 'message' => 'Title and message are required.']);
  exit;
}

// ── Build recipient list ──────────────────────────────────────────────────────
$mapRegisteredUsers = static function (array $users): array {
  return array_map(static function (array $registeredUser): array {
    $nameParts = preg_split('/\s+/', trim((string) ($registeredUser['fullname'] ?? '')), 2) ?: [];
    return [
      'id' => (int) $registeredUser['id'],
      'created_by' => (int) $registeredUser['id'],
      'first_name' => $nameParts[0] ?? '',
      'last_name' => $nameParts[1] ?? '',
      'fullname' => trim((string) ($registeredUser['fullname'] ?? '')),
      'email' => $registeredUser['email'] ?? '',
      'phone' => $registeredUser['phone'] ?? '',
      'barangay' => $registeredUser['barangay'] ?? '',
      'profile_type' => $registeredUser['role'] ?? '',
    ];
  }, $users);
};

$fetchActiveUsers = static function (array $ids = [], array $roles = []) use ($database, $mapRegisteredUsers): array {
  $query = "SELECT id, fullname, email, phone, barangay, role
            FROM users
            WHERE status = 'Active' AND COALESCE(is_active, 1) = 1";
  $params = [];
  $types = '';
  if ($ids) {
    $query .= ' AND id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')';
    $params = array_merge($params, $ids);
    $types .= str_repeat('i', count($ids));
  }
  if ($roles) {
    $query .= ' AND role IN (' . implode(',', array_fill(0, count($roles), '?')) . ')';
    $params = array_merge($params, $roles);
    $types .= str_repeat('s', count($roles));
  }
  return $mapRegisteredUsers($database->fetchAll($query, $params, $types));
};

$fetchSelectedUsers = static function (array $ids) use ($database, $mapRegisteredUsers): array {
  if (!$ids) return [];
  $placeholders = implode(',', array_fill(0, count($ids), '?'));
  $query = "SELECT id, fullname, email, phone, barangay, role
            FROM users
            WHERE id IN ({$placeholders})
              AND status = 'Active'
              AND COALESCE(is_active, 1) = 1";
  return $mapRegisteredUsers($database->fetchAll(
    $query,
    $ids,
    str_repeat('i', count($ids))
  ));
};

$fetchSelectedProfiles = static function (array $profileIds) use ($database): array {
  if (!$profileIds) return [];
  $placeholders = implode(',', array_fill(0, count($profileIds), '?'));
  $profileCols = array_column($database->fetchAll("SHOW COLUMNS FROM osy_profiles"), 'Field');
  $emailExpr = in_array('email', $profileCols, true) ? 'p.email' : 'NULL';
  $phoneExpr = in_array('phone', $profileCols, true) ? 'p.phone' : 'NULL';
  $profiles = $database->fetchAll(
    "SELECT p.id AS profile_id, u.id AS linked_user_id, p.first_name, p.last_name,
            CONCAT_WS(' ', p.first_name, p.middle_name, p.last_name) AS fullname,
            {$emailExpr} AS profile_email, {$phoneExpr} AS profile_phone,
            p.barangay, p.profile_type,
            u.email AS user_email, u.phone AS user_phone
     FROM osy_profiles p
     LEFT JOIN users u ON u.id = p.created_by
       AND u.role = 'youth'
       AND u.status = 'Active'
       AND COALESCE(u.is_active, 1) = 1
     WHERE p.id IN ({$placeholders})
       AND COALESCE(p.status, 'Active') NOT IN ('Deactivated','Inactive')",
    $profileIds,
    str_repeat('i', count($profileIds))
  ) ?: [];
  return array_map(static fn(array $p): array => [
    'id' => (int) ($p['linked_user_id'] ?: 0),
    'created_by' => (int) ($p['linked_user_id'] ?: 0),
    'profile_id' => (int) $p['profile_id'],
    'first_name' => $p['first_name'] ?? '',
    'last_name' => $p['last_name'] ?? '',
    'fullname' => $p['fullname'] ?? '',
    'email' => $p['user_email'] ?: $p['profile_email'],
    'phone' => $p['user_phone'] ?: $p['profile_phone'],
    'barangay' => $p['barangay'] ?? '',
    'profile_type' => $p['profile_type'] ?? '',
  ], $profiles);
};

$recipients        = [];
$recipient_type_db = 'Specific';
$recipient_roles = [];
$aiCreditRecipientId = null;

if ($type === 'AI_Credit') {
  $lydoUser = $database->fetchOne(
    "SELECT id FROM users WHERE role = 'lydo' AND status = 'Active' AND COALESCE(is_active, 1) = 1 LIMIT 1"
  );
  if (!$lydoUser) {
    echo json_encode(['success' => false, 'message' => 'No active LYDO account was found for this notification.']);
    exit;
  }
  $aiCreditRecipientId = (int) $lydoUser['id'];
  $recipients = $fetchActiveUsers([$aiCreditRecipientId], ['lydo']);
  $recipient_type_db = 'Specific';
  $target_barangay = '';
} else switch ($target_group) {
  case 'All':
    $recipients = $fetchActiveUsers();
    $recipient_type_db = 'All';
    break;
  case 'OSY':
    $recipients = $fetchActiveUsers([], ['youth']);
    $recipient_type_db = 'OSY';
    break;
  case 'Role':
    $allowedRoles = Notification::supportedRecipientRoles();
    $submittedRoles = $_POST['recipient_roles'] ?? [];
    $recipient_roles = is_array($submittedRoles)
      ? array_values(array_intersect($allowedRoles, array_map('strval', $submittedRoles)))
      : [];
    if (!$recipient_roles) {
      echo json_encode(['success' => false, 'message' => 'Select at least one valid account type.']);
      exit;
    }
    $recipients = $fetchActiveUsers([], $recipient_roles);
    $recipient_type_db = 'Role';
    break;
  case 'Specific':
    $submittedIds = $_POST['specific_ids'] ?? [];
    $submittedIds = is_array($submittedIds) ? $submittedIds : [];
    $profileIds = [];
    $legacyUserIds = [];
    foreach ($submittedIds as $submittedId) {
      $submittedId = trim((string) $submittedId);
      if (str_starts_with($submittedId, 'p:')) {
        $profileId = filter_var(substr($submittedId, 2), FILTER_VALIDATE_INT);
        if ($profileId && $profileId > 0) $profileIds[] = (int) $profileId;
      } else {
        $userId = filter_var($submittedId, FILTER_VALIDATE_INT);
        if ($userId && $userId > 0) $legacyUserIds[] = (int) $userId;
      }
    }
    $profileIds = array_values(array_unique($profileIds));
    $legacyUserIds = array_values(array_unique($legacyUserIds));
    $recipients = array_merge(
      $profileIds ? $fetchSelectedProfiles($profileIds) : [],
      $legacyUserIds ? $fetchSelectedUsers($legacyUserIds) : []
    );
    $recipient_type_db = 'Specific';
    break;
  case 'Non-OSY':
  case 'Unemployed':
  case 'Employed':
  case 'In Training':
  case 'Matched':
    require_once __DIR__ . '/../Classes/OSYProfile.php';
    $osyClass = new OSYProfile($database);
    $profiles = $osyClass->getAll();
    if ($target_group === 'Non-OSY') {
      $profiles = array_values(array_filter($profiles, static fn(array $p): bool => ($p['profile_type'] ?? '') !== 'OSY'));
    } elseif (in_array($target_group, ['Unemployed', 'Employed', 'In Training'], true)) {
      $profileStatus = $target_group === 'Unemployed' ? 'Unemployed' : $target_group;
      $profiles = array_values(array_filter($profiles, static fn(array $p): bool => ($p['status'] ?? '') === $profileStatus));
    } else {
      $matched = $database->fetchAll(
        "SELECT DISTINCT m.osy_id
         FROM osy_matches m
         JOIN opportunities o ON o.id = m.opportunity_id AND o.type = 'Job Opening'
         WHERE m.match_score >= 70"
      );
      $matchedIds = array_map('intval', array_column($matched, 'osy_id'));
      $profiles = array_values(array_filter($profiles, static fn(array $p): bool => in_array((int) $p['id'], $matchedIds, true)));
    }
    $profileUserIds = array_values(array_unique(array_filter(array_map(
      static fn(array $profile): int => (int) ($profile['created_by'] ?? 0),
      $profiles
    ), static fn(int $id): bool => $id > 0)));
    $recipients = $profileUserIds ? $fetchActiveUsers($profileUserIds, ['youth']) : [];
    $recipient_type_db = 'OSY';
    break;
}

// If a specific barangay was provided, filter recipients to that barangay
if (!empty($target_barangay)) {
  $recipients = array_values(array_filter($recipients, fn($p) => (trim($p['barangay'] ?? '') === trim($target_barangay))));
}

if (!$recipients) {
  echo json_encode(['success' => false, 'message' => 'No active recipients were found for the selected target.']);
  exit;
}

if ($target_group === 'Specific' && $inAppEnabled && ($smsEnabled || $emailEnabled)) {
  $hasLinkedActiveYouthAccount = false;
  foreach ($recipients as $recipient) {
    if ((int) ($recipient['created_by'] ?? 0) > 0) {
      $hasLinkedActiveYouthAccount = true;
      break;
    }
  }
  if (!$hasLinkedActiveYouthAccount) {
    $inAppEnabled = false;
  }
}

require_once __DIR__ . '/../Classes/AttachmentService.php';
$attachmentService = new AttachmentService($database);
$sourceAttachments = [];
if (!empty($_FILES['attachment']['name'])) {
  $attachmentResult = $attachmentService->storeUploadedFiles(
    $_FILES['attachment'],
    'notification',
    0,
    (int) $_SESSION['user_id']
  );
  if (!$attachmentResult['success']) {
    echo json_encode(['success' => false, 'message' => $attachmentResult['message']]);
    exit;
  }
  $sourceAttachments = $attachmentResult['attachments'];
}

/**
 * Replace all template variables in a message string for a given recipient.
 */
function replaceTemplateVars(string $text, array $rec, array $broadcastVars): string
{
  // Per-recipient (personalized)
  $fullName = trim((string) ($rec['fullname'] ?? (($rec['first_name'] ?? '') . ' ' . ($rec['last_name'] ?? ''))));
  global $notification;
  $rendered = $notification->renderTemplate(['body' => $text], [
    'name' => $fullName ?: ($rec['first_name'] ?? ''),
    'barangay' => $rec['barangay'] ?? '',
    'opportunity' => $broadcastVars['opportunity'],
    'company' => $broadcastVars['company'],
    'course' => $broadcastVars['course'],
    'percentage' => $broadcastVars['percentage'],
  ]);

  return $rendered['body'];
}

$broadcastVars = [
  'opportunity' => $tplOpportunity,
  'company'     => $tplCompany,
  'course'      => $tplCourse,
  'percentage'  => $tplPercentage,
];

/**
 * Build the styled HTML email body.
 */
function buildEmailHtml(string $recipientName, string $personalMsg, string $title): string
{
  $safeMsg  = nl2br(htmlspecialchars($personalMsg));
  $safeTitle = htmlspecialchars($title);
  $safeRecipient = htmlspecialchars($recipientName);
  $year = date('Y');
  return "
<!DOCTYPE html>
<html>
<head><meta charset='UTF-8'><meta name='viewport' content='width=device-width,initial-scale=1'></head>
<body style='margin:0;padding:0;background:#f1f5f9;font-family:Arial,sans-serif'>
  <table width='100%' cellpadding='0' cellspacing='0' style='background:#f1f5f9;padding:32px 16px'>
    <tr><td align='center'>
      <table width='600' cellpadding='0' cellspacing='0' style='max-width:600px;width:100%;background:#ffffff;border-radius:16px;overflow:hidden;box-shadow:0 4px 24px rgba(0,0,0,0.08)'>

        <!-- Header -->
        <tr>
          <td style='background:linear-gradient(135deg,#1e3a8a 0%,#1d4ed8 100%);padding:32px 40px'>
            <table width='100%' cellpadding='0' cellspacing='0'>
              <tr>
                <td>
                  <p style='margin:0 0 4px 0;font-size:11px;font-weight:700;letter-spacing:2px;color:#93c5fd;text-transform:uppercase'>Youth Profiling</p>
                  <h1 style='margin:0;font-size:24px;font-weight:800;color:#ffffff;line-height:1.2'>Youth Registry System</h1>
                </td>
                <td align='right' style='vertical-align:middle'>
                  <div style='width:48px;height:48px;background:rgba(255,255,255,0.15);border-radius:12px;display:inline-flex;align-items:center;justify-content:center'>
                    <span style='font-size:28px;color:#ffffff'>🔔</span>
                  </div>
                </td>
              </tr>
            </table>
          </td>
        </tr>

        <!-- Subject Banner -->
        <tr>
          <td style='background:#eff6ff;padding:14px 40px;border-bottom:1px solid #dbeafe'>
            <p style='margin:0;font-size:13px;font-weight:700;color:#1e40af;text-transform:uppercase;letter-spacing:1px'>" . htmlspecialchars($title) . "</p>
          </td>
        </tr>

        <!-- Body -->
        <tr>
          <td style='padding:36px 40px'>
            <p style='margin:0 0 20px 0;font-size:16px;color:#374151'>Dear <strong style='color:#1e3a8a'>{$safeRecipient}</strong>,</p>
            <div style='font-size:15px;line-height:1.8;color:#4b5563;background:#f8fafc;border-left:4px solid #1d4ed8;border-radius:0 8px 8px 0;padding:20px 24px;margin-bottom:28px'>
              {$safeMsg}
            </div>
            <p style='margin:0;font-size:13px;color:#6b7280'>If you have questions, please contact your assigned youth coordinator or visit the Youth Profiling System support.</p>
          </td>
        </tr>

        <!-- Footer -->
        <tr>
          <td style='background:#f8fafc;border-top:1px solid #e2e8f0;padding:24px 40px'>
            <p style='margin:0 0 4px 0;font-size:12px;color:#9ca3af;text-align:center'>This is an official notification from the Youth Profiling System.</p>
            <p style='margin:0;font-size:12px;color:#9ca3af;text-align:center'>Please do not reply to this email. © {$year} Youth Profiling System</p>
          </td>
        </tr>

      </table>
    </td></tr>
  </table>
</body>
</html>";
}

// ── Dispatch SMS / Email ──────────────────────────────────────────────────────
$sms_sent = 0;
$sms_failed = 0;
$email_sent = 0;
$email_failed = 0;
$in_app_sent = 0;
$in_app_failed = 0;
$push_sent = 0;
$errors = [];
$emailSvc = null;

if ($smsEnabled || $emailEnabled) {
  if ($smsEnabled) {
    require_once __DIR__ . '/../Classes/SmsService.php';
    $sms = new SmsService($database);
  }
  if ($emailEnabled) {
    require_once __DIR__ . '/../Classes/EmailService.php';
    $emailSvc = new EmailService($database);
  }

  foreach ($recipients as $rec) {
    $personalMsg  = replaceTemplateVars($message_text, $rec, $broadcastVars);
    $recipientName = trim((string) ($rec['fullname'] ?? (($rec['first_name'] ?? '') . ' ' . ($rec['last_name'] ?? ''))));

    if ($smsEnabled && !empty($rec['phone'])) {
      // SMS: strip HTML and send plain text
      $smsText = strip_tags($personalMsg);
      if ($sourceAttachments) {
        $recipientId = (int) ($rec['created_by'] ?? $rec['id'] ?? 0);
        $recipientCopies = $recipientId > 0
          ? $attachmentService->copyForEntity(
            $sourceAttachments,
            'notification',
            $recipientId,
            (int) $_SESSION['user_id'],
            $recipientId
          )
          : [];
        $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
        $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
        $basePath = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/')), '/');
        $basePath = preg_replace('#/api$#', '', $basePath) ?: '';
        $links = [];
        foreach ($recipientCopies as $attachment) {
          $links[] = $attachment['original_name'] . ': ' . $scheme . '://' . $host . $basePath . '/api/download_attachment.php?id=' . (int) $attachment['id'];
        }
        if ($links) $smsText .= "\n\nAttachment download links:\n" . implode("\n", $links);
      }
      try {
        $r = $sms->send($rec['phone'], $smsText, $title);
        $r['success'] ? $sms_sent++ : $sms_failed++;
        if (!$r['success']) $errors[] = ($recipientName ?: $rec['phone']) . ': ' . $r['message'];
      } catch (Throwable $e) {
        $sms_failed++;
        $errors[] = ($recipientName ?: $rec['phone']) . ': SMS delivery failed.';
        error_log('SMS broadcast delivery failed: ' . $e);
      }
    }

    if ($emailEnabled && $emailSvc instanceof EmailService && !empty($rec['email'])) {
      $htmlBody = buildEmailHtml($recipientName, $personalMsg, $title);
      try {
        $emailAttachments = array_map(static fn(array $a): array => [
          'name' => $a['original_name'],
          'path' => $a['path'],
        ], $sourceAttachments);
        $r = $emailSvc->send($rec['email'], $title, $htmlBody, $emailAttachments);
        $r['success'] ? $email_sent++ : $email_failed++;
        if (!$r['success']) $errors[] = $rec['email'] . ': ' . $r['message'];
      } catch (Throwable $e) {
        $email_failed++;
        $errors[] = $rec['email'] . ': Email delivery failed.';
        error_log('Email broadcast delivery failed: ' . $e);
      }
    }
  }
}

// ── Log to DB ─────────────────────────────────────────────────────────────────
// Log to DB
$result = ['success' => true, 'message' => 'Notification created successfully', 'id' => null];

// If this is an AI credit notification, limit to LYDO only
if ($type === 'AI_Credit') {
  $lydoId = $aiCreditRecipientId;
  if (!$lydoId) {
    echo json_encode(['success' => false, 'message' => 'LYDO user not found']);
    exit;
  }
  if (!$inAppEnabled) {
    $result['message'] = 'External notification sent successfully.';
  } else {
    $note = $notification->create([
      'title'          => $title,
      'message'        => $message_text,
      'type'           => $type,
      'recipient_type' => 'Specific',
      'recipient_id'   => $lydoId
    ]);
    if ($note['success']) {
      $result['id'] = $note['id'];
      $result['message'] = 'Notification sent to LYDO successfully.';
      $in_app_sent = 1;
      $push_sent += (int) ($note['push_delivered'] ?? 0);
      if ($sourceAttachments) $attachmentService->copyForEntity($sourceAttachments, 'notification', (int) $note['id'], (int) $_SESSION['user_id']);
    } else {
      $result = $note;
      $in_app_failed = 1;
    }
  }
} else {
  // Existing generic handling
  if (!$inAppEnabled) {
    $result['message'] = 'External notification sent successfully.';
  } elseif ($target_group === 'Role' && $recipient_type_db === 'Role') {
    $note = $notification->create([
      'title' => $title,
      'message' => $message_text,
      'type' => $type,
      'recipient_type' => 'Role',
      'recipient_roles' => $recipient_roles,
    ]);
    $in_app_sent = $note['success'] ? 1 : 0;
    $in_app_failed = $note['success'] ? 0 : 1;
    if ($note['success']) {
      $result['id'] = $note['id'];
      $push_sent += (int) ($note['push_delivered'] ?? 0);
      if ($sourceAttachments) $attachmentService->copyForEntity($sourceAttachments, 'notification', (int) $note['id'], (int) $_SESSION['user_id']);
    } else {
      $result = $note;
    }
  } elseif ($recipient_type_db === 'All' && $target_group === 'All') {
    $note = $notification->create([
      'title' => $title,
      'message' => $message_text,
      'type' => $type,
      'recipient_type' => 'All',
    ]);
    $in_app_sent = $note['success'] ? 1 : 0;
    $in_app_failed = $note['success'] ? 0 : 1;
    if ($note['success']) {
      $result['id'] = $note['id'];
      $push_sent += (int) ($note['push_delivered'] ?? 0);
      if ($sourceAttachments) $attachmentService->copyForEntity($sourceAttachments, 'notification', (int) $note['id'], (int) $_SESSION['user_id']);
    } else {
      $result = $note;
    }
  } elseif ($target_group === 'OSY' && $recipient_type_db === 'OSY') {
    $note = $notification->create([
      'title' => $title,
      'message' => $message_text,
      'type' => $type,
      'recipient_type' => 'OSY',
    ]);
    $in_app_sent = $note['success'] ? 1 : 0;
    $in_app_failed = $note['success'] ? 0 : 1;
    if ($note['success']) {
      $result['id'] = $note['id'];
      $push_sent += (int) ($note['push_delivered'] ?? 0);
      if ($sourceAttachments) $attachmentService->copyForEntity($sourceAttachments, 'notification', (int) $note['id'], (int) $_SESSION['user_id']);
    } else {
      $result = $note;
    }
  } else {
    $created = 0;
    $failed = 0;
    $profileOnlySelected = 0;
    $seenRecipients = [];
    foreach ($recipients as $rec) {
      $recipientId = $rec['created_by'] ?? null;
      if (!$recipientId) {
        $profileOnlySelected++;
        continue;
      }
      $seenKey = 'user:' . (int) $recipientId;
      if (isset($seenRecipients[$seenKey])) continue;
      $seenRecipients[$seenKey] = true;
      $note = $notification->create([
        'title'          => $title,
        'message'        => replaceTemplateVars($message_text, $rec, $broadcastVars),
        'type'           => $type,
        'recipient_type' => 'Specific',
        'recipient_id'   => $recipientId
      ]);
      if ($note['success']) {
        $created++;
        $push_sent += (int) ($note['push_delivered'] ?? 0);
        if ($sourceAttachments) $attachmentService->copyForEntity($sourceAttachments, 'notification', (int) $note['id'], (int) $_SESSION['user_id']);
      } else {
        $failed++;
        $errors[] = ($rec['fullname'] ?? trim(($rec['first_name'] ?? '') . ' ' . ($rec['last_name'] ?? ''))) . ': ' . $note['message'];
      }
    }
    $in_app_sent = $created;
    $in_app_failed = $failed;
    $result['id'] = $created > 0 ? 1 : null;
    if ($created === 0) {
      if ($profileOnlySelected > 0 && (!$inAppEnabled || $smsEnabled || $emailEnabled)) {
        $result['success'] = true;
      } elseif ($profileOnlySelected > 0) {
        $result['success'] = false;
        $result['message'] = "No selected youth profile has a linked active account for in-app delivery.";
      } else {
        $result['success'] = false;
        $result['message'] = "In-app notification delivery failed for {$failed} recipient(s).";
      }
    } else {
      $result['message'] = $failed > 0
        ? "In-app notification created for {$created} recipient(s); {$failed} failed."
        : "In-app notification created for {$created} recipient(s).";
    }
  }
}

$result['success'] = $in_app_sent > 0 || $sms_sent > 0 || $email_sent > 0;
if (!$result['success']) {
  $result['message'] = 'No selected delivery channel successfully delivered the notification.';
}

$summary = 'Notification broadcast successfully to ' . count($recipients) . ' recipient(s).';
if ($smsEnabled || $emailEnabled) {
  $parts = [];
  if ($smsEnabled)   $parts[] = "SMS: {$sms_sent} accepted by gateway, {$sms_failed} failed";
  if ($emailEnabled) $parts[] = "Email: {$email_sent} sent, {$email_failed} failed";
  $summary .= ' | ' . implode(' | ', $parts);
}
if ($inAppEnabled) {
  $summary .= " | In-app: {$in_app_sent} created, {$in_app_failed} failed";
  $summary .= " | Browser/device push: {$push_sent} delivered";
}

// Only consume the nonce after successful processing is complete
if ($result['success']) {
  unset($_SESSION['form_nonce']);
}

echo json_encode([
  'success'      => $result['success'],
  'message'      => $result['success'] ? $summary : $result['message'],
  'sms_sent'     => $sms_sent,
  'sms_failed'   => $sms_failed,
  'email_sent'   => $email_sent,
  'email_failed' => $email_failed,
  'push_sent'    => $push_sent,
  'errors'       => array_slice($errors, 0, 5),
  'notification' => $result['success'] && $result['id'] !== null ? [
    'id'             => $result['id'],
    'title'          => htmlspecialchars($title),
    'message'        => htmlspecialchars($message_text),
    'type'           => htmlspecialchars($type),
    'recipient_type' => $recipient_type_db,
    'status'         => 'Sent',
    'created_at'     => date('Y-m-d H:i:s'),
  ] : null,
]);
