<?php

namespace App\Support\Digikala;

/**
 * A photograph as Digikala will take it: «jpeg, jpg, png», nothing else —
 * and this shop's are mostly WebP. Redrawn onto white (a transparent PNG
 * flattened onto black is the classic accident) and written as JPEG at a
 * quality that cannot be told from the source. The file on disk is untouched.
 */
class Photo
{
    public const LARGEST = 2500;

    public static function jpeg(string $path): ?string
    {
        $file = public_path($path);
        if (! is_file($file)) {
            return null;
        }

        $bytes = file_get_contents($file);
        $image = $bytes === false ? false : @imagecreatefromstring($bytes);
        if ($image === false) {
            return null;
        }

        // Their upload takes 600 to 2500 pixels a side and under 6MB; a
        // larger photograph is scaled down, never cropped.
        $width = imagesx($image);
        $height = imagesy($image);
        $scale = min(1, self::LARGEST / max($width, $height));
        $w = (int) round($width * $scale);
        $h = (int) round($height * $scale);
        $canvas = imagecreatetruecolor($w, $h);
        imagefill($canvas, 0, 0, imagecolorallocate($canvas, 255, 255, 255));
        imagecopyresampled($canvas, $image, 0, 0, 0, 0, $w, $h, $width, $height);

        ob_start();
        imagejpeg($canvas, null, 92);

        return (string) ob_get_clean();
    }
}
