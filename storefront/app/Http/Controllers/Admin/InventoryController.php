<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\BranchInventory;
use App\Models\InventoryMovement;
use App\Models\Product;
use App\Support\Tenancy\TenantContext;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * What this branch has, and correcting it.
 *
 * A correction is a *movement*, not an edit. The panel asks what the shelf
 * actually holds and writes the difference to the ledger with a reason, so
 * `stock_on_hand` is always the sum of its own history and «where did these
 * four pairs go» has an answer. Typing over the number would make the ledger a
 * decoration.
 *
 * Reserved units are never touched here. They belong to orders, and the only
 * things that may move them are the checkout and SettleOrder.
 */
class InventoryController extends Controller
{
    /**
     * One card per shoe, its sizes inside it.
     *
     * «در قسمت موجودی نباید اسم کفش ها فقط باشه باید خود کفش هم اونجا عکسش
     * باشه» — the screen was one row per size sorted by SKU, so a shoe with
     * eight sizes was eight lines carrying the same title, and two colourways
     * whose titles are word for word the same (this catalogue has whole
     * families like that) could only be told apart by opening each one. The
     * photograph is what says which shoe a shelf belongs to, and it opens the
     * shoe on the shop, the way the order screen's photographs already do.
     *
     * So the page is paged by **product**, not by row: a page boundary that
     * fell in the middle of a shoe would split its sizes across two pages,
     * and the «همه سایزها» form beside it would then be changing rows half of
     * which are not on the screen. Newest first, because the shoe somebody
     * is stocking is usually the one that was just added.
     *
     * Only sizes with a shelf here are listed, as before — a size priced at
     * this branch and never stocked has no row to count.
     */
    public function index(Request $request, TenantContext $tenant): View
    {
        $q = trim((string) $request->query('q'));

        // `stock` is a BranchInventory, which is branch-scoped and fails
        // closed — so `whereHas('variants.stock')` is already «has a shelf
        // at this branch» with nothing more said.
        $products = Product::query()
            ->whereHas('variants.stock')
            ->when($q !== '', fn ($query) => $query->where(
                fn ($match) => $match->where('title', 'ilike', "%{$q}%")
                    ->orWhereHas('variants', fn ($v) => $v->where('sku', 'ilike', "%{$q}%")),
            ))
            ->with([
                'media',
                'variants' => fn ($v) => $v->whereHas('stock')->orderBy('size_value')->orderBy('sku'),
                'variants.stock',
            ])
            ->orderByDesc('id')
            ->paginate(12)
            ->withQueryString();

        return view('admin.inventory', ['products' => $products, 'q' => $q, 'branch' => $tenant->branch()]);
    }

    public function update(Request $request, TenantContext $tenant): RedirectResponse
    {
        $input = $request->validate([
            'inventory' => ['required', 'integer'],
            'counted' => ['required', 'integer', 'min:0'],
            'low_stock_threshold' => ['nullable', 'integer', 'min:0'],
            'note' => ['nullable', 'string', 'max:200'],
        ]);

        // Found through the model, so the branch scope decides whether this
        // row is even visible. An id from another branch is simply not there.
        $row = BranchInventory::findOrFail($input['inventory']);

        // Counting fewer than are already spoken for is not a count, it is a
        // problem: those units belong to orders. The database would refuse it
        // anyway — this says why, in words, instead of throwing a constraint
        // violation at somebody holding a clipboard.
        if ($input['counted'] < $row->stock_reserved) {
            return redirect()
                ->to($this->backTo($request, $row->variant?->product_id))
                ->withErrors(['counted' => fa_number($row->stock_reserved).' عدد از این سایز برای سفارش‌های ثبت‌شده کنار گذاشته شده؛ شمارش نمی‌تواند کمتر از آن باشد.']);
        }

        DB::transaction(function () use ($row, $input, $request, $tenant) {
            $locked = BranchInventory::whereKey($row->id)->lockForUpdate()->firstOrFail();

            $difference = $input['counted'] - $locked->stock_on_hand;

            if ($difference !== 0) {
                $locked->stock_on_hand = $input['counted'];
                $locked->low_stock_threshold = $input['low_stock_threshold'] ?? $locked->low_stock_threshold;
                $locked->save();

                InventoryMovement::create([
                    'branch_id' => $tenant->id(),
                    'variant_id' => $locked->variant_id,
                    'type' => 'adjustment',
                    'quantity' => $difference,
                    'user_id' => $request->user()->id,
                    'note' => $input['note'] ?: 'Counted in the branch panel.',
                ]);

                return;
            }

            // Only the warning level changed, which is a setting rather than a
            // movement and has nothing to say to the ledger.
            $locked->update(['low_stock_threshold' => $input['low_stock_threshold'] ?? $locked->low_stock_threshold]);
        });

        return redirect()
            ->to($this->backTo($request, $row->variant?->product_id))
            ->with('status', 'موجودی ثبت شد.');
    }

