<?php

require_once __DIR__ . '/UploadStorage.php';
require_once __DIR__ . '/ImageOptimizer.php';

final class ProviderDocumentStorage
{
    private const MIME_EXTENSIONS = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'application/pdf' => 'pdf',
    ];

    public static function store(string $sourcePath, string $mime): string
    {
        if (!isset(self::MIME_EXTENSIONS[$mime])) {
            throw new InvalidArgumentException('Unsupported provider document type.');
        }

        if ($mime !== 'application/pdf') {
            ImageOptimizer::compressUploadedImage($sourcePath, 1400, 82);
        }

        $filename = 'provider_doc_' . time() . '_' . bin2hex(random_bytes(8)) . '.' . self::MIME_EXTENSIONS[$mime];
        $key = 'uploads/providers/' . $filename;
        UploadStorage::storeFile($sourcePath, $key, $mime);

        return '/' . $key;
    }
}
