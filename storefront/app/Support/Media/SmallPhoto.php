<?php

namespace App\Support\Media;

use Illuminate\Support\Facades\Cache;

/**
 * A phone-sized copy of a photograph the shop uploaded or imported.
 *
 * «حجم تمام عکس های درون سایت رو کم کنی … بدون اینکه ذره ای از کیفیت عکس ها
 * افت کنن» (2026-12-03). The files under `storage/` — every shoe added in the
 * panel and every one imported from Basalam — arrive 1280–2560 wide and were
 * offered at that size only, so a phone drawing a 177px card downloaded a
 * photograph six or seven times wider than it can show. The theme's own
 * photographs have had a small copy since `make-photo-sizes.js`; these had
 * none, because they are not in the repository and no script can see them.
 *
 * **Nothing is taken from what is seen.** The original is never touched and
 * is still offered in the `srcset`; the browser picks the small copy only
 * where the box, times the screen's density, fits inside `WIDTH`. A card on a
 * 3x phone is 531 pixels, a card on a 2x desktop about 520. Resize only, same
 * rule as every other photograph here — no crop, no filter.
 *
 * **The PNG photographs are most of the weight.** Measured on the live shop,
 * 2026-12-03: 987 photographs, 194MB, of which 58 PNG files were 106MB —
 * 1.8MB each, photographs saved in a format made for drawings. Those get a
 * full-size copy as well, at the size the site can draw (`FULL`), and the
 * page names that copy instead of the PNG.
 *
 * The copies live beside the original under `sized/`, on the same persistent
 * disk, and are written once: at upload, at import, and for what was already
 * there by `MakeSmallPhotosAfterResponse` a few at a time after a page has
 * gone (the Liara app has no cron), or `php artisan photos:small` at once.
 * Without GD it does nothing and every page is exactly what it was.
 */
class SmallPhoto
{
    /** Wide enough for a card on a 3x telephone (177 × 3 = 531). */
    public const WIDTH = 640;

    /**
     * The widest a photograph is offered at. The largest box this shop draws
     * one into is about 600 CSS pixels, so a 2x screen uses 1200; 1400 covers
     * it — the same ceiling `theme/make-product-photos.js` cuts the studio
     * shots to.
     */
    public const FULL = 1400;

    /**
     * Quality of both copies. High on purpose: measured on the live shop's
     * own PNG photographs, a copy at this quality differs from the original
     * by less than one level in 255 on average.
     */
    private const QUALITY = 90;

    /** A full-size copy that does not save at least this much is not kept. */
    private const WORTH = 0.8;

    /** Only storage photographs; the theme's own have `photo-sizes.json`. */
    public static function applies(string $path): bool
    {
        return str_starts_with($path, 'storage/')
            && preg_match('/\.(jpe?g|png|webp)$/i', $path) === 1
            && ! str_contains($path, '/sized/');
    }

    /** `storage/products/abc.png` → `storage/products/sized/abc-640.webp` */
    public static function pathFor(string $path, string $which = 'small'): string
    {
        $name = pathinfo($path, PATHINFO_FILENAME);

        return dirname($path).'/sized/'.$name.($which === 'small' ? '-'.self::WIDTH : '-full').'.'.self::extension();
    }

    private static function extension(): string
    {
        return function_exists('imagewebp') ? 'webp' : 'jpg';
    }

    /** The copy's public path when it exists, else null. */
    public static function existing(string $path, string $which = 'small'): ?string
    {
        if (! self::applies($path)) {
            return null;
        }

        $copy = self::pathFor($path, $which);

        return is_file(public_path($copy)) ? $copy : null;
    }

    /** The original's width, read once and remembered. */
    public static function widthOf(string $path): ?int
    {
        return Cache::rememberForever('photo-width:'.sha1($path), function () use ($path) {
            $size = @getimagesize(public_path($path));

            return $size === false ? null : (int) $size[0];
        });
    }

    /**
     * What `src` should name: the full-size copy when there is one, else the
     * original exactly as it was.
     */
    public static function src(string $path): string
    {
        return self::existing($path, 'full') ?? $path;
    }

    /**
     * ` srcset="… 640w, … 1400w" sizes="…"`, or an empty string when there is
     * no small copy — in which case the `src` alone is what it was.
     */
    public static function srcset(string $path, string $sizes): string
    {
        $small = self::existing($path);
        $width = $small === null ? null : self::widthOf($path);

        if ($small === null || $width === null || $width <= self::WIDTH) {
            return '';
        }

        return sprintf(
            ' srcset="%s %dw, %s %dw" sizes="%s"',
            e(asset($small)), self::WIDTH, e(asset(self::src($path))), min($width, self::FULL), e($sizes),
        );
    }

