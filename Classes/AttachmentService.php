<?php
require_once __DIR__ . '/UploadStorage.php';

class AttachmentService
{
    private Database $db;

    public const MAX_FILE_SIZE = 10485760;
    public const MAX_FILES = 3;

    public function __construct(Database $database)
    {
        $this->db = $database;
    }

    private function deleteStoredAttachment(string $storageKey): bool
    {
        try {
            return UploadStorage::delete($storageKey);
        } catch (Throwable $exception) {
            error_log('Unable to delete stored attachment: ' . $exception->getMessage());
            return false;
        }
    }

    public function validateAndStore(array $file, string $entityType, int $entityId, int $uploadedBy): array
    {
        if ($entityType !== 'notification') {
            return ['success' => false, 'message' => 'Attachments are only supported for notifications.'];
        }

        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            return ['success' => false, 'message' => $this->uploadErrorMessage((int) $file['error'])];
        }

        $size = (int) ($file['size'] ?? 0);
        if ($size <= 0 || $size > self::MAX_FILE_SIZE) {
            return ['success' => false, 'message' => 'Each attachment must be no larger than 10 MB.'];
        }

        $originalName = basename((string) ($file['name'] ?? 'attachment'));
        $extension = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
        $allowedMime = [
            'application/pdf',
            'application/msword',
            'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'application/vnd.ms-excel',
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'application/vnd.ms-powerpoint',
            'application/vnd.openxmlformats-officedocument.presentationml.presentation',
            'text/plain',
            'image/jpeg',
            'image/png',
        ];
        $allowedExtensions = ['pdf', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 'txt', 'jpg', 'jpeg', 'png'];
        $mime = (string) (mime_content_type((string) $file['tmp_name']) ?: 'application/octet-stream');

        if (!in_array($extension, $allowedExtensions, true) || !in_array($mime, $allowedMime, true)) {
            return ['success' => false, 'message' => 'Unsupported attachment type. Allowed types: PDF, DOC, XLS, PPT, TXT, JPG, and PNG.'];
        }

        $storedName = bin2hex(random_bytes(16)) . ($extension !== '' ? '.' . $extension : '');
        $storageKey = 'uploads/attachments/' . $storedName;
        try {
            UploadStorage::storeFile((string) $file['tmp_name'], $storageKey, $mime);
            $target = UploadStorage::getLocalPath($storageKey);
            if ($target === null) {
                throw new RuntimeException('The stored attachment could not be verified.');
            }
        } catch (Throwable $exception) {
            if (!$this->deleteStoredAttachment($storageKey)) {
                error_log('Stored attachment could not be cleaned up after verification failed.');
            }
            error_log('Unable to store attachment: ' . $exception->getMessage());
            return ['success' => false, 'message' => 'Unable to save the attachment.'];
        }

