<?php

namespace App\Http\Controllers;

use App\Models\Article;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Validator;

/**
 * Where the daily SEO run hands the shop a new article, without a deploy.
 *
 * «نمیشه مقاله یه جوری باشه که از طریق پنل ادمین خودمون بفرستیمش رو سایت که
 * از کردیتمون روی لیارا کم نشه؟» — an article is a row, not code, so shipping
 * one through a Liara deploy was paying for a rebuild to insert a row. A
 * GitHub runner (which can reach the live host; this repository's container
 * cannot) POSTs the article here with `ARTICLE_INBOX_TOKEN` as a bearer token.
 *
 * Four rules, each a way this could otherwise go wrong:
 * - **No token configured, no door**: 404, the same as a route that does not
 *   exist, so an unset variable can never mean "open to anybody".
 * - **It only ever adds.** An existing slug is 409 and left untouched: the shop
 *   may have edited it in /admin/articles, and a re-run must not undo that.
 * - **It only ever schedules.** `published_at` must be in the future, so what
 *   arrives is «زمان‌بندی‌شده» in the panel and the shop can read, edit or
 *   turn it into a draft before its day. An article with no date is a draft.
 * - **Model events fire** (`Article::create`), so the page cache forgets.
 */
class ArticleInboxController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $token = (string) config('services.article_inbox.token');

        if ($token === '') {
            return response()->json(['error' => 'not found'], 404);
        }

        if (! hash_equals($token, (string) $request->bearerToken())) {
            return response()->json(['error' => 'unauthorised'], 401);
        }

        $data = Validator::make($request->all(), [
            'slug' => ['required', 'string', 'max:190', 'regex:/^[^\s\/?#]+$/u'],
            'title' => ['required', 'string', 'max:190'],
            'excerpt' => ['required', 'string', 'max:500'],
            'body' => ['required', 'string', 'max:20000'],
            'tags' => ['array', 'max:8'],
            'tags.*' => ['string', 'max:60'],
            'shop_links' => ['array', 'max:8'],
            'shop_links.*.label' => ['required', 'string', 'max:80'],
            'shop_links.*.path' => ['required', 'string', 'max:190', 'regex:/^\/[^\s]*$/'],
            'published_at' => ['nullable', 'date'],
        ])->validate();

        if (Article::where('slug', $data['slug'])->exists()) {
            return response()->json(['error' => 'an article with this slug exists', 'slug' => $data['slug']], 409);
        }

        $at = isset($data['published_at']) ? Carbon::parse($data['published_at']) : null;

        if ($at && ! $at->isFuture()) {
            return response()->json(['error' => 'published_at must be in the future'], 422);
        }

        $article = Article::create([
            'slug' => $data['slug'],
            'title' => $data['title'],
            'excerpt' => $data['excerpt'],
            'body' => trim($data['body']),
            'tags' => $data['tags'] ?? [],
            'shop_links' => $data['shop_links'] ?? [],
            'status' => $at ? Article::PUBLISHED : Article::DRAFT,
            'published_at' => $at,
        ]);

        return response()->json([
            'slug' => $article->slug,
            'status' => $article->status,
            'published_at' => $article->published_at?->toIso8601String(),
        ], 201);
    }
}
