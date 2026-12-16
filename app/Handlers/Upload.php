<?php

namespace App\Handlers;

/**
 * Pictures from the admin panel (product photos, post covers) go to public/media/{kind}/YYYY/MM/.
 * Only real JPEG, PNG, WebP or GIF pictures up to 8 MB; the file name is random. A big photo is
 * made smaller (longest side 1600 px) when PHP's GD is there. public/media/ is the site's data:
 * not in git and not touched by a deploy.
 */
class Upload extends Handler {
    public const MAX_BYTES = 8 * 1024 * 1024;
    private const TYPES = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_WEBP => 'webp', IMAGETYPE_GIF => 'gif'];

    /**
     * $file is an entry of $_FILES. Returns [path under public/ or '', error or ''].
     * No file chosen = ['', ''] (keep what was there).
     */
    public function image(?array $file, string $kind): array
    {
        if (!$file || ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
            return ['', ''];
        }
        if ($file['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])) {
            return ['', in_array($file['error'], [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true) ? 'The picture is too big for the server.' : 'The picture did not arrive. Try again.'];
        }
        if ($file['size'] > self::MAX_BYTES) {
            return ['', 'The picture is bigger than 8 MB.'];
        }
        $info = @getimagesize($file['tmp_name']);
        if (!$info || !isset(self::TYPES[$info[2]])) {
            return ['', 'Only JPEG, PNG, WebP or GIF pictures.'];
        }
        $rel = 'media/' . preg_replace('/[^a-z]/', '', $kind) . '/' . date('Y/m') . '/';
        $dir = $this->context->webPublicPath . $rel;
        if (!is_dir($dir) && !mkdir($dir, 0775, true)) {
            return ['', 'The server cannot save pictures (public/media/ is not writable).'];
        }
        $name = bin2hex(random_bytes(8)) . '.' . self::TYPES[$info[2]];
        if (!$this->shrink($file['tmp_name'], $dir . $name, $info) && !move_uploaded_file($file['tmp_name'], $dir . $name)) {
            return ['', 'The server cannot save pictures.'];
        }
        @chmod($dir . $name, 0644);
        return [$rel . $name, ''];
    }
    /** Writes a smaller copy when the picture is large and GD can do it; false = save the original. */
    private function shrink(string $src, string $dest, array $info): bool
    {
        [$w, $h] = $info;
        $max = 1600;
        if (($w <= $max && $h <= $max) || !function_exists('imagecreatefromstring') || $info[2] === IMAGETYPE_GIF) {
            return false;
        }
        $img = @imagecreatefromstring((string) file_get_contents($src));
        if (!$img) {
            return false;
        }
        $scale = $max / max($w, $h);
        $out = imagescale($img, (int) round($w * $scale), (int) round($h * $scale));
        if (!$out) {
            return false;
        }
        imagealphablending($out, false);
        imagesavealpha($out, true);
        return match ($info[2]) {
            IMAGETYPE_JPEG => imagejpeg($out, $dest, 85),
            IMAGETYPE_PNG => imagepng($out, $dest, 6),
            IMAGETYPE_WEBP => function_exists('imagewebp') && imagewebp($out, $dest, 85),
            default => false,
        };
    }
    /** Deletes a picture this class saved (never anything outside public/media/). */
    public function delete(string $path): void
    {
        if (preg_match('~^media/[a-z]+/\d{4}/\d{2}/[0-9a-f]{16}\.(jpg|png|webp|gif)$~', $path)) {
            @unlink($this->context->webPublicPath . $path);
        }
    }
}
