<?php

class TrainingBroadcastService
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

    public function send(
        array $recipients,
        string $opportunityTitle,
        string $message,
        bool $sendSms,
        bool $sendEmail,
        int $senderId
    ): array {
        $opportunityTitle = trim($opportunityTitle);
        $message = trim($message);
        if ($opportunityTitle === '' || $message === '' || $senderId < 1) {
            return ['success' => false, 'message' => 'A valid training opportunity, message, and sender are required.'];
        }

        $counts = [];
        foreach (['sms', 'email', 'in_app'] as $channel) {
            $counts[$channel] = ['sent' => 0, 'failed' => 0, 'skipped' => 0];
        }

        $notification = $this->createNotificationService();
        $sms = $sendSms ? $this->createSmsService() : null;
        $email = $sendEmail ? $this->createEmailService() : null;
        $seenRecipients = [];
        $inAppTitle = 'Training Broadcast: ' . $opportunityTitle;
        $externalTitle = 'New Vocational Opportunity: ' . $opportunityTitle;

        foreach ($recipients as $recipient) {
            $profileId = (int) ($recipient['id'] ?? 0);
            $linkedUserId = (int) ($recipient['active_linked_user_id'] ?? 0);
            $dedupeKey = $linkedUserId > 0
                ? 'user:' . $linkedUserId
                : ($profileId > 0 ? 'profile:' . $profileId : null);
            if ($dedupeKey !== null && isset($seenRecipients[$dedupeKey])) {
                continue;
            }
            if ($dedupeKey !== null) {
                $seenRecipients[$dedupeKey] = true;
            }

            $name = trim((string) ($recipient['first_name'] ?? ''));
            $personalMessage = str_replace(
                ['{{name}}', '{{opportunity}}'],
                [$name, $opportunityTitle],
                $message
            );

            if ($sendSms) {
                if (!empty($recipient['phone'])) {
                    $result = $sms->send($recipient['phone'], $personalMessage, $externalTitle);
                    $counts['sms'][!empty($result['success']) ? 'sent' : 'failed']++;
                } else {
                    $counts['sms']['skipped']++;
                }
            }

            if ($sendEmail) {
                if (!empty($recipient['email'])) {
                    $result = $email->send(
                        $recipient['email'],
                        $externalTitle,
                        '<p>' . nl2br(htmlspecialchars($personalMessage, ENT_QUOTES, 'UTF-8')) . '</p>'
                    );
                    $counts['email'][!empty($result['success']) ? 'sent' : 'failed']++;
                } else {
                    $counts['email']['skipped']++;
                }
            }

            if ($linkedUserId > 0) {
                $result = $notification->sendToUser(
                    $linkedUserId,
                    $inAppTitle,
                    $personalMessage,
                    'Opportunity',
                    $senderId
                );
                $counts['in_app'][!empty($result['success']) ? 'sent' : 'failed']++;
            } else {
                $counts['in_app']['skipped']++;
            }
        }

        $sent = 0;
        $failed = 0;
        $summary = [];
        foreach ($counts as $channel => $channelCounts) {
            $sent += $channelCounts['sent'];
            $failed += $channelCounts['failed'];
            if ($channelCounts['sent'] || $channelCounts['failed'] || $channelCounts['skipped']) {
                $summary[] = ucfirst(str_replace('_', '-', $channel)) . ': '
                    . $channelCounts['sent'] . ' sent, '
                    . $channelCounts['failed'] . ' failed, '
                    . $channelCounts['skipped'] . ' skipped';
            }
        }

        return [
            'success' => $sent > 0,
            'message' => $sent > 0
                ? ($failed > 0 ? 'Broadcast partially delivered. ' : 'Broadcast delivered successfully. ')
                    . implode(' | ', $summary)
                : 'No notification delivery succeeded. ' . implode(' | ', $summary),
            'recipients' => count($seenRecipients),
            'channels' => $counts,
        ];
    }
}
