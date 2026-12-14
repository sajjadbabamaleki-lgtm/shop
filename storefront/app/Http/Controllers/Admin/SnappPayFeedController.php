<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\SnappPayFeedChange;
use App\Support\SnappPay\Feed;
use App\Support\SnappPay\FeedWatch;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\View\View;

/**
 * «لیست اسنپ‌پی»: the feed اسنپ‌پی's search reads, and every change to a shoe's
 * name or address that their support has to be told about. Opening the screen
 * compares the catalogue as it is now, so an edit made a minute ago is already
 * listed. See `App\Support\SnappPay\FeedWatch`.
 */
class SnappPayFeedController extends Controller
{
    public function index(Feed $feed, FeedWatch $watch): View
    {
        $rows = $feed->rows();
        $watch->record($rows);

        $root = rtrim((string) config('storefront.seo.canonical_root') ?: url('/'), '/');
        $waiting = SnappPayFeedChange::query()->waiting()->with('product')->oldest('detected_at')->oldest('id')->get();

        return view('admin.snapppay-feed', [
            'count' => $rows->count(),
            'inStock' => $rows->where('availability', 'in stock')->count(),
            'address' => $root.'/feeds/snapppay.json',
            'waiting' => $waiting,
            'message' => $waiting->isEmpty() ? null : $this->message($waiting, $root),
            'told' => SnappPayFeedChange::query()->whereNotNull('acknowledged_at')->latest('acknowledged_at')->limit(30)->get(),
        ]);
    }

    public function acknowledge(Request $request): RedirectResponse
    {
        $done = SnappPayFeedChange::query()->waiting()->update([
            'acknowledged_at' => now(),
            'acknowledged_by' => $request->user()->id,
        ]);

        return redirect()->route('admin.snapppay-feed')->with('status', fa_number($done).' تغییر علامت خورد: به پشتیبانی اسنپ‌پی خبر داده شد.');
    }

    /**
     * The message for اسنپ‌پی's support, written out so it only has to be
     * copied into their portal: they have no API for a merchant's ticket, so
     * the panel cannot send it itself.
     *
     * @param  Collection<int, SnappPayFeedChange>  $changes
     */
    public function message($changes, string $root): string
    {
        $host = (string) parse_url($root, PHP_URL_HOST);
        $lines = [
            'با سلام و احترام،',
            '',
            "فروشگاه ویکی پلاس ({$host}) — آدرس خوراک محصولات: {$root}/feeds/snapppay.json",
            'اطلاعات محصولات زیر در فروشگاه ما تغییر کرده است. خواهشمندیم در جستجوی سرویس اعتباری اسنپ‌پی به‌روزرسانی شود تا محصولات از نمایش خارج نشوند:',
            '',
        ];

        foreach ($changes->values() as $i => $change) {
            $n = fa_number($i + 1).'. ';
            $name = $change->product?->title;
            $lines[] = match ($change->kind) {
                'title' => $n."تغییر نام محصول — نام قبلی: «{$change->old_value}»؛ نام جدید: «{$change->new_value}»",
                'link' => $n.'تغییر لینک محصول'.($name ? " «{$name}»" : '')." — لینک قبلی: {$root}{$change->old_value}؛ لینک جدید: {$root}{$change->new_value}",
                default => $n."محصول «{$change->old_value}» از فروشگاه برداشته شد و دیگر در خوراک نیست.",
            };
        }

        $lines[] = '';
        $lines[] = 'با سپاس،';
        $lines[] = 'ویکی پلاس';

        return implode("\n", $lines);
    }
}
