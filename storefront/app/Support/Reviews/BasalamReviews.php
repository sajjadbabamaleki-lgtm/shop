<?php

namespace App\Support\Reviews;

use App\Http\Middleware\ServeStoredPageToNewVisitors;
use App\Models\BasalamReview;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Copies the stall's public reviews from Basalam's review service.
 *
 * The endpoint is the one Basalam's own stall page reads, needs no token, and
 * was measured from a runner on 2026-12-09: `GET {base}/vendor/{id}/reviews
 * ?limit=10&offset=n` answers `{reviews: [...], has_next}` — 25 reviews then.
 * Ten a page because a larger limit came back empty on that run.
 *
 * A review that is no longer public there is removed here, but only after a
 * walk that reached the end: a walk cut short by a timeout must not read as
 * "everything else was deleted".
 */
class BasalamReviews
{
    private const PAGE = 10;

    private const MOST_PAGES = 100;

    /** @return array{seen: int, removed: int} */
    public function run(): array
    {
        $base = rtrim((string) config('services.basalam.reviews_uri'), '/');
        $vendor = (string) config('services.basalam.reviews_vendor_id');
        $seen = [];

        for ($page = 0; $page < self::MOST_PAGES; $page++) {
            $response = Http::timeout(15)->acceptJson()
                ->get("{$base}/vendor/{$vendor}/reviews", ['limit' => self::PAGE, 'offset' => $page * self::PAGE]);

            if (! $response->successful() || ! is_array($response->json('reviews'))) {
                throw new RuntimeException("Basalam reviews answered HTTP {$response->status()} at offset ".($page * self::PAGE));
            }

            foreach ($response->json('reviews') as $review) {
                if (! ($review['isPublic'] ?? false) || empty($review['id']) || empty($review['productId'])) {
                    continue;
                }

                $body = trim((string) ($review['description'] ?? ''));

                BasalamReview::updateOrCreate(['basalam_id' => (int) $review['id']], [
                    'basalam_product_id' => (string) $review['productId'],
                    'star' => max(1, min(5, (int) ($review['star'] ?? 5))),
                    'body' => $body === '' ? null : $body,
                    'author' => trim((string) data_get($review, 'user.name')) ?: null,
                    'reviewed_at' => isset($review['createdAt']) ? Carbon::parse($review['createdAt']) : null,
                ]);

                $seen[] = (int) $review['id'];
            }

            if (! $response->json('has_next') || count($response->json('reviews')) === 0) {
                break;
            }
        }

        $removed = BasalamReview::whereNotIn('basalam_id', $seen ?: [0])->delete();

        ServeStoredPageToNewVisitors::forget();

        return ['seen' => count($seen), 'removed' => $removed];
    }
}