    /** For a box that is always small (a basket line, a thumbnail). */
    public static function thumb(string $path): string
    {
        return self::existing($path) ?? self::src($path);
    }

    /** Whether this server can make copies at all. */
    public static function canMake(): bool
    {
        return function_exists('imagecreatefromjpeg') && function_exists('imagescale');
    }

    /**
     * Write both copies. True when a small one now exists; false when it
     * cannot or should not be made. Never throws.
     */
    public static function make(string $path): bool
    {
        if (! self::applies($path) || ! self::canMake()) {
            return false;
        }

        $source = public_path($path);

        if (is_file(public_path(self::pathFor($path)))) {
            return true;
        }

        if (! is_file($source) || ($info = @getimagesize($source)) === false) {
            return false;
        }

        [$width, $height, $type] = $info;

        $image = match ($type) {
            IMAGETYPE_JPEG => @imagecreatefromjpeg($source),
            IMAGETYPE_PNG => @imagecreatefrompng($source),
            IMAGETYPE_WEBP => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($source) : false,
            default => false,
        };

        if ($image === false) {
            return false;
        }

        // A PNG with transparency cannot become a JPEG without a background
        // being invented for it; without WebP it is left exactly as it is.
        $alpha = $type === IMAGETYPE_PNG && self::hasTransparency($image);

        if ($alpha && self::extension() !== 'webp') {
            imagedestroy($image);

            return false;
        }

        $original = (int) filesize($source);

        // Full size: worth having only when it is much lighter than the file
        // it stands in for — the PNG photographs, the 2560-wide ones.
        $full = self::write($image, $width, $height, min($width, self::FULL), public_path(self::pathFor($path, 'full')));

        if ($full !== null && $full > $original * self::WORTH) {
            @unlink(public_path(self::pathFor($path, 'full')));
        }

        $small = $width > self::WIDTH
            ? self::write($image, $width, $height, self::WIDTH, public_path(self::pathFor($path)))
            : null;

        imagedestroy($image);

        return $small !== null;
    }

    /** Resize and encode; the bytes written, or null. */
    private static function write(\GdImage $image, int $width, int $height, int $to, string $target): ?int
    {
        $resized = $to === $width ? $image : imagescale($image, $to, (int) round($height * $to / $width), IMG_BICUBIC);

        if ($resized === false) {
            return null;
        }

        if (! is_dir(dirname($target))) {
            @mkdir(dirname($target), 0775, true);
        }

        $temp = $target.'.part';
        imagesavealpha($resized, true);

        $written = self::extension() === 'webp'
            ? imagewebp($resized, $temp, self::QUALITY)
            : imagejpeg($resized, $temp, self::QUALITY);

        if ($resized !== $image) {
            imagedestroy($resized);
        }

        if (! $written || ! @rename($temp, $target)) {
            @unlink($temp);

            return null;
        }

        return (int) filesize($target);
    }

    private static function hasTransparency(\GdImage $image): bool
    {
        $w = imagesx($image);
        $h = imagesy($image);
        $step = max(1, intdiv(min($w, $h), 64));

        for ($x = 0; $x < $w; $x += $step) {
            for ($y = 0; $y < $h; $y += $step) {
                if ((imagecolorat($image, $x, $y) >> 24 & 0x7F) > 0) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * The storage photographs that still want a copy: on disk, not made, and
     * not already tried and found to gain nothing.
     *
     * @param  iterable<string>  $paths
     * @return list<string>
     */
    public static function wanted(iterable $paths, int $limit): array
    {
        $wanted = [];

        foreach ($paths as $path) {
            if (count($wanted) >= $limit) {
                break;
            }

            if (self::applies($path)
                && ! Cache::has(self::triedKey($path))
                && ! is_file(public_path(self::pathFor($path)))
                && is_file(public_path($path))) {
                $wanted[] = $path;
            }
        }

        return $wanted;
    }

    /** Make the copies, and remember a photograph that cannot have one. */
    public static function attempt(string $path): bool
    {
        $made = self::make($path);

        if (! $made && self::canMake()) {
            Cache::forever(self::triedKey($path), true);
        }

        return $made;
    }

    private static function triedKey(string $path): string
    {
        return 'photo-small-tried:'.sha1($path);
    }

    /** Remove the copies along with their original. */
    public static function forget(string $path): void
    {
        if (self::applies($path)) {
            @unlink(public_path(self::pathFor($path)));
            @unlink(public_path(self::pathFor($path, 'full')));
            Cache::forget('photo-width:'.sha1($path));
        }
    }
}
