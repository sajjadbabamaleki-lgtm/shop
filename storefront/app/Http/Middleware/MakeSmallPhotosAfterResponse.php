<?php

namespace App\Http\Middleware;

use App\Models\VariantMedia;
use App\Support\Media\SmallPhoto;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Make the phone-sized copies of photographs that were here before
 * `SmallPhoto` was, a few at a time, after a page has gone.
 *
 * The Liara app has no cron, and a migration doing a thousand resizes at boot
 * would hold the shop shut while it ran. So, like `ExpireUnpaidOrdersAfterResponse`:
 * at most once a minute, in `terminate()`, `BATCH` photographs, until none is
 * left — then it says so in the cache for a day and costs one lookup. A new
 * upload makes its own copy at the time; this is only for the backlog and for
 * anything that failed on the way.
 */
class MakeSmallPhotosAfterResponse
{
    public const BATCH = 12;

    public const DONE_KEY = 'photos:small:done';

    private const KEY = 'photos:small:swept';

    public function handle(Request $request, Closure $next): Response
    {
        return $next($request);
    }

    public function terminate(Request $request, Response $response): void
    {
        if (! config('storefront.small_photos', true) || ! SmallPhoto::canMake()) {
            return;
        }

        try {
            if (Cache::has(self::DONE_KEY) || ! Cache::add(self::KEY, true, 60)) {
                return;
            }

            $wanted = SmallPhoto::wanted(
                VariantMedia::query()->where('path', 'like', 'storage/%')->orderBy('id')->pluck('path')->unique(),
                self::BATCH,
            );

            if ($wanted === []) {
                Cache::put(self::DONE_KEY, true, now()->addDay());

                return;
            }

            foreach ($wanted as $path) {
                SmallPhoto::attempt($path);
            }

            // A page stored a minute ago offers the photograph at full size.
            ServeStoredPageToNewVisitors::forget();
        } catch (Throwable $e) {
            Log::error("Making small photographs failed: {$e->getMessage()}");
        }
    }
}
