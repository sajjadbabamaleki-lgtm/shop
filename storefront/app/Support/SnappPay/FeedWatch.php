<?php

namespace App\Support\SnappPay;

use App\Models\SnappPayFeedChange;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Remembers what اسنپ‌پی's feed last said about each shoe and writes down every
 * change to a name or an address, so the shop can tell their support before
 * the listing breaks — «در صورت تغییر نام، ویژگی‌ها، تصاویر، لینک یا قالب
 * سایت، حتماً به پشتیبانی اسنپ‌پی اطلاع دهید تا از حذف محصولات جلوگیری شود».
 *
 * Three kinds: `title`, `link` (the path only — the same shoe reached on
 * vikyplus.ir and www.vikyplus.ir is one address, not a change), and
 * `removed` (a shoe that left the feed: retired, unpublished or deleted). A
 * shoe that arrives is not a change; their crawler picks it up by itself.
 * The first run only learns the list and writes nothing.
 *
 * It never throws: the feed is served whether or not the watch could write.
 */
class FeedWatch
{
    /** @param  Collection<int, array<string, mixed>>  $rows */
    public function record(Collection $rows): int
    {
        try {
            return DB::transaction(fn () => $this->compare($rows));
        } catch (Throwable $e) {
            Log::warning('snapppay feed watch failed: '.$e->getMessage());

            return 0;
        }
    }

    /** @param  Collection<int, array<string, mixed>>  $rows */
    private function compare(Collection $rows): int
    {
        $known = DB::table('snapppay_feed_entries')->lockForUpdate()->get()->keyBy('product_id');
        $now = now();
        $first = $known->isEmpty();
        $changes = 0;
        $seen = [];

        foreach ($rows as $row) {
            $id = (int) $row['id'];
            $title = (string) $row['title'];
            $path = (string) (parse_url((string) $row['link'], PHP_URL_PATH) ?? '');
            $seen[$id] = true;
            $was = $known->get($id);

            if ($was === null) {
                DB::table('snapppay_feed_entries')->insert(['product_id' => $id, 'title' => $title, 'path' => $path, 'created_at' => $now, 'updated_at' => $now]);

                continue;
            }

            if ($was->title !== $title) {
                $changes += $this->note($id, 'title', $was->title, $title, $now);
            }
            if ($was->path !== $path) {
                $changes += $this->note($id, 'link', urldecode($was->path), urldecode($path), $now);
            }
            if ($was->title !== $title || $was->path !== $path) {
                DB::table('snapppay_feed_entries')->where('product_id', $id)->update(['title' => $title, 'path' => $path, 'updated_at' => $now]);
            }
        }

        if (! $first) {
            foreach ($known as $id => $was) {
                if (! isset($seen[$id])) {
                    $changes += $this->note((int) $id, 'removed', $was->title, null, $now);
                    DB::table('snapppay_feed_entries')->where('product_id', $id)->delete();
                }
            }
        }

        return $changes;
    }

    private function note(int $id, string $kind, ?string $old, ?string $new, $now): int
    {
        SnappPayFeedChange::query()->create([
            'product_id' => $id,
            'kind' => $kind,
            'old_value' => $old,
            'new_value' => $new,
            'detected_at' => $now,
        ]);

        return 1;
    }
}
