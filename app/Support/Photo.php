<?php

namespace App\Support;

use GdImage;

/**
 * Decoding and shrinking of uploaded photos with plain GD (as on Guptodhan). Re-encoding
 * drops every bit of EXIF, so a phone's location and camera details never reach the page.
 */
class Photo
{
    /** The longer side of the photo shown on the page. */
    public const SIDE = 1600;

    /** The longer side of the small copy in lists and grids. */
    public const THUMB_SIDE = 480;

    /** Bigger than this (pixels) would need too much memory to decode; a 48 MP camera is 48 million. */
    public const MAX_PIXELS = 60_000_000;

    /**
     * Decode by content, never by file name (phones and messaging apps mislabel files), and
     * turn it upright from the EXIF orientation a camera writes. False when it is not a photo.
     */
    public static function load(string $path): GdImage|false
    {
        $size = @getimagesize($path);
        if ($size === false || $size[0] < 1 || $size[1] < 1 || $size[0] * $size[1] > self::MAX_PIXELS) {
            return false;
        }

        $bytes = @file_get_contents($path);
        $image = $bytes === false || $bytes === '' ? false : @imagecreatefromstring($bytes);
        if ($image === false) {
            return false;
        }

        $exif = function_exists('exif_read_data') ? @exif_read_data($path) : false;
        $orientation = is_array($exif) ? (int) ($exif['Orientation'] ?? 1) : 1;

        // imagerotate() turns counter-clockwise.
        $angle = match ($orientation) {
            3 => 180,
            6 => -90,
            8 => 90,
            default => 0,
        };

        if ($angle !== 0) {
            $rotated = imagerotate($image, $angle, 0);
            if ($rotated !== false) {
                $image = $rotated;
            }
        }

        return $image;
    }

    /**
     * WebP bytes, scaled down so the longer side is at most $maxSide (never scaled up).
     *
     * @return array{bytes: string, width: int, height: int}
     */
    public static function webp(GdImage $source, int $maxSide, int $quality = 80): array
    {
        $width = imagesx($source);
        $height = imagesy($source);
        $scale = min(1, $maxSide / max($width, $height));
        $newWidth = max(1, (int) round($width * $scale));
        $newHeight = max(1, (int) round($height * $scale));

        $resized = imagecreatetruecolor($newWidth, $newHeight);
        imagealphablending($resized, false);
        imagesavealpha($resized, true);
        imagecopyresampled($resized, $source, 0, 0, 0, 0, $newWidth, $newHeight, $width, $height);

        ob_start();
        imagewebp($resized, null, $quality);

        return ['bytes' => (string) ob_get_clean(), 'width' => $newWidth, 'height' => $newHeight];
    }
}