        try {
            $this->db->execute(
                "INSERT INTO attachments
                 (entity_type, entity_id, original_name, stored_name, mime_type, file_size, uploaded_by, created_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, NOW())",
                [$entityType, $entityId, $originalName, $storedName, $mime, $size, $uploadedBy],
                'sisssii'
            );
            $id = (int) $this->db->lastInsertId();
            return [
                'success' => true,
                'id' => $id,
                'original_name' => $originalName,
                'stored_name' => $storedName,
                'path' => $target,
                'mime_type' => $mime,
                'file_size' => $size,
            ];
        } catch (Throwable $e) {
            if (!$this->deleteStoredAttachment($storageKey)) {
                error_log('Stored attachment could not be cleaned up after its database insert failed.');
            }
            error_log('Unable to record attachment: ' . $e->getMessage());
            return ['success' => false, 'message' => 'Unable to record the attachment: ' . $e->getMessage()];
        }
    }

    public function storeUploadedFiles(array $files, string $entityType, int $entityId, int $uploadedBy): array
    {
        if ($entityType !== 'notification') {
            return ['success' => false, 'message' => 'Attachments are only supported for notifications.', 'attachments' => []];
        }

        $normalized = [];
        if (isset($files['name']) && is_string($files['name'])) {
            $normalized[] = [
                'name' => $files['name'],
                'type' => $files['type'] ?? '',
                'tmp_name' => $files['tmp_name'] ?? '',
                'error' => $files['error'] ?? UPLOAD_ERR_NO_FILE,
                'size' => $files['size'] ?? 0,
            ];
        } elseif (isset($files['name']) && is_array($files['name'])) {
            $count = count($files['name']);
            for ($i = 0; $i < $count; $i++) {
                $normalized[] = [
                    'name' => $files['name'][$i] ?? '',
                    'type' => $files['type'][$i] ?? '',
                    'tmp_name' => $files['tmp_name'][$i] ?? '',
                    'error' => $files['error'][$i] ?? UPLOAD_ERR_NO_FILE,
                    'size' => $files['size'][$i] ?? 0,
                ];
            }
        }

        if (count($normalized) > self::MAX_FILES) {
            return ['success' => false, 'message' => 'You can attach up to 3 files per notification.', 'attachments' => []];
        }

        $stored = [];
        foreach ($normalized as $file) {
            if (($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
                continue;
            }
            $result = $this->validateAndStore($file, $entityType, $entityId, $uploadedBy);
            if (!$result['success']) {
                foreach ($stored as $attachment) {
                    if (!$this->deleteStoredAttachment('uploads/attachments/' . $attachment['stored_name'])) {
                        error_log('Unable to clean up an attachment after a later attachment failed.');
                    }
                    try {
                        $this->db->execute('DELETE FROM attachments WHERE id = ?', [$attachment['id']], 'i');
                    } catch (Throwable $exception) {
                        error_log('Unable to remove attachment metadata after a later attachment failed: ' . $exception->getMessage());
                    }
                }
                return ['success' => false, 'message' => $result['message'], 'attachments' => []];
            }
            $stored[] = $result;
        }
        return ['success' => true, 'attachments' => $stored];
    }

    public function copyForEntity(
        array $sourceAttachments,
        string $entityType,
        int $entityId,
        int $uploadedBy,
        ?int $recipientUserId = null,
        bool $createPublicLink = false
    ): array {
        if ($entityType !== 'notification') {
            throw new InvalidArgumentException('Attachments are only supported for notifications.');
        }

        $copies = [];
        foreach ($sourceAttachments as $source) {
            $sourceName = basename((string) ($source['stored_name'] ?? ''));
            if ($sourceName === '') {
                continue;
            }
            $sourceKey = 'uploads/attachments/' . $sourceName;
            $sourcePath = UploadStorage::getLocalPath($sourceKey);
            if ($sourcePath === null) {
                continue;
            }
            $storedName = bin2hex(random_bytes(16)) . '.' . strtolower(pathinfo((string) $source['original_name'], PATHINFO_EXTENSION));
            $shareToken = $createPublicLink ? bin2hex(random_bytes(32)) : null;
            $targetKey = 'uploads/attachments/' . $storedName;
            $storageAttempted = false;
            try {
                $storageAttempted = true;
                UploadStorage::storeFile($sourcePath, $targetKey, (string) $source['mime_type']);
                $target = UploadStorage::getLocalPath($targetKey);
                if ($target === null) {
                    throw new RuntimeException('The copied attachment could not be verified.');
                }
                $this->db->execute(
                    "INSERT INTO attachments
                     (entity_type, entity_id, original_name, stored_name, mime_type, file_size, uploaded_by, recipient_user_id, share_token, created_at)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())",
                    [
                        $entityType,
                        $entityId,
                        $source['original_name'],
                        $storedName,
                        $source['mime_type'],
                        (int) $source['file_size'],
                        $uploadedBy,
                        $recipientUserId,
                        $shareToken !== null ? hash('sha256', $shareToken) : null,
                    ],
                    'sisssiiis'
                );
            } catch (Throwable $exception) {
                if ($storageAttempted && !$this->deleteStoredAttachment($targetKey)) {
                    error_log('Copied attachment could not be cleaned up after copy failed.');
                }
                throw $exception;
            }
            $copy = [
                'id' => (int) $this->db->lastInsertId(),
                'original_name' => $source['original_name'],
                'stored_name' => $storedName,
                'mime_type' => $source['mime_type'],
                'file_size' => (int) $source['file_size'],
                'path' => $target,
            ];
            if ($shareToken !== null) {
                $copy['share_token'] = $shareToken;
            }
            $copies[] = $copy;
        }
        return $copies;
    }

    public static function hasValidShareToken(array $attachment, mixed $token): bool
    {
        $storedHash = (string) ($attachment['share_token'] ?? '');
        return is_string($token)
            && preg_match('/\A[a-f0-9]{64}\z/i', $token) === 1
            && $storedHash !== ''
            && hash_equals($storedHash, hash('sha256', $token));
    }

    public static function getRecipientUserId(array $attachment): ?int
    {
        $recipientUserId = filter_var($attachment['recipient_user_id'] ?? null, FILTER_VALIDATE_INT);
        return $recipientUserId !== false && $recipientUserId > 0 ? $recipientUserId : null;
    }

    public static function isRecipient(array $attachment, int $userId): bool
    {
        $recipientUserId = self::getRecipientUserId($attachment);
        return $recipientUserId !== null && $recipientUserId === $userId;
    }

    public function getAttachments(string $entityType, int $entityId): array
    {
        return $this->db->fetchAll(
            'SELECT id, original_name, stored_name, mime_type, file_size, created_at
             FROM attachments WHERE entity_type = ? AND entity_id = ? ORDER BY id ASC',
            [$entityType, $entityId],
            'si'
        ) ?: [];
    }

    public function getById(int $id): ?array
    {
        $attachment = $this->db->fetchOne(
            'SELECT * FROM attachments WHERE id = ? LIMIT 1',
            [$id],
            'i'
        );
        if (!$attachment) {
            return null;
        }
        return $attachment;
    }

    public function getLocalPath(array $attachment): ?string
    {
        $storedName = basename((string) ($attachment['stored_name'] ?? ''));
        if ($storedName === '') {
            return null;
        }

        return UploadStorage::getLocalPath('uploads/attachments/' . $storedName);
    }

    private function uploadErrorMessage(int $error): string
    {
        return match ($error) {
            UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'Each attachment must be no larger than 10 MB. The server rejected the oversized file before processing it.',
            UPLOAD_ERR_PARTIAL => 'The attachment upload was interrupted.',
            UPLOAD_ERR_NO_FILE => 'No attachment was selected.',
            default => 'Unable to upload the attachment.',
        };
    }
}
