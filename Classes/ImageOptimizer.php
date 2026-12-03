<?php

/**
 * ImageOptimizer
 *
 * Generates and caches resized thumbnails on disk (cache/thumbs/) with ETag / 304
 * HTTP caching, and compresses oversized image uploads when PHP GD is available.
 */
class ImageOptimizer
{
    private const ALLOWED_WIDTHS = [96, 160, 320, 480, 800];

    public static function normalizeWidth(int $requestedWidth): int
    {
        if ($requestedWidth <= 0) {
            return 0;
        }
        foreach (self::ALLOWED_WIDTHS as $preset) {
            if ($requestedWidth <= $preset) {
                return $preset;
            }
        }
        return 800;
    }

    public static function getCacheDir(): string
    {
        $dir = dirname(__DIR__) . '/cache/thumbs';
        if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) {
            self::logThumbnailFallback('Unable to create thumbnail cache directory: ' . $dir);
        }
        return $dir;
    }

    public static function buildCacheKey(string $realPath, int $mtime, int $width): string
    {
        $normalizedPath = str_replace('\\', '/', $realPath);
        return sha1($normalizedPath . '|' . $mtime . '|' . $width);
    }

    public static function detectMime(string $filePath): string
    {
        if (class_exists('finfo')) {
            $finfo = new finfo(FILEINFO_MIME_TYPE);
            $mime = $finfo->file($filePath);
            if (is_string($mime) && $mime !== '') {
                return $mime;
            }
        }

        $ext = strtolower(pathinfo($filePath, PATHINFO_EXTENSION));
        return match ($ext) {
            'jpg', 'jpeg' => 'image/jpeg',
            'png' => 'image/png',
            'gif' => 'image/gif',
            'webp' => 'image/webp',
            'pdf' => 'application/pdf',
            default => 'application/octet-stream',
        };
    }

    /**
     * Serve an image (optionally resized to $requestedWidth) with strong ETag & Cache-Control headers.
     */
    public static function serveImage(
        string $sourcePath,
        int $requestedWidth = 0,
        string $cacheControl = 'private, max-age=86400',
        ?string $downloadFilename = null
    ): void {
        $realPath = realpath($sourcePath) ?: $sourcePath;
        $mime = self::detectMime($realPath);
        $mtime = (int) (@filemtime($realPath) ?: 0);
        $width = self::normalizeWidth($requestedWidth);

        $isResizableImage = in_array($mime, ['image/jpeg', 'image/png', 'image/gif', 'image/webp'], true);
        $fileToServe = $realPath;
        $serveMime = $mime;

        if ($width > 0 && $isResizableImage) {
            $cacheDir = self::getCacheDir();
            $cacheKey = self::buildCacheKey($realPath, $mtime, $width);
            $acceptsWebp = stripos($_SERVER['HTTP_ACCEPT'] ?? '', 'image/webp') !== false;
            $webpPath = $cacheDir . '/' . $cacheKey . '.webp';
            $jpgPath = $cacheDir . '/' . $cacheKey . '.jpg';

            if ($acceptsWebp && is_file($webpPath) && filesize($webpPath) > 0) {
                $fileToServe = $webpPath;
                $serveMime = 'image/webp';
            } elseif (is_file($jpgPath) && filesize($jpgPath) > 0) {
                $fileToServe = $jpgPath;
                $serveMime = 'image/jpeg';
            } elseif (self::hasGd()) {
                $preferWebp = $acceptsWebp && function_exists('imagewebp');
                $targetPath = $preferWebp ? $webpPath : $jpgPath;
                $targetMime = $preferWebp ? 'image/webp' : 'image/jpeg';
                if (!is_writable($cacheDir)) {
                    self::logThumbnailFallback('Thumbnail cache directory is not writable: ' . $cacheDir);
                } elseif (self::generateThumbnail($realPath, $mime, $width, $targetPath, $preferWebp)) {
                    $fileToServe = $targetPath;
                    $serveMime = $targetMime;
                }
            } else {
                self::logThumbnailFallback('GD is unavailable; serving the original image instead of a thumbnail.');
            }
        }

        $serveSize = (int) (@filesize($fileToServe) ?: 0);
        $serveMtime = (int) (@filemtime($fileToServe) ?: $mtime);
        $etag = '"' . sha1($fileToServe . '|' . $serveSize . '|' . $serveMtime) . '"';

        header('Vary: Accept');
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: ' . $cacheControl);
        header('ETag: ' . $etag);

        if (isset($_SERVER['HTTP_IF_NONE_MATCH']) && trim((string) $_SERVER['HTTP_IF_NONE_MATCH']) === $etag) {
            http_response_code(304);
            exit;
        }

        header('Content-Type: ' . $serveMime);
        header('Content-Length: ' . $serveSize);
        if ($downloadFilename !== null) {
            header('Content-Disposition: inline; filename="' . $downloadFilename . '"');
        }

        readfile($fileToServe);
        exit;
    }

    /**
     * Compress and optionally downscale a newly uploaded image in-place.
     */
    public static function compressUploadedImage(string $filePath, int $maxDim = 1280, int $quality = 82): void
    {
        if (!self::hasGd() || !is_file($filePath)) {
            return;
        }

        $mime = self::detectMime($filePath);
        if (!in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) {
            return;
        }

        $info = @getimagesize($filePath);
        if (!$info || empty($info[0]) || empty($info[1])) {
            return;
        }

        [$origW, $origH] = $info;
        $origSize = (int) (@filesize($filePath) ?: 0);

        // Skip tiny images already under bounds
        if ($origW <= $maxDim && $origH <= $maxDim && $origSize <= 220000) {
            return;
        }

        $src = self::loadGdImage($filePath, $mime);
        if (!$src) {
            return;
        }

        if ($mime === 'image/jpeg') {
            $src = self::applyExifOrientation($src, $filePath);
            $origW = imagesx($src);
            $origH = imagesy($src);
        }

        $scale = min(1.0, $maxDim / max($origW, $origH));
        $newW = max(1, (int) round($origW * $scale));
        $newH = max(1, (int) round($origH * $scale));

        $dst = imagecreatetruecolor($newW, $newH);
        if (!$dst) {
            imagedestroy($src);
            return;
        }

        if ($mime === 'image/png' || $mime === 'image/webp') {
            imagealphablending($dst, false);
            imagesavealpha($dst, true);
            $transparent = imagecolorallocatealpha($dst, 255, 255, 255, 127);
            imagefilledrectangle($dst, 0, 0, $newW, $newH, $transparent);
        }

        imagecopyresampled($dst, $src, 0, 0, 0, 0, $newW, $newH, $origW, $origH);
        imagedestroy($src);

        $tmpPath = $filePath . '.opt.tmp';
        $saved = false;
        if ($mime === 'image/jpeg') {
            imageinterlace($dst, true);
            $saved = imagejpeg($dst, $tmpPath, $quality);
        } elseif ($mime === 'image/png') {
            $saved = imagepng($dst, $tmpPath, 7);
        } elseif ($mime === 'image/webp' && function_exists('imagewebp')) {
            $saved = imagewebp($dst, $tmpPath, $quality);
        }
        imagedestroy($dst);

        if ($saved && is_file($tmpPath)) {
            $newSize = filesize($tmpPath);
            if ($newSize > 0 && ($newSize < $origSize || $scale < 1.0)) {
                @rename($tmpPath, $filePath);
            } else {
                @unlink($tmpPath);
            }
        } elseif (is_file($tmpPath)) {
            @unlink($tmpPath);
        }
    }

    private static function hasGd(): bool
    {
        return extension_loaded('gd') && function_exists('imagecreatetruecolor');
    }

    private static function logThumbnailFallback(string $message): void
    {
        static $logged = false;
        if ($logged) {
            return;
        }

        $logged = true;
        error_log($message);
    }

    private static function generateThumbnail(
        string $sourcePath,
        string $mime,
        int $targetWidth,
        string $targetPath,
        bool $asWebp
    ): bool {
        $src = self::loadGdImage($sourcePath, $mime);
        if (!$src) {
            return false;
        }

        if ($mime === 'image/jpeg') {
            $src = self::applyExifOrientation($src, $sourcePath);
        }

        $origW = imagesx($src);
        $origH = imagesy($src);
        if ($origW <= 0 || $origH <= 0) {
            imagedestroy($src);
            return false;
        }

        $newW = min($origW, $targetWidth);
        $newH = max(1, (int) round($origH * ($newW / $origW)));

        $dst = imagecreatetruecolor($newW, $newH);
        if (!$dst) {
            imagedestroy($src);
            return false;
        }

        if (!$asWebp) {
            $white = imagecolorallocate($dst, 255, 255, 255);
            imagefilledrectangle($dst, 0, 0, $newW, $newH, $white);
        } else {
            imagealphablending($dst, false);
            imagesavealpha($dst, true);
            $transparent = imagecolorallocatealpha($dst, 255, 255, 255, 127);
            imagefilledrectangle($dst, 0, 0, $newW, $newH, $transparent);
        }

        imagecopyresampled($dst, $src, 0, 0, 0, 0, $newW, $newH, $origW, $origH);
        imagedestroy($src);

        $tmpPath = $targetPath . '.' . uniqid('', true) . '.tmp';
        $quality = $targetWidth <= 160 ? 78 : 82;
        $ok = $asWebp
            ? (function_exists('imagewebp') && imagewebp($dst, $tmpPath, $quality))
            : (imageinterlace($dst, true) && imagejpeg($dst, $tmpPath, $quality));

        imagedestroy($dst);

        if ($ok && is_file($tmpPath) && filesize($tmpPath) > 0) {
            @rename($tmpPath, $targetPath);
            return is_file($targetPath);
        }

        if (is_file($tmpPath)) {
            @unlink($tmpPath);
        }
        return false;
    }

    private static function loadGdImage(string $path, string $mime)
    {
        return match ($mime) {
            'image/jpeg' => @imagecreatefromjpeg($path),
            'image/png' => @imagecreatefrompng($path),
            'image/gif' => @imagecreatefromgif($path),
            'image/webp' => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($path) : false,
            default => false,
        };
    }

    private static function applyExifOrientation($img, string $path)
    {
        if (!function_exists('exif_read_data')) {
            return $img;
        }
        $exif = @exif_read_data($path);
        $orientation = (int) ($exif['Orientation'] ?? 1);
        return match ($orientation) {
            3 => imagerotate($img, 180, 0) ?: $img,
            6 => imagerotate($img, -90, 0) ?: $img,
            8 => imagerotate($img, 90, 0) ?: $img,
            default => $img,
        };
    }
}
