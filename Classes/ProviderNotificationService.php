<?php

class ProviderNotificationService
{
    private Database $db;

    public function __construct(Database $database)
    {
        $this->db = $database;
    }

    protected function createNotificationService(): Notification
    {
        require_once __DIR__ . '/Notification.php';
        return new Notification($this->db);
    }

    protected function createEmailService(): EmailService
    {
        require_once __DIR__ . '/EmailService.php';
        return new EmailService($this->db);
    }

    protected function createSmsService(): SmsService
    {
        require_once __DIR__ . '/SmsService.php';
        return new SmsService($this->db);
    }

    public function send(int $providerId, int $opportunityId, string $audience, array $matchIds, string $title, string $message, array $channels, string $purpose, ?array $uploadedFiles = null): array
    {
        if ($providerId <= 0 || $opportunityId <= 0) {
            return ['success' => false, 'message' => 'Invalid provider notification request.'];
        }
        if (
            trim($title) === ''
            || trim($message) === ''
            || mb_strlen($title) > 255
            || mb_strlen($message) > 5000
            || preg_match('/\{\{[^}]*\}\}/', $message)
        ) {
            return ['success' => false, 'message' => 'Enter a valid title and plain-text message without placeholder variables.'];
        }
        $purpose = trim($purpose);
        if ($purpose === '' || mb_strlen($purpose) > 255) {
            return ['success' => false, 'message' => 'Enter a purpose of up to 255 characters.'];
        }

        $provider = $this->db->fetchOne(
            "SELECT id, official_provider_key FROM users WHERE id = ? AND role IN ('employer', 'training_provider') AND status = 'Active' AND is_active = 1 LIMIT 1",
            [$providerId],
            'i'
        );
        if (!$provider) {
            return ['success' => false, 'message' => 'An approved provider account is required.'];
        }

        $opportunity = $this->db->fetchOne(
            "SELECT id, title, type, status, deadline FROM opportunities WHERE id = ? AND provider_id = ? LIMIT 1",
            [$opportunityId, $providerId],
            'ii'
        );
        if (!$opportunity) {
            return ['success' => false, 'message' => 'You can only message youth associated with your own opportunity.'];
        }

        $statusPrefix = 'status:';
        $statusAudience = strpos($audience, $statusPrefix) === 0
            ? substr($audience, strlen($statusPrefix))
            : null;
        $validApplicationStatuses = $opportunity['type'] === 'Job Opening'
            ? ['Pending', 'Accepted', 'Rejected', 'Cancelled', 'Hired', 'Fired']
            : ['Pending', 'Accepted', 'Rejected', 'Cancelled', 'Training Started', 'Training Completed', 'Did Not Pass'];
        $isStatusAudience = $statusAudience !== null
            && in_array($statusAudience, $validApplicationStatuses, true);

        if (!in_array($audience, ['applicants', 'matched'], true) && !$isStatusAudience) {
            return ['success' => false, 'message' => 'Invalid provider notification audience.'];
        }
        if ($audience === 'matched' && $opportunity['type'] !== 'Job Opening') {
            return ['success' => false, 'message' => 'Matched-youth outreach is available only for job opportunities.'];
        }
        if ($audience === 'matched' && ($opportunity['status'] !== 'Open' || (!empty($opportunity['deadline']) && $opportunity['deadline'] < date('Y-m-d')))) {
            return ['success' => false, 'message' => 'Matched-youth outreach is available only for open opportunities before their deadline.'];
        }

        if (!$isStatusAudience) {
            $matchIds = array_values(array_unique(array_map('intval', $matchIds)));
            if (count($matchIds) === 0 || count($matchIds) > 100) {
                return ['success' => false, 'message' => 'Select between 1 and 100 recipients.'];
            }
        } else {
            $matchIds = [];
        }

        static $cachedCols = null;
        if ($cachedCols === null) {
            if (file_exists(dirname(__DIR__) . '/.schema_upgraded')) {
                $cachedCols = ['email', 'phone'];
            } else {
                $cachedCols = array_column($this->db->fetchAll("SHOW COLUMNS FROM osy_profiles"), 'Field');
            }
        }
        $profileEmail = in_array('email', $cachedCols, true) ? 'p.email' : 'NULL';
        $profilePhone = in_array('phone', $cachedCols, true) ? 'p.phone' : 'NULL';

        if ($isStatusAudience) {
            $audienceFilter = 'm.is_application = 1 AND m.status = ?';
            $recipientParams = [$providerId, $opportunityId, $statusAudience];
            $recipientTypes = 'iis';
            $recipientFilter = 'm.opportunity_id = ? AND ' . $audienceFilter;
        } else {
            $placeholders = implode(',', array_fill(0, count($matchIds), '?'));
            $audienceFilter = $audience === 'applicants'
                ? 'm.is_application = 1'
                : 'm.is_application = 0 AND m.match_score >= 70 AND p.verification_status = \'Verified\'';
            $recipientParams = [$providerId, $opportunityId, ...$matchIds];
            $recipientTypes = 'ii' . str_repeat('i', count($matchIds));
            $recipientFilter = "m.opportunity_id = ? AND m.id IN ({$placeholders}) AND {$audienceFilter}";
        }
        $recipientLimit = $isStatusAudience ? ' LIMIT 101' : '';

        $recipients = $this->db->fetchAll(
            "SELECT m.id AS match_id, m.osy_id, p.first_name, p.last_name, {$profileEmail} AS profile_email, {$profilePhone} AS profile_phone,
                    u.id AS user_id, u.email AS user_email, u.phone AS user_phone, o.title AS opportunity_title
             FROM osy_matches m
             JOIN opportunities o ON o.id = m.opportunity_id AND o.provider_id = ?
             JOIN osy_profiles p ON p.id = m.osy_id
             JOIN users u ON u.id = p.created_by
               AND u.role = 'youth'
               AND u.status = 'Active'
               AND COALESCE(u.is_active, 1) = 1
             WHERE {$recipientFilter}{$recipientLimit}",
            $recipientParams,
            $recipientTypes
        ) ?: [];

        if ($isStatusAudience && count($recipients) === 0) {
            return ['success' => false, 'message' => "No eligible applicants have the {$statusAudience} status."];
        }
        if ($isStatusAudience && count($recipients) > 100) {
            return ['success' => false, 'message' => 'Status audiences are limited to 100 recipients. No notifications were sent.'];
        }
        if (!$isStatusAudience && count($recipients) !== count($matchIds)) {
            return ['success' => false, 'message' => 'One or more selected recipients are not eligible for this opportunity or audience. No notifications were sent.'];
        }

        if (empty($channels['in_app']) && empty($channels['email']) && empty($channels['sms'])) {
            return ['success' => false, 'message' => 'Select at least one delivery channel.'];
        }

        $sourceAttachments = [];
        if ($uploadedFiles !== null) {
            require_once __DIR__ . '/AttachmentService.php';
            $attachmentResult = (new AttachmentService($this->db))->storeUploadedFiles(
                $uploadedFiles,
                'notification',
                $opportunityId,
                $providerId
            );
            if (!$attachmentResult['success']) {
                return $attachmentResult;
            }
            $sourceAttachments = $attachmentResult['attachments'];
        }

        $counts = [];
        foreach (['in_app', 'email', 'sms'] as $channel) {
            $counts[$channel] = ['sent' => 0, 'failed' => 0, 'skipped' => 0];
        }

        $notification = $this->createNotificationService();
        $emailService = !empty($channels['email']) ? $this->createEmailService() : null;
        $smsService = !empty($channels['sms']) ? $this->createSmsService() : null;
        $deliveryErrors = [];
        require_once __DIR__ . '/AttachmentService.php';
        $attachmentService = new AttachmentService($this->db);
        $senderLabel = match (strtolower(trim((string) ($provider['official_provider_key'] ?? '')))) {
            'peso' => 'PESO',
            'tesda' => 'TESDA',
            default => 'Opportunity Provider',
        };
        foreach ($recipients as $recipient) {
            $name = trim(($recipient['first_name'] ?? '') . ' ' . ($recipient['last_name'] ?? ''));
            $personalMessage = 'From: ' . $senderLabel . "\n\n" . $message;

            if (!empty($channels['in_app'])) {
                $saved = $notification->create([
                    'title' => $title,
                    'message' => $personalMessage,
                    'type' => $audience === 'matched' ? 'Match' : 'Opportunity',
                    'recipient_type' => 'Specific',
                    'recipient_id' => (int) $recipient['user_id'],
                    'created_by' => $providerId,
                ], false);
                $counts['in_app'][$saved['success'] ? 'sent' : 'failed']++;
                if (!$saved['success']) $deliveryErrors[] = $saved['message'];
                if (!empty($saved['success']) && $sourceAttachments) {
                    $attachmentService->copyForEntity(
                        $sourceAttachments,
                        'notification',
                        (int) $saved['id'],
                        $providerId,
                        (int) $recipient['user_id']
                    );
                }
            }

            if (!empty($channels['email'])) {
                $email = $recipient['user_email'] ?: $recipient['profile_email'];
                if (!$email) {
                    $counts['email']['skipped']++;
                } else {
                    $safeTitle = htmlspecialchars($title, ENT_QUOTES, 'UTF-8');
                    $safeName = htmlspecialchars($name, ENT_QUOTES, 'UTF-8');
                    $safeMessage = nl2br(htmlspecialchars($personalMessage, ENT_QUOTES, 'UTF-8'));
                    $body = $emailService->buildStyledEmail($safeTitle, '<p>Hello ' . $safeName . ',</p><p>' . $safeMessage . '</p>');
                    $emailAttachments = array_map(static fn(array $a): array => [
                        'name' => $a['original_name'],
                        'path' => $a['path'],
                    ], $sourceAttachments);
                    $result = $emailService->send($email, $title, $body, $emailAttachments);
                    $counts['email'][!empty($result['success']) ? 'sent' : 'failed']++;
                    if (empty($result['success'])) $deliveryErrors[] = $result['message'] ?? 'Email delivery failed.';
                }
            }

            if (!empty($channels['sms'])) {
                $phone = $recipient['user_phone'] ?: $recipient['profile_phone'];
                if (!$phone) {
                    $counts['sms']['skipped']++;
                } else {
                    $smsMessage = $personalMessage;
                    if ($sourceAttachments) {
                        $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
                        $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
                        $basePath = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/')), '/');
                        $basePath = preg_replace('#/api$#', '', $basePath) ?: '';
                        $links = [];
                        try {
                            $recipientCopies = $attachmentService->copyForEntity(
                                $sourceAttachments,
                                'notification',
                                (int) $recipient['user_id'],
                                $providerId,
                                (int) $recipient['user_id'],
                                true
                            );
                            foreach ($recipientCopies as $attachment) {
                                $links[] = $attachment['original_name'] . ': ' . $scheme . '://' . $host . $basePath . '/api/download_attachment.php?id=' . (int) $attachment['id'] . '&token=' . rawurlencode($attachment['share_token']);
                            }
                        } catch (Throwable $exception) {
                            $deliveryErrors[] = 'SMS attachment link could not be created.';
                            error_log('Unable to create provider SMS attachment links: ' . $exception);
                        }
                        $smsMessage .= "\n\nAttachment download links:\n" . implode("\n", $links);
                    }
                    $result = $smsService->send($phone, $smsMessage, $title);
                    $counts['sms'][!empty($result['success']) ? 'sent' : 'failed']++;
                    if (empty($result['success'])) $deliveryErrors[] = $result['message'] ?? 'SMS delivery failed.';
                }
            }
        }

        if (class_exists('AuditLog')) {
            $auditLog = new AuditLog($this->db);
            $auditLog->logAction($providerId, $_SESSION['role'] ?? 'provider', 'sent opportunity notification', 'opportunity', $opportunityId, json_encode([
                'purpose' => $purpose,
                'audience' => $audience,
                'match_ids' => $matchIds,
                'channels' => $channels,
                'results' => $counts,
            ]));
        }

        $attempted = 0;
        $sent = 0;
        foreach ($counts as $channelCounts) {
            $attempted += $channelCounts['sent'] + $channelCounts['failed'];
            $sent += $channelCounts['sent'];
        }

        return [
            'success' => $attempted > 0 && $sent > 0,
            'message' => $sent > 0 ? 'Notification delivery completed.' : 'All selected delivery attempts failed or were unavailable.',
            'recipients' => count($recipients),
            'channels' => $counts,
            'errors' => array_slice($deliveryErrors, 0, 5),
        ];
    }
}