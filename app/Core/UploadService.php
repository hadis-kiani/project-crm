<?php
namespace App\Core;

/**
 * Secure image upload for animals: extension whitelist + real MIME check
 * (getimagesize) + size cap from settings + random filename + optional GD resize.
 * Script execution inside uploads/ is denied by uploads/.htaccess.
 */
class UploadService
{
    private const ALLOWED = ['jpg', 'jpeg', 'png', 'webp'];
    private const MIME_MAP = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];

    /** Handle a $_FILES entry. Returns relative path (e.g. animals/2026/01/x.jpg) or null when no file chosen. */
    public static function handle(array $file, string $subdir = 'animals'): ?string
    {
        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE || empty($file['tmp_name'] ?? '')) {
            return null;
        }
        if (($file['error'] ?? 0) !== UPLOAD_ERR_OK) {
            throw new DomainException('خطا در آپلود فایل. دوباره تلاش کنید.');
        }
        return self::storeFromPath(
            (string)$file['tmp_name'],
            (string)($file['name'] ?? ''),
            (int)($file['size'] ?? 0),
            $subdir,
            is_uploaded_file((string)$file['tmp_name'])
        );
    }

    public static function storeFromPath(string $tmpPath, string $originalName, int $size, string $subdir = 'animals', bool $isUploaded = true): ?string
    {
        if ($tmpPath === '' || !is_file($tmpPath)) return null;

        $maxMb = Settings::getInt('max_photo_mb', 5);
        $maxBytes = max(1, $maxMb) * 1024 * 1024;
        if ($size > $maxBytes) {
            throw new DomainException('حجم عکس بیش از حد مجاز (' . fa_num($maxMb) . ' مگابایت) است.');
        }

        $ext = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
        if (!in_array($ext, self::ALLOWED, true)) {
            throw new DomainException('فقط عکس‌های JPG ،PNG و WEBP مجاز هستند.');
        }
        $info = @getimagesize($tmpPath);
        if ($info === false || !isset(self::MIME_MAP[$info['mime'] ?? ''])) {
            throw new DomainException('فایل انتخاب‌شده عکس معتبر نیست.');
        }
        $safeExt = self::MIME_MAP[$info['mime']];

        $relDir = trim($subdir, '/') . '/' . date('Y') . '/' . date('m');
        $absDir = BASE_PATH . '/uploads/' . $relDir;
        if (!is_dir($absDir)) @mkdir($absDir, 0755, true);

        $filename = bin2hex(random_bytes(10)) . '.' . $safeExt;
        $dest = $absDir . '/' . $filename;

        $moved = false;
        if ($isUploaded && function_exists('move_uploaded_file')) {
            $moved = @move_uploaded_file($tmpPath, $dest);
        }
        if (!$moved) {
            if (!@copy($tmpPath, $dest)) {
                throw new DomainException('ذخیره عکس انجام نشد. از مدیر سیستم کمک بگیرید.');
            }
        }
        @chmod($dest, 0644);
        self::tryResize($dest, $safeExt);
        return $relDir . '/' . $filename;
    }

    private static function tryResize(string $path, string $ext): void
    {
        if (!function_exists('imagecreatefromjpeg')) return;
        $info = @getimagesize($path);
        if ($info === false) return;
        if (($info[0] ?? 0) <= 1200 && ($info[1] ?? 0) <= 1200) return; // already small enough
        try {
            $img = null;
            if ($ext === 'jpg' && function_exists('imagecreatefromjpeg')) $img = @imagecreatefromjpeg($path);
            elseif ($ext === 'png' && function_exists('imagecreatefrompng')) $img = @imagecreatefrompng($path);
            elseif ($ext === 'webp' && function_exists('imagecreatefromwebp')) $img = @imagecreatefromwebp($path);
            if (!$img) return;
            $w = imagesx($img); $h = imagesy($img);
            $max = 1200;
            if ($w <= $max && $h <= $max) { imagedestroy($img); return; }
            $scale = min($max / $w, $max / $h);
            $nw = max(1, (int)round($w * $scale)); $nh = max(1, (int)round($h * $scale));
            $new = imagecreatetruecolor($nw, $nh);
            if ($ext === 'png' || $ext === 'webp') {
                imagealphablending($new, false); imagesavealpha($new, true);
            }
            imagecopyresampled($new, $img, 0, 0, 0, 0, $nw, $nh, $w, $h);
            if ($ext === 'jpg') imagejpeg($new, $path, 85);
            elseif ($ext === 'png' && function_exists('imagepng')) imagepng($new, $path);
            elseif ($ext === 'webp' && function_exists('imagewebp')) imagewebp($new, $path, 85);
            imagedestroy($img); imagedestroy($new);
        } catch (\Throwable $e) { /* resize is best-effort */ }
    }

    public static function deleteRel(?string $rel): void
    {
        if (!$rel) return;
        $abs = BASE_PATH . '/uploads/' . ltrim($rel, '/');
        $base = realpath(BASE_PATH . '/uploads');
        $real = realpath($abs);
        if ($real && $base && strpos($real, $base) === 0 && is_file($real)) @unlink($real);
    }

    public static function url(?string $rel): ?string
    {
        return $rel ? url('/uploads/' . ltrim($rel, '/')) : null;
    }
}
