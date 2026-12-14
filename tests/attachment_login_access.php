<?php
require_once __DIR__ . '/../Classes/Database.php';
require_once __DIR__ . '/../Classes/AttachmentService.php';
require_once __DIR__ . '/../includes/access_control.php';

class AttachmentLoginAccessTestDatabase extends Database
{
    public array $executed = [];
    public bool $failAttachmentInsert = false;

    public function __construct()
    {
    }

    public function execute(string $query, array $params = [], string $types = ''): int
    {
        $this->executed[] = [$query, $params, $types];
        if ($this->failAttachmentInsert && str_contains($query, 'INSERT INTO attachments')) {
            throw new RuntimeException('Simulated attachment insert failure.');
        }
        return 1;
    }

    public function lastInsertId()
    {
        return 91;
    }
}

function assertAttachmentLoginAccess(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$_SESSION = [];
assertAttachmentLoginAccess(
    !hasPendingAttachmentDownload() && getPendingAttachmentDownloadUrl() === null,
    'No return URL should be available when there is no pending attachment.'
);

$_SESSION['pending_attachment_download_id'] = '57';
$_SESSION['role'] = 'youth';
assertAttachmentLoginAccess(
    hasPendingAttachmentDownload()
        && getPendingAttachmentDownloadUrl() === '../api/download_attachment.php?id=57',
    'A youth login should return only to the pending attachment download route.'
);

$_SESSION['role'] = 'employer';
assertAttachmentLoginAccess(
    getPendingAttachmentDownloadUrl() === null,
    'The attachment return flow must not redirect a non-youth session through youth login.'
);

$_SESSION['role'] = 'youth';
$_SESSION['pending_attachment_download_id'] = '57&next=https://example.com';
assertAttachmentLoginAccess(
    !hasPendingAttachmentDownload() && getPendingAttachmentDownloadUrl() === null,
    'The pending attachment ID must reject values that could alter the local return URL.'
);

assertAttachmentLoginAccess(
    AttachmentService::getRecipientUserId(['recipient_user_id' => 12]) === 12,
    'The SMS attachment should retain its explicitly assigned recipient.'
);
assertAttachmentLoginAccess(
    AttachmentService::isRecipient(['recipient_user_id' => 12], 12)
        && !AttachmentService::isRecipient(['recipient_user_id' => 12], 13)
        && !AttachmentService::isRecipient(['recipient_user_id' => null], 12),
    'A mismatched recipient or an attachment without explicit ownership must not be mistaken for a recipient-scoped copy.'
);
$shareToken = str_repeat('a', 64);
assertAttachmentLoginAccess(
    AttachmentService::hasValidShareToken(['share_token' => hash('sha256', $shareToken)], $shareToken)
        && !AttachmentService::hasValidShareToken(['share_token' => hash('sha256', $shareToken)], str_repeat('b', 64))
        && !AttachmentService::hasValidShareToken(['share_token' => hash('sha256', $shareToken)], ['invalid']),
    'Only the exact unguessable share token should grant anonymous attachment access.'
);

$testUploadRoot = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'osy-attachment-test-' . bin2hex(random_bytes(8));
$testUploadDir = $testUploadRoot . DIRECTORY_SEPARATOR . 'attachments';
if (!mkdir($testUploadDir, 0700, true)) {
    throw new RuntimeException('Unable to create the temporary attachment test directory.');
}
putenv('UPLOAD_STORAGE=local');
putenv('UPLOADS_LOCAL_ROOT=' . $testUploadRoot);

try {
    $sourcePath = $testUploadDir . DIRECTORY_SEPARATOR . 'source.txt';
    file_put_contents($sourcePath, 'test attachment');

    $database = new AttachmentLoginAccessTestDatabase();
    $serviceReflection = new ReflectionClass(AttachmentService::class);
    $attachmentService = $serviceReflection->newInstanceWithoutConstructor();
    $serviceDatabase = $serviceReflection->getProperty('db');
    $serviceDatabase->setAccessible(true);
    $serviceDatabase->setValue($attachmentService, $database);

    $unsupportedUpload = $attachmentService->storeUploadedFiles([], 'message', 12, 4);
    assertAttachmentLoginAccess(
        empty($unsupportedUpload['success']) && str_contains($unsupportedUpload['message'], 'only supported for notifications'),
        'The attachment service must reject unsupported message attachments.'
    );

    $unsupportedCopyRejected = false;
    try {
        $attachmentService->copyForEntity([], 'message', 12, 4);
    } catch (InvalidArgumentException $exception) {
        $unsupportedCopyRejected = str_contains($exception->getMessage(), 'only supported for notifications');
    }
    assertAttachmentLoginAccess(
        $unsupportedCopyRejected,
        'The attachment service must reject copying attachments for unsupported entities.'
    );

    $filesBeforeFailedCopy = array_values(array_diff(scandir($testUploadDir) ?: [], ['.', '..']));
    $database->failAttachmentInsert = true;
    $copyFailureRaised = false;
    try {
        $attachmentService->copyForEntity(
            [[
                'stored_name' => 'source.txt',
                'original_name' => 'notice.txt',
                'mime_type' => 'text/plain',
                'file_size' => strlen('test attachment'),
            ]],
            'notification',
            12,
            4,
            12
        );
    } catch (RuntimeException $exception) {
        $copyFailureRaised = str_contains($exception->getMessage(), 'Simulated attachment insert failure');
    }
    $database->failAttachmentInsert = false;
    $filesAfterFailedCopy = array_values(array_diff(scandir($testUploadDir) ?: [], ['.', '..']));
    sort($filesBeforeFailedCopy);
    sort($filesAfterFailedCopy);
    assertAttachmentLoginAccess(
        $copyFailureRaised && $filesBeforeFailedCopy === $filesAfterFailedCopy,
        'A copied file must be removed when its attachment database insert fails.'
    );

    $copies = $attachmentService->copyForEntity(
        [[
            'stored_name' => 'source.txt',
            'original_name' => 'notice.txt',
            'mime_type' => 'text/plain',
            'file_size' => strlen('test attachment'),
        ]],
        'notification',
        12,
        4,
        12,
        true
    );
    $insert = $database->executed[array_key_last($database->executed)] ?? null;
    assertAttachmentLoginAccess(
        count($copies) === 1
            && is_array($insert)
            && str_contains($insert[0], 'recipient_user_id')
            && ($insert[1][7] ?? null) === 12,
        'Copied SMS attachments must persist their intended recipient separately from the notification entity ID.'
    );
    assertAttachmentLoginAccess(
        str_contains($insert[0], 'share_token')
            && strlen((string) ($copies[0]['share_token'] ?? '')) === 64
            && ($insert[1][8] ?? null) === hash('sha256', $copies[0]['share_token']),
        'SMS attachments should return a one-time generated bearer token and persist only its hash.'
    );
} finally {
    foreach (scandir($testUploadDir) ?: [] as $testFile) {
        if ($testFile !== '.' && $testFile !== '..') {
            unlink($testUploadDir . DIRECTORY_SEPARATOR . $testFile);
        }
    }
    rmdir($testUploadDir);
    rmdir($testUploadRoot);
    putenv('UPLOAD_STORAGE');
    putenv('UPLOADS_LOCAL_ROOT');
}

echo "Attachment login and recipient access checks passed.\n";
