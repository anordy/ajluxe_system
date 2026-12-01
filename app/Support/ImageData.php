<?php

namespace App\Support;

use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Saves a picture chosen in a form. The browser shrinks it first, then either
 *  - uploads it straight away (PictureUploadController) and the form carries "upload:<name>", or
 *  - (fallback) the form carries the picture itself as a data URL.
 */
class ImageData
{
    public const TYPES = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];

    public const MAX_BYTES = 5 * 1024 * 1024;

    /** private folder (local disk) for pictures chosen but not saved yet */
    public const HOLDING = 'picture-uploads';

    /** @return string the stored path on the "public" disk */
    public static function store(string $value, string $folder, int $maxBytes = self::MAX_BYTES): string
    {
        if (str_starts_with($value, 'upload:')) {
            $name = substr($value, 7);
            $disk = Storage::disk('local');
            if (! preg_match('/^[A-Za-z0-9]{40}\.(jpg|png|webp)$/', $name) || ! $disk->exists(self::HOLDING.'/'.$name)) {
                throw new InvalidArgumentException('The picture has expired. Choose it again.');
            }
            $bytes = $disk->get(self::HOLDING.'/'.$name);
            $disk->delete(self::HOLDING.'/'.$name);
        } else {
            if (! preg_match('#^data:(image/(?:jpeg|png|webp));base64,([A-Za-z0-9+/=\r\n]+)$#', $value, $m)) {
                throw new InvalidArgumentException('Choose a JPG, PNG or WebP picture.');
            }
            $bytes = base64_decode($m[2], true);
            if ($bytes === false || $bytes === '') {
                throw new InvalidArgumentException('The picture could not be read. Try another one.');
            }
        }
        if (strlen($bytes) > $maxBytes) {
            throw new InvalidArgumentException('The picture is too large.');
        }
        // check the real content, not just the label
        $info = @getimagesizefromstring($bytes);
        if (! $info || ! isset(self::TYPES[$info['mime'] ?? ''])) {
            throw new InvalidArgumentException('That file is not a JPG, PNG or WebP picture.');
        }

        $path = trim($folder, '/').'/'.Str::random(40).'.'.self::TYPES[$info['mime']];
        Storage::disk('public')->put($path, $bytes);

        return $path;
    }

    /**
     * A small copy (longest side 480 px) for lists and product cards, made the first time it is asked for.
     * Falls back to the full picture when GD is missing or the copy cannot be made.
     */
    public static function thumbUrl(?string $path): ?string
    {
        if (! $path) {
            return null;
        }
        $disk = Storage::disk('public');
        $thumb = 'thumbs/'.preg_replace('/\.\w+$/', '.jpg', $path);
        if ($disk->exists($thumb)) {
            return $disk->url($thumb);
        }
        if (function_exists('imagecreatefromstring') && $disk->exists($path)) {
            $src = @imagecreatefromstring($disk->get($path));
            if ($src) {
                [$w, $h] = [imagesx($src), imagesy($src)];
                $s = min(1, 480 / max($w, $h));
                $dst = imagecreatetruecolor(max(1, (int) round($w * $s)), max(1, (int) round($h * $s)));
                imagefill($dst, 0, 0, imagecolorallocate($dst, 255, 255, 255));
                imagecopyresampled($dst, $src, 0, 0, 0, 0, imagesx($dst), imagesy($dst), $w, $h);
                ob_start();
                imagejpeg($dst, null, 80);
                $disk->put($thumb, ob_get_clean());
                imagedestroy($src);
                imagedestroy($dst);

                return $disk->url($thumb);
            }
        }

        return $disk->url($path);
    }

    /**
     * The picture shown when a link is shared on WhatsApp / Facebook: a 1200×630 JPG (the size they show large)
     * with the photo centred on white, made the first time it is asked for. Returns an absolute URL.
     */
    public static function shareUrl(?string $path): ?string
    {
        if (! $path) {
            return null;
        }
        $disk = Storage::disk('public');
        $share = 'share/'.preg_replace('/\.\w+$/', '.jpg', $path);
        if (! $disk->exists($share) && function_exists('imagecreatefromstring') && $disk->exists($path)) {
            $src = @imagecreatefromstring($disk->get($path));
            if ($src) {
                [$W, $H, $pad] = [1200, 630, 40];
                [$w, $h] = [imagesx($src), imagesy($src)];
                $s = min(($W - 2 * $pad) / $w, ($H - 2 * $pad) / $h);
                [$nw, $nh] = [max(1, (int) round($w * $s)), max(1, (int) round($h * $s))];
                $dst = imagecreatetruecolor($W, $H);
                imagefill($dst, 0, 0, imagecolorallocate($dst, 255, 255, 255));
                imagecopyresampled($dst, $src, (int) (($W - $nw) / 2), (int) (($H - $nh) / 2), 0, 0, $nw, $nh, $w, $h);
                ob_start();
                imagejpeg($dst, null, 85);
                $disk->put($share, ob_get_clean());
                imagedestroy($src);
                imagedestroy($dst);
            }
        }

        return url($disk->exists($share) ? $disk->url($share) : $disk->url($path));
    }

    /**
     * Make the white paper around a signature or stamp see-through and trim it, so it sits on the
     * printed page like real ink. Saves as PNG and returns the new path.
     */
    public static function inkOnly(string $path): string
    {
        $disk = Storage::disk('public');
        $src = function_exists('imagecreatefromstring') ? @imagecreatefromstring($disk->get($path)) : false;
        if (! $src) {
            return $path;
        }
        imagepalettetotruecolor($src);
        imagealphablending($src, false);
        [$w, $h] = [imagesx($src), imagesy($src)];
        $out = imagecreatetruecolor($w, $h);
        imagealphablending($out, false);
        imagesavealpha($out, true);
        [$x0, $y0, $x1, $y1] = [$w, $h, -1, -1];
        for ($y = 0; $y < $h; $y++) {
            for ($x = 0; $x < $w; $x++) {
                $c = imagecolorat($src, $x, $y);
                [$r, $g, $b, $sa] = [($c >> 16) & 255, ($c >> 8) & 255, $c & 255, ($c >> 24) & 127];
                if ($sa > 0) {
                    // a picture that is already see-through: lay it on white first (its clear parts are stored as black)
                    $k = $sa / 127;
                    [$r, $g, $b] = [(int) round($r * (1 - $k) + 255 * $k), (int) round($g * (1 - $k) + 255 * $k), (int) round($b * (1 - $k) + 255 * $k)];
                }
                $light = min($r, $g, $b);
                // white paper -> clear; ink keeps its colour, faint edges fade out
                $alpha = $light >= 215 ? 127 : ($light <= 150 ? 0 : (int) round(($light - 150) / 65 * 127));
                imagesetpixel($out, $x, $y, imagecolorallocatealpha($out, $r, $g, $b, $alpha));
                if ($alpha < 100) {
                    [$x0, $y0, $x1, $y1] = [min($x0, $x), min($y0, $y), max($x1, $x), max($y1, $y)];
                }
            }
        }
        if ($x1 > $x0 && $y1 > $y0) {
            [$cw, $ch] = [$x1 - $x0 + 1, $y1 - $y0 + 1];
            $crop = imagecreatetruecolor($cw, $ch);
            imagealphablending($crop, false);
            imagesavealpha($crop, true);
            imagefill($crop, 0, 0, imagecolorallocatealpha($crop, 255, 255, 255, 127));
            imagecopy($crop, $out, 0, 0, $x0, $y0, $cw, $ch);
            $out = $crop;
        }
        ob_start();
        imagepng($out);
        $new = preg_replace('/\.\w+$/', '', $path).'-ink.png';
        $disk->put($new, ob_get_clean());
        if ($new !== $path) {
            $disk->delete($path);
        }

        return $new;
    }
}
