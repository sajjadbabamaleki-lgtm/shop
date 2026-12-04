<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Support\Reviews\ReviewLink;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;

/**
 * `/r/{code}` — the link in the review text. It opens the first shoe of that
 * order at its comment form (`#vp-pdp-talk`), on the branch that sold it. A
 * code that is not one of ours, or an order whose shoe is gone, goes to the
 * shop's front page rather than to an error.
 */
class ReviewLinkController extends Controller
{
    public function __invoke(string $code, TenantContext $tenant): RedirectResponse
    {
        $order = ReviewLink::order($code);
        $product = $order?->items()->with('variant.product')->get()
            ->map(fn ($item) => $item->variant?->product)
            ->first(fn ($product) => $product !== null && $product->status === 'active');

        if ($order === null || $product === null) {
            return redirect('/');
        }

        $url = $tenant->forBranch($order->branch, fn () => storefront_route('product', $product));

        return redirect($url.'#vp-pdp-talk');
    }
}
