<?php

require_once __DIR__ . '/Notification.php';
require_once __DIR__ . '/EmailService.php';
require_once __DIR__ . '/SmsService.php';
require_once __DIR__ . '/AttachmentService.php';

class EmploymentNotificationDeliveryService
{
    private Database $db;

    public function __construct(Database $database)
    {
        $this->db = $database;
    }

    protected function createNotificationService(): Notification
    {
        return new Notification($this->db);
    }

    protected function createEmailService(): EmailService
    {
        return new EmailService($this->db);
    }

    protected function createSmsService(): SmsService
    {
        return new SmsService($this->db);
    }

    protected function createAttachmentService(): AttachmentService
    {
        return new AttachmentService($this->db);
    }

    public function send(
        array $recipients,
        string $title,
        string $message,
        array $channels,
        int $senderId,
        array $attachments = [],
        string $attachmentDownloadBaseUrl = ''
    ): array {
        $counts = [];
        foreach (['sms', 'email', 'in_app'] as $channel) {
            $counts[$channel] = ['sent' => 0, 'failed' => 0, 'skipped' => 0];
        }

        $errors = [];
        $recordFailure = static function (string $channel, string $message) use (&$errors): void {
            $message = trim($message);
            if ($message !== '') {
                $errors[] = $channel . ': ' . $message;
            }
        };

        $sms = null;
        if (!empty($channels['sms'])) {
            try {
                $sms = $this->createSmsService();
            } catch (Throwable $exception) {
                error_log('Unable to initialize SMS delivery for an employment notification: ' . $exception);
                $recordFailure('SMS', 'The SMS service could not be initialized.');
            }
        }

        $email = null;
        if (!empty($channels['email'])) {
            try {
                $email = $this->createEmailService();
            } catch (Throwable $exception) {
                error_log('Unable to initialize email delivery for an employment notification: ' . $exception);
                $recordFailure('Email', 'The email service could not be initialized.');
            }
        }

        $notification = null;
        if (!empty($channels['in_app'])) {
            try {
                $notification = $this->createNotificationService();
            } catch (Throwable $exception) {
                error_log('Unable to initialize in-app delivery for an employment notification: ' . $exception);
                $recordFailure('In-app', 'The in-app service could not be initialized.');
            }
        }

        $attachmentService = null;
        if ($attachments) {
            try {
                $attachmentService = $this->createAttachmentService();
            } catch (Throwable $exception) {
                error_log('Unable to initialize attachment delivery for an employment notification: ' . $exception);
                $recordFailure('In-app attachment', 'Attachments could not be added to in-app notifications.');
            }
        }

        $emailAttachments = array_map(static fn(array $attachment): array => [
            'name' => $attachment['original_name'],
            'path' => $attachment['path'],
        ], $attachments);
        $recipientCount = 0;

        foreach ($recipients as $recipient) {
            $recipientDelivered = false;

            if (!empty($channels['sms'])) {
                if (empty($recipient['phone'])) {
                    $counts['sms']['skipped']++;
                } elseif (!($sms instanceof SmsService)) {
                    $counts['sms']['failed']++;
                } else {
                    $smsMessage = $message;
                    if ($attachments) {
                        $links = [];
                        $recipientUserId = (int) ($recipient['active_linked_user_id'] ?? 0);
                        if ($attachmentService instanceof AttachmentService) {
                            try {
                                $recipientCopies = $attachmentService->copyForEntity(
                                    $attachments,
                                    'notification',
                                    $recipientUserId > 0 ? $recipientUserId : $senderId,
                                    $senderId,
                                    $recipientUserId > 0 ? $recipientUserId : null,
                                    true
                                );
                                foreach ($recipientCopies as $attachment) {
                                    $links[] = $attachment['original_name'] . ': '
                                        . $attachmentDownloadBaseUrl . (int) $attachment['id']
                                        . '&token=' . rawurlencode($attachment['share_token']);
                                }
                            } catch (Throwable $exception) {
                                $recordFailure('SMS attachment', 'One or more attachment links could not be created.');
                                error_log('Unable to create recipient SMS attachment links: ' . $exception);
                            }
                        }
                        if ($links) {
                            $smsMessage .= "\n\nAttachment download links:\n" . implode("\n", $links);
                        }
                    }

                    try {
                        $result = $sms->send($recipient['phone'], $smsMessage, $title);
                        if (!empty($result['success'])) {
                            $counts['sms']['sent']++;
                            $recipientDelivered = true;
                        } else {
                            $counts['sms']['failed']++;
                            $recordFailure('SMS', (string) ($result['message'] ?? 'SMS delivery failed.'));
                        }
                    } catch (Throwable $exception) {
                        $counts['sms']['failed']++;
                        $recordFailure('SMS', 'Delivery failed. Check the server log for details.');
                        error_log('Employment notification SMS delivery failed: ' . $exception);
                    }
                }
            }

            if (!empty($channels['email'])) {
                if (empty($recipient['email'])) {
                    $counts['email']['skipped']++;
                } elseif (!($email instanceof EmailService)) {
                    $counts['email']['failed']++;
                } else {
                    try {
                        $emailBody = '<p>' . nl2br(htmlspecialchars($message, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')) . '</p>';
                        $result = $email->send($recipient['email'], $title, $emailBody, $emailAttachments);
                        if (!empty($result['success'])) {
                            $counts['email']['sent']++;
                            $recipientDelivered = true;
                        } else {
                            $counts['email']['failed']++;
                            $recordFailure('Email', (string) ($result['message'] ?? 'Email delivery failed.'));
                        }
                    } catch (Throwable $exception) {
                        $counts['email']['failed']++;
                        $recordFailure('Email', 'Delivery failed. Check the server log for details.');
                        error_log('Employment notification email delivery failed: ' . $exception);
                    }
                }
            }

            if (!empty($channels['in_app'])) {
                $userId = (int) ($recipient['active_linked_user_id'] ?? 0);
                if ($userId < 1) {
                    $counts['in_app']['skipped']++;
                } elseif (!($notification instanceof Notification)) {
                    $counts['in_app']['failed']++;
                } else {
                    try {
                        $result = $notification->sendToUser(
                            $userId,
                            $title,
                            $message,
                            'Match',
                            $senderId
                        );
                        if (empty($result['success'])) {
                            $counts['in_app']['failed']++;
                            $recordFailure('In-app', (string) ($result['message'] ?? 'In-app delivery failed.'));
                        } else {
                            $counts['in_app']['sent']++;
                            $recipientDelivered = true;
                            if ($attachments && $attachmentService instanceof AttachmentService) {
                                try {
                                    $attachmentService->copyForEntity(
                                        $attachments,
                                        'notification',
                                        (int) $result['id'],
                                        $senderId,
                                        $userId
                                    );
                                } catch (Throwable $exception) {
                                    $recordFailure('In-app attachment', 'One or more files could not be attached.');
                                    error_log('Unable to attach files to an employment notification: ' . $exception);
                                }
                            }
                        }
                    } catch (Throwable $exception) {
                        $counts['in_app']['failed']++;
                        $recordFailure('In-app', 'Delivery failed. Check the server log for details.');
                        error_log('Employment in-app notification delivery failed: ' . $exception);
                    }
                }
            }

            if ($recipientDelivered) {
                $recipientCount++;
            }
        }

        return [
            'success' => $recipientCount > 0,
            'recipients_delivered' => $recipientCount,
            'channels' => $counts,
            'errors' => array_slice(array_values(array_unique($errors)), 0, 5),
        ];
    }
}
