<?php

final class UploadStorage
{
    private const UPLOAD_PREFIX = 'uploads/';
    private const LOCAL_CACHE_TTL = 21600;

    private static ?\Aws\S3\S3Client $s3Client = null;
    private static ?string $bucket = null;
    private static int $lastCacheCleanup = 0;

    public static function isR2Enabled(): bool
    {
        $storage = strtolower(trim((string) (getenv('UPLOAD_STORAGE') ?: 'local')));
        if ($storage === 'local') {
            return false;
        }
        if ($storage === 'r2') {
            return true;
        }

        throw new RuntimeException('UPLOAD_STORAGE must be either "local" or "r2".');
    }

    public static function isProfileImageKey(string $key): bool
    {
        try {
            return strpos(self::normalizeKey($key), self::UPLOAD_PREFIX . 'profiles/') === 0;
        } catch (InvalidArgumentException $exception) {
            return false;
        }
    }

    public static function storeFile(string $sourcePath, string $key, string $contentType): void
    {
        if (!is_file($sourcePath) || !is_readable($sourcePath)) {
            throw new RuntimeException('The upload source file is unavailable.');
        }

        $key = self::normalizeKey($key);
        if (self::isR2Enabled()) {
            self::client()->putObject([
                'Bucket' => self::bucket(),
                'Key' => $key,
                'SourceFile' => $sourcePath,
                'ContentType' => $contentType,
            ]);
            return;
        }

        $destination = self::localPath($key);
        $directory = dirname($destination);
        $uploadsRoot = self::getUploadRoot();
        if (!is_dir($uploadsRoot) && !mkdir($uploadsRoot, 0700, true) && !is_dir($uploadsRoot)) {
            throw new RuntimeException('Unable to prepare the local uploads directory.');
        }
        if (!is_dir($directory) && !mkdir($directory, 0700, true) && !is_dir($directory)) {
            throw new RuntimeException('Unable to prepare the local upload directory.');
        }
        $resolvedRoot = realpath($uploadsRoot);
        $resolvedDirectory = realpath($directory);
        $rootPrefix = $resolvedRoot === false
            ? ''
            : rtrim($resolvedRoot, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
        if (
            $resolvedRoot === false
            || $resolvedDirectory === false
            || stripos($resolvedDirectory . DIRECTORY_SEPARATOR, $rootPrefix) !== 0
        ) {
            throw new RuntimeException('The local upload directory is outside the configured uploads root.');
        }
        if (!copy($sourcePath, $destination)) {
            if (is_file($destination) && !unlink($destination)) {
                error_log('Unable to remove a partial local upload after a copy failure.');
            }
            throw new RuntimeException('Unable to save the uploaded file locally.');
        }
        @chmod($destination, 0600);
    }

    public static function getLocalPath(string $key): ?string
    {
        $key = self::normalizeKey($key);
        if (!self::isR2Enabled()) {
            $path = self::localPath($key);
            return is_file($path) ? self::validatedLocalPath($path) : null;
        }

        $cachePath = self::cachePath($key);
        if (is_link($cachePath)) {
            throw new RuntimeException('The temporary object cache contains an invalid link.');
        }
        self::pruneCache(dirname($cachePath));
        if (is_file($cachePath) && time() - (int) filemtime($cachePath) < self::LOCAL_CACHE_TTL) {
            return $cachePath;
        }
        if (is_file($cachePath) && !unlink($cachePath)) {
            throw new RuntimeException('Unable to refresh the temporary object cache.');
        }

        $cacheDirectory = dirname($cachePath);
        if (!is_dir($cacheDirectory) && !mkdir($cacheDirectory, 0700, true) && !is_dir($cacheDirectory)) {
            throw new RuntimeException('Unable to prepare the temporary object cache.');
        }

        $temporaryPath = tempnam($cacheDirectory, 'r2-');
        if ($temporaryPath === false) {
            throw new RuntimeException('Unable to create a temporary object file.');
        }

        try {
            self::client()->getObject([
                'Bucket' => self::bucket(),
                'Key' => $key,
                'SaveAs' => $temporaryPath,
            ]);
            @chmod($temporaryPath, 0600);
            if (!rename($temporaryPath, $cachePath)) {
                throw new RuntimeException('Unable to cache the downloaded object.');
            }
            return $cachePath;
        } catch (\Aws\S3\Exception\S3Exception $exception) {
            if (is_file($temporaryPath)) {
                unlink($temporaryPath);
            }
            if (!self::isNotFound($exception)) {
                throw $exception;
            }

            $legacyPath = self::localPath($key);
            return is_file($legacyPath) ? self::validatedLocalPath($legacyPath) : null;
        } catch (Throwable $exception) {
            if (is_file($temporaryPath)) {
                unlink($temporaryPath);
            }
            throw $exception;
        }
    }

    public static function delete(string $key): bool
    {
        $key = self::normalizeKey($key);
        if (self::isR2Enabled()) {
            self::client()->deleteObject([
                'Bucket' => self::bucket(),
                'Key' => $key,
            ]);

            $cachePath = self::cachePath($key);
            if (is_file($cachePath) && !unlink($cachePath)) {
                throw new RuntimeException('The object was deleted, but its local cache could not be removed.');
            }
        }

        $localPath = self::localPath($key);
        if (!is_file($localPath)) {
            return true;
        }

        $validatedPath = self::validatedLocalPath($localPath);
        return unlink($validatedPath);
    }

    public static function getUploadRoot(): string
    {
        $configuredRoot = getenv('UPLOADS_LOCAL_ROOT');
        return $configuredRoot !== false && trim($configuredRoot) !== ''
            ? rtrim($configuredRoot, DIRECTORY_SEPARATOR)
            : dirname(__DIR__) . DIRECTORY_SEPARATOR . 'uploads';
    }

    private static function normalizeKey(string $key): string
    {
        $key = str_replace('\\', '/', trim($key));
        $key = ltrim($key, '/');
        $segments = explode('/', $key);
        if (
            strpos($key, self::UPLOAD_PREFIX) !== 0
            || strpos($key, "\0") !== false
            || count($segments) < 2
            || in_array('', $segments, true)
            || in_array('.', $segments, true)
            || in_array('..', $segments, true)
        ) {
            throw new InvalidArgumentException('Upload keys must remain inside the uploads directory.');
        }

        return $key;
    }

    private static function localPath(string $key): string
    {
        $relativePath = substr($key, strlen(self::UPLOAD_PREFIX));
        return self::getUploadRoot() . DIRECTORY_SEPARATOR
            . str_replace('/', DIRECTORY_SEPARATOR, $relativePath);
    }

    private static function validatedLocalPath(string $path): string
    {
        $resolvedPath = realpath($path);
        $resolvedRoot = realpath(self::getUploadRoot());
        if ($resolvedPath === false || $resolvedRoot === false) {
            throw new RuntimeException('The local upload path could not be verified.');
        }

        $rootPrefix = rtrim($resolvedRoot, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
        if (stripos($resolvedPath, $rootPrefix) !== 0 || !is_file($resolvedPath)) {
            throw new RuntimeException('The local upload path is outside the uploads directory.');
        }

        return $resolvedPath;
    }

    private static function cachePath(string $key): string
    {
        return rtrim(sys_get_temp_dir(), DIRECTORY_SEPARATOR)
            . DIRECTORY_SEPARATOR . 'osy-r2-cache'
            . DIRECTORY_SEPARATOR . hash('sha256', $key);
    }

    private static function pruneCache(string $cacheDirectory): void
    {
        if (time() - self::$lastCacheCleanup < 3600 || !is_dir($cacheDirectory)) {
            return;
        }
        self::$lastCacheCleanup = time();

        foreach (new FilesystemIterator($cacheDirectory, FilesystemIterator::SKIP_DOTS) as $entry) {
            if ($entry->getMTime() < time() - self::LOCAL_CACHE_TTL && !unlink($entry->getPathname())) {
                error_log('Unable to remove an expired temporary R2 object cache file.');
            }
        }
    }

    private static function client(): \Aws\S3\S3Client
    {
        if (self::$s3Client !== null) {
            return self::$s3Client;
        }

        $configuredVendorDirectory = getenv('COMPOSER_VENDOR_DIR');
        $vendorDirectory = $configuredVendorDirectory !== false && trim($configuredVendorDirectory) !== ''
            ? rtrim($configuredVendorDirectory, '/\\')
            : dirname(__DIR__) . DIRECTORY_SEPARATOR . 'vendor';
        $autoloadPath = $vendorDirectory . DIRECTORY_SEPARATOR . 'autoload.php';
        if (is_file($autoloadPath)) {
            require_once $autoloadPath;
        }
        if (!class_exists(\Aws\S3\S3Client::class)) {
            throw new RuntimeException('The AWS SDK is required for Cloudflare R2 storage.');
        }

        $accountId = trim((string) getenv('R2_ACCOUNT_ID'));
        $accessKey = trim((string) getenv('R2_ACCESS_KEY_ID'));
        $secretKey = trim((string) getenv('R2_SECRET_ACCESS_KEY'));
        $bucket = trim((string) getenv('R2_BUCKET'));
        if ($accountId === '' || $accessKey === '' || $secretKey === '' || $bucket === '') {
            throw new RuntimeException('R2 storage is enabled but one or more R2 environment variables are missing.');
        }

        self::$bucket = $bucket;
        self::$s3Client = new \Aws\S3\S3Client([
            'version' => 'latest',
            'region' => 'auto',
            'endpoint' => 'https://' . $accountId . '.r2.cloudflarestorage.com',
            'use_path_style_endpoint' => true,
            'credentials' => [
                'key' => $accessKey,
                'secret' => $secretKey,
            ],
        ]);

        return self::$s3Client;
    }

    private static function bucket(): string
    {
        if (self::$bucket === null) {
            self::client();
        }
        return (string) self::$bucket;
    }

    private static function isNotFound(\Aws\S3\Exception\S3Exception $exception): bool
    {
        return in_array($exception->getAwsErrorCode(), ['NoSuchKey', 'NotFound'], true)
            || $exception->getStatusCode() === 404;
    }
}
