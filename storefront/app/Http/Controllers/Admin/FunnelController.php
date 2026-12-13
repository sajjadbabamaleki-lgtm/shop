<?php

namespace App\Http\Controllers\Admin;

use App\Console\Commands\MakeDemoOrders;
use App\Http\Controllers\Controller;
use App\Models\DicePlay;
use App\Models\Order;
use App\Models\Payment;
use App\Support\Admin\DateRange;
use App\Support\Tenancy\TenantContext;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * «قیف فروش» — where the people who meant to buy stopped.
 *
 * The branch report counts what was sold; this counts what nearly was. Four
 * steps, one cohort: everything is measured from what *started* inside the
 * period — a basket that took a size, an order placed — so a step can never
 * be larger than the one before it because of a date boundary.
 *
 *   basket   → `basket_adds`, the only record that a basket ever held a size
 *   placed   → `orders.placed_at`
 *   gateway  → an order with a payment attempt that went to a real gateway
 *   paid     → `payment_status = paid` among those orders
 *
 * Branch-scoped like the branch report: `Order`, `DicePlay` and the
 * `basket_adds` filter all read the bound branch, and `payments` is reached
 * only through this branch's orders. Demo orders are left out by their note,
 * and an order marked «سفارش تستی» by `counted()`.
 */
class FunnelController extends Controller
{
    public function __invoke(Request $request, TenantContext $tenant): View
    {
        // The dashboard's own period control — the same presets, the same
        // custom dates — so «۳۰ روز» means one thing across the panel.
        $range = DateRange::fromRequest($request);
        $from = $range->from;
        $to = $range->to;

        $branch = $tenant->branch();

        $orders = Order::query()
            ->counted()
            ->whereBetween('placed_at', [$from, $to])
            ->where(fn (Builder $q) => $q->whereNull('staff_note')
                ->orWhere('staff_note', 'not like', '%'.MakeDemoOrders::NOTE.'%'));

        $baskets = (int) DB::table('basket_adds')
            ->where('branch_id', $branch->id)
            ->whereBetween('created_at', [$from, $to])
            ->distinct()
            ->count('cart_id');

        $placed = (clone $orders)->count();

        $gateway = (clone $orders)
            ->whereHas('payments', fn ($q) => $q->where('gateway', '!=', 'panel'))
            ->count();

        $paid = (clone $orders)->where('payment_status', 'paid')->count();

        $stages = [
            ['name' => 'سبد خرید', 'note' => 'سبدهایی که دست‌کم یک کالا گرفتند', 'count' => $baskets],
            ['name' => 'ثبت سفارش', 'note' => 'فرم نشانی پر و سفارش ثبت شد', 'count' => $placed],
            ['name' => 'رفتن به درگاه', 'note' => 'سفارش‌هایی که به صفحهٔ درگاه رسیدند', 'count' => $gateway],
            ['name' => 'پرداخت', 'note' => 'سفارش‌هایی که پولشان رسید', 'count' => $paid],
        ];

        return view('admin.funnel', [
            'range' => $range,
            'since' => DB::table('basket_adds')->where('branch_id', $branch->id)->min('created_at'),
            'stages' => $stages,
            'leftovers' => [
                'lapsed' => (clone $orders)->whereNotNull('reservation_released_at')->where('payment_status', 'unpaid')->count(),
                'cancelled' => (clone $orders)->where('status', Order::CANCELLED)->count(),
            ],
            'gateways' => $this->gateways($orders),
            'refusals' => $this->refusals($orders),
            'products' => $this->products($branch->id, $range, $orders),
            'dice' => $this->dice($range, $orders),
        ]);
    }

