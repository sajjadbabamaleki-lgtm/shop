<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Cache\DatabaseStore;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * A stored copy of a catalogue page for a visitor who arrives with no session.
 *
 * The live machine spends about a second building the home page — 41 queries
 * at ~10ms each and PHP running 13–16× slower than here (CLAUDE.md, the
 * Liara block). Most of that is the same for every guest: the bands, the
 * prices, the photographs. A first-time visitor and every crawler — which is
 * who reads a sitemap, and whose overlapping requests were the 502 ترب
 * reported — arrive with no session cookie, and for them the page is identical
 * to the last one built, except for one thing: the CSRF token.
 *
 * **Who gets it.** A GET with no session cookie, on a page named in `PAGES`,
 * with no query string beyond `page` and `brand`. Anybody with a session — a
 * basket, a sign-in, a flash message, a half-filled form — gets the page built
 * for them, exactly as before. So nothing personal can be stored: the only
 * pages ever stored were built for a visitor who had nothing personal yet.
 *
 * **The one per-visitor value.** The token is in the mini basket's forms, the
 * story rings' forms and the dice band. It is stored as a placeholder and the
 * new session's own token is put back in on the way out, so a guest who presses
 * «افزودن به سبد» on a stored page posts a token their session holds.
 *
 * **Staleness is bounded twice.** Every page is stored for `TTL` seconds, and
 * `forget()` — called when a product, price, shelf, photograph, section, brand,
 * front-page placement, article, review or delivery method is saved — moves the
 * version every key carries, so an edit in the panel reaches the next guest
 * immediately. Writes that skip model events (a migration, a bulk update in
 * the query builder) are what the TTL is for; a shelf that sells out inside it
 * is still refused at checkout, which re-reads it under a lock.
 *
 * `storefront.page_cache` switches it off (`PAGE_CACHE=false` on Liara, no
 * deploy). Off in the suite; `PageCacheTest` turns it on where it is the
 * subject. `X-Page-Cache: hit|miss` says which happened.
 */
class ServeStoredPageToNewVisitors
{
    /** Route names (without the `branch.` prefix) whose guest page may be stored. */
    public const PAGES = [
        'home', 'shop', 'category', 'brand', 'collection', 'product',
        'articles', 'article',
        'about', 'contact', 'size-guide', 'faq', 'terms', 'privacy', 'support', 'stepped-sale', 'installments',
        'wholesale', 'franchise',
    ];

    /** The query parameters that make a different page; any other skips the store. */
    private const KEEP = ['page', 'brand'];

    private const TTL = 600;

    private const PLACEHOLDER = '__VP_CSRF_TOKEN__';

    private const VERSION_KEY = 'page-cache:version';

    /** Throw away every stored page: something a guest would see has changed. */
    public static function forget(): void
    {
        // Never allowed to fail the save that called it: a product saved from
        // a migration at boot runs under `set -eu`, and a cache that cannot be
        // written is no reason for the shop not to start.
        rescue(function (): void {
            Cache::forever(self::VERSION_KEY, Str::random(12));

            // The live store is the database, which never deletes a row nobody
            // reads again — and a page stored under the old version is exactly
            // that. Without this every edit in the panel would leave a whole
            // shop's worth of pages behind in the `cache` table.
            $store = Cache::getStore();

            if ($store instanceof DatabaseStore) {
                $store->getConnection()->table(config('cache.stores.database.table', 'cache'))
                    ->where('key', 'like', $store->getPrefix().'page-cache:%')
                    ->where('key', '!=', $store->getPrefix().self::VERSION_KEY)
                    ->delete();
            }
        }, report: false);
    }

    public function handle(Request $request, Closure $next): Response
    {
        if (! $this->applies($request)) {
            return $next($request);
        }

        $key = 'page-cache:'.Cache::rememberForever(self::VERSION_KEY, fn () => Str::random(12))
            .':'.sha1($request->getSchemeAndHttpHost().$request->getRequestUri());

        $token = $request->session()->token();

        if (is_array($stored = Cache::get($key))) {
            return response(str_replace(self::PLACEHOLDER, $token, $stored['body']), 200, $stored['headers'] + [
                'X-Page-Cache' => 'hit',
            ]);
        }

        $response = $next($request);

        if ($response->getStatusCode() === 200
            && str_contains((string) $response->headers->get('Content-Type'), 'text/html')
            && $response->headers->getCookies() === []
            && is_string($body = $response->getContent())) {
            Cache::put($key, [
                'body' => str_replace($token, self::PLACEHOLDER, $body),
                'headers' => array_filter([
                    'Content-Type' => $response->headers->get('Content-Type'),
                    'X-Robots-Tag' => $response->headers->get('X-Robots-Tag'),
                ]),
            ], self::TTL);
        }

        $response->headers->set('X-Page-Cache', 'miss');

        return $response;
    }

    private function applies(Request $request): bool
    {
        if (! config('storefront.page_cache') || ! $request->isMethodCacheable() || ! $request->hasSession()) {
            return false;
        }

        if ($request->cookies->has((string) config('session.cookie'))) {
            return false;
        }

        $name = (string) $request->route()?->getName();
        $name = str_starts_with($name, 'branch.') ? substr($name, 7) : $name;

        if (! in_array($name, self::PAGES, true)) {
            return false;
        }

        foreach (array_keys($request->query()) as $parameter) {
            if (! in_array($parameter, self::KEEP, true)) {
                return false;
            }
        }

        return true;
    }
}