    /**
     * Every size of one shoe, up or down by the same number of pairs.
     *
     * «یک گزینه ای باشه به اسم تغییرات گروهی روی تمام سایزهای اون محصول …
     * تمام سایزهاشو ۲۰ عدد مثلا یا هر عددی که خواستم افزایش یا کاهش بدم» —
     * a delivery of a shoe arrives as so many pairs of each size, and the
     * screen only took one size per press.
     *
     * It is `update()` in a loop and writes exactly what `update()` writes: a
     * locked row, the new `stock_on_hand`, and an `adjustment` movement for
     * the difference — so the ledger still explains every shelf, and a bulk
     * change is told apart from a count by its note, not by a new kind of
     * row. **One transaction for the whole shoe**: half a delivery recorded
     * is worse than none, because nobody can see which half.
     *
     * The rows are the ones the card is showing — the sizes of this product
     * with a shelf at this branch — so the count on the button and the rows
     * written are the same set.
     *
     * **A decrease stops at what orders hold.** Reserved pairs are spoken
     * for and the table's CHECK would refuse anything lower; a size with
     * fewer free pairs than the amount goes down to its reservation (usually
     * nought) instead of failing the whole shoe, and the message says how
     * many sizes that happened to, so «کم کن ۲۰» on a shelf of five is not
     * mistaken for twenty pairs gone.
     */
    public function bulk(Request $request, TenantContext $tenant): RedirectResponse
    {
        // Persian digits, as on the pricing screen: «۲۰» is what gets typed,
        // and `integer` would refuse it.
        $request->merge([
            'amount' => preg_replace('/\D/', '', latin_digits((string) $request->input('amount'))),
        ]);

        $input = $request->validate([
            'product' => ['required', 'integer'],
            'direction' => ['required', 'in:up,down'],
            'amount' => ['required', 'integer', 'min:1', 'max:1000'],
            'note' => ['nullable', 'string', 'max:200'],
        ], [], ['amount' => 'تعداد']);

        $product = Product::findOrFail($input['product']);
        $amount = (int) $input['amount'];
        $up = $input['direction'] === 'up';

        // Branch-scoped through the model: another branch's shelves of the
        // same shoe are not in this list, and are not changed.
        $shelfIds = BranchInventory::query()
            ->whereIn('variant_id', $product->variants()->pluck('id'))
            ->pluck('id');

        if ($shelfIds->isEmpty()) {
            return redirect()
                ->to($this->backTo($request, $product->id))
                ->withErrors(['amount' => 'این کالا در این شعبه هیچ سایزی با موجودی ندارد.']);
        }

        $note = ($input['note'] ?? '') !== ''
            ? $input['note']
            : ($up ? "تغییر گروهی: {$amount} عدد به همه سایزها اضافه شد." : "تغییر گروهی: {$amount} عدد از همه سایزها کم شد.");

        $changed = 0;
        $floored = 0;

        DB::transaction(function () use ($shelfIds, $amount, $up, $note, $request, $tenant, &$changed, &$floored) {
            foreach ($shelfIds as $id) {
                $shelf = BranchInventory::whereKey($id)->lockForUpdate()->firstOrFail();

                $target = $up ? $shelf->stock_on_hand + $amount : $shelf->stock_on_hand - $amount;

                if ($target < $shelf->stock_reserved) {
                    $target = $shelf->stock_reserved;
                    $floored++;
                }

                $difference = $target - $shelf->stock_on_hand;

                if ($difference === 0) {
                    continue;
                }

                // `sellable_stock` is generated by Postgres and never written.
                $shelf->stock_on_hand = $target;
                $shelf->save();

                InventoryMovement::create([
                    'branch_id' => $tenant->id(),
                    'variant_id' => $shelf->variant_id,
                    'type' => 'adjustment',
                    'quantity' => $difference,
                    'user_id' => $request->user()->id,
                    'note' => $note,
                ]);

                $changed++;
            }
        });

        $status = $up
            ? 'به '.fa_number($changed).' سایز «'.$product->title.'» هر کدام '.fa_number($amount).' عدد اضافه شد.'
            : 'از '.fa_number($changed).' سایز «'.$product->title.'» کم شد.';

        if (! $up && $floored > 0) {
            $status .= ' '.fa_number($floored).' سایز کمتر از '.fa_number($amount).' عدد آزاد داشت و تا جایی پایین آمد که سفارش‌ها نگه داشته‌اند.';
        }

        return redirect()->to($this->backTo($request, $product->id))->with('status', $status);
    }

    /**
     * The same page, the same search, and the same shoe in view — a press on
     * the twelfth card should not land somebody back at the top of page one.
     */
    private function backTo(Request $request, ?int $productId): string
    {
        $url = route('admin.inventory', array_filter([
            'q' => $request->query('q'),
            'page' => $request->query('page'),
        ]));

        return $productId ? $url.'#vp-inv-'.$productId : $url;
    }
}