    /**
     * One row per gateway: what became of every attempt. The four outcomes
     * are `Payment::outcomeLabel()`'s, and «برنگشت» uses its twenty minutes.
     *
     * @param  Builder<Order>  $orders
     * @return Collection<int, array<string, mixed>>
     */
    private function gateways(Builder $orders): Collection
    {
        $stale = now()->subMinutes(20);

        return Payment::query()
            ->whereIn('order_id', (clone $orders)->select('id'))
            ->where('gateway', '!=', 'panel')
            ->get(['id', 'gateway', 'status', 'created_at'])
            ->groupBy('gateway')
            ->map(fn (Collection $rows) => [
                'label' => $rows->first()->gatewayLabel(),
                'tries' => $rows->count(),
                'paid' => $rows->where('status', Payment::PAID)->count(),
                'refused' => $rows->where('status', Payment::FAILED)->count(),
                'cancelled' => $rows->where('status', Payment::CANCELLED)->count(),
                'gone' => $rows->where('status', Payment::PENDING)->filter(fn ($p) => $p->created_at?->lt($stale))->count(),
                'pending' => $rows->where('status', Payment::PENDING)->filter(fn ($p) => ! $p->created_at?->lt($stale))->count(),
            ])
            ->sortByDesc('tries')
            ->values();
    }

    /**
     * The gateways' own words when they refused, most frequent first — the
     * sentence that says whether the fault was a card, a credit limit or a
     * setting on this side.
     *
     * @param  Builder<Order>  $orders
     * @return Collection<int, object>
     */
    private function refusals(Builder $orders): Collection
    {
        return Payment::query()
            ->whereIn('order_id', (clone $orders)->select('id'))
            ->where('status', Payment::FAILED)
            ->whereNotNull('failure')
            ->select('gateway', 'failure', DB::raw('count(*) as times'))
            ->groupBy('gateway', 'failure')
            ->orderByDesc('times')
            ->limit(8)
            ->get()
            ->each(fn (Payment $p) => $p->setAttribute('label', $p->gatewayLabel()));
    }

    /**
     * The shoes most often put in a basket, beside how many paid orders
     * bought them. A shoe near the top with few sales is the one to look at:
     * its price, its photographs, its sizes.
     *
     * @param  Builder<Order>  $orders
     * @return Collection<int, object>
     */
    private function products(int $branchId, DateRange $range, Builder $orders): Collection
    {
        $bought = DB::table('order_items')
            ->join('variants', 'variants.id', '=', 'order_items.variant_id')
            ->whereIn('order_items.order_id', (clone $orders)->where('payment_status', 'paid')->select('id'))
            ->groupBy('variants.product_id')
            ->select('variants.product_id', DB::raw('count(distinct order_items.order_id) as orders'));

        return DB::table('basket_adds')
            ->join('products', 'products.id', '=', 'basket_adds.product_id')
            ->leftJoinSub($bought, 'bought', 'bought.product_id', '=', 'basket_adds.product_id')
            ->where('basket_adds.branch_id', $branchId)
            ->whereBetween('basket_adds.created_at', [$range->from, $range->to])
            ->groupBy('basket_adds.product_id', 'products.title', 'products.slug', 'bought.orders')
            ->select(
                'products.title',
                'products.slug',
                DB::raw('count(distinct basket_adds.cart_id) as baskets'),
                DB::raw('coalesce(bought.orders, 0) as orders'),
            )
            ->orderByDesc('baskets')
            ->orderBy('products.title')
            ->limit(15)
            ->get();
    }

    /**
     * The dice game, from throw to paid order.
     *
     * @param  Builder<Order>  $orders
     * @return array<string, int>
     */
    private function dice(DateRange $range, Builder $orders): array
    {
        $redeemed = DB::table('discount_redemptions')
            ->join('discount_codes', 'discount_codes.id', '=', 'discount_redemptions.discount_code_id')
            ->where('discount_codes.code', 'like', 'DICE-%')
            ->whereIn('discount_redemptions.order_id', (clone $orders)->where('payment_status', 'paid')->select('id'));

        return [
            'players' => (int) DicePlay::whereBetween('created_at', [$range->from, $range->to])->distinct()->count('player_key'),
            'winners' => (int) DicePlay::whereBetween('created_at', [$range->from, $range->to])->where('won', true)->count(),
            'paid' => (clone $redeemed)->count(),
            'discount' => (int) (clone $redeemed)->sum('discount_redemptions.amount'),
        ];
    }
}
