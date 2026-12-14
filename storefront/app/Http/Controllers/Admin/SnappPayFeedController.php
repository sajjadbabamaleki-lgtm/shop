<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\SnappPayFeedChange;
use App\Support\SnappPay\Feed;
use App\Support\SnappPay\FeedWatch;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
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

        return view('admin.snapppay-feed', [
            'count' => $rows->count(),
            'inStock' => $rows->where('availability', 'in stock')->count(),
            'address' => rtrim((string) config('storefront.seo.canonical_root') ?: url('/'), '/').'/feeds/snapppay.json',
            'waiting' => SnappPayFeedChange::query()->waiting()->latest('detected_at')->latest('id')->get(),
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
}
