<?php

namespace App\Support\Seo;

use Illuminate\Http\Request;
use Illuminate\View\Factory;

/**
 * What every storefront page tells a search engine about itself.
 *
 * Until December every page on this site but a product's was called
 * «VikyPlus» in a search result — the home page, every category, every
 * article. A title is the strongest thing a page says about itself, so that
 * was most of what the site was failing to say.
 *
 * The generated head (`partials/head.blade.php`, written by
 * `theme/make-blade.js`) carries a title, a description and a robots tag, and
 * a second copy of any of them would not replace the first. So this works the
 * way the layout's description swap always has: the page's own value is put
 * *into* the tag that is already there, and the tags no page had before —
 * canonical and Open Graph — are appended after it. Nothing here is a
 * stylesheet or a script, so the design gate's position is untouched, and
 * nothing here paints, so `check-parity.js` cannot see it.
 *
 * A view says what it is with sections, all optional:
 *
 *  - `title`        — the page's own name; « | ویکی پلاس» is added
 *  - `description`  — one sentence for the result
 *  - `canonical`    — the indexed address, else `Canonical::forRequest()`
 *  - `robots`       — e.g. `noindex,follow`; a noindexed page has no canonical
 *  - `og-type`      — `website` unless the page is a `product` or `article`
 *  - `og-image`     — an absolute URL, else the shop's mark
 *  - `meta`         — anything else, appended verbatim (JSON-LD)
 */
class PageHead
{
    public static function dress(string $head, Factory $env, Request $request): string
    {
        $section = fn (string $name): string => trim($env->yieldContent($name));

        $title = self::title($section('title'));
        $description = $section('description');
        $robots = strtolower($section('robots'));

        $head = (string) preg_replace('~<title>.*?</title>~su', '<title>'.e($title).'</title>', $head, 1);

        if ($description !== '') {
            $head = (string) preg_replace(
                '~<meta name="description" content="[^"]*">~u',
                '<meta name="description" content="'.e($description).'">',
                $head,
                1
            );
        } else {
            preg_match('~<meta name="description" content="([^"]*)">~u', $head, $m);
            $description = html_entity_decode($m[1] ?? '', ENT_QUOTES);
        }

        if ($robots !== '') {
            $head = (string) preg_replace(
                '~<meta name="robots" content="[^"]*">~u',
                '<meta name="robots" content="'.e($robots).'">',
                $head,
                1
            );
        }

        $lines = [];

        if (! str_contains($robots, 'noindex')) {
            $canonical = $section('canonical') ?: Canonical::forRequest($request);
            $lines[] = '<link rel="canonical" href="'.e($canonical).'">';
        } else {
            $canonical = $request->url();
        }

        $image = $section('og-image') ?: url(config('storefront.seo.logo'));

        $lines[] = '<meta property="og:locale" content="fa_IR">';
        $lines[] = '<meta property="og:site_name" content="'.e(config('storefront.seo.site_name')).'">';
        $lines[] = '<meta property="og:type" content="'.e($section('og-type') ?: 'website').'">';
        $lines[] = '<meta property="og:title" content="'.e($title).'">';
        $lines[] = '<meta property="og:description" content="'.e($description).'">';
        $lines[] = '<meta property="og:url" content="'.e($canonical).'">';
        $lines[] = '<meta property="og:image" content="'.e($image).'">';
        $lines[] = '<meta name="twitter:card" content="summary_large_image">';

        if ($verification = (string) config('storefront.seo.google_verification')) {
            $lines[] = '<meta name="google-site-verification" content="'.e($verification).'">';
        }

        if ($enamad = (string) config('storefront.seo.enamad_verification')) {
            $lines[] = '<meta name="enamad" content="'.e($enamad).'">';
        }

        return $head."\n    ".implode("\n    ", $lines)."\n";
    }

    /** The page's own name with the shop's after it, or the home page's title. */
    public static function title(string $own): string
    {
        $site = (string) config('storefront.seo.site_name');

        if ($own === '') {
            return (string) config('storefront.seo.home_title');
        }

        if (str_contains($own, $site) || str_contains($own, (string) config('app.name'))) {
            return $own;
        }

        return $own.' | '.$site;
    }
}
