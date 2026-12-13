<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBranch;
use App\Models\Concerns\RecordsAudits;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Str;

/**
 * An order at one branch.
 *
 * Branch-scoped like everything else a branch owns, so Shiraz's orders are
 * not reachable from Tehran by quoting a number or an id — §18 over the rows
 * that would hurt most to leak, since these carry a customer's name, phone
 * and address.
 *
 * Audited: §29 wants the changes worth explaining afterwards, and an order
 * moving between statuses, or being cancelled, is exactly that.
 */
class Order extends Model
{
    use BelongsToBranch, HasFactory, RecordsAudits;

    public const PLACED = 'placed';

    public const PAID = 'paid';

    public const SHIPPED = 'shipped';

    public const DELIVERED = 'delivered';

    public const CANCELLED = 'cancelled';

    /**
     * Statuses in which the branch is still holding stock for this order.
     *
     * Placed reserves; paid turns the reservation into a sale. Both of those
     * happen inside PlaceOrder and PayOrder, which are the only places stock
     * moves.
     */
    public const HOLDS_STOCK = [self::PLACED];

    protected $fillable = [
        'branch_id', 'customer_id', 'number', 'status',
        'subtotal', 'discount_total', 'shipping_total', 'grand_total',
        'payment_method', 'payment_status', 'tracking_number',
        'contact_name', 'contact_phone', 'province', 'city', 'address',
        'postal_code', 'note', 'staff_note', 'placed_at', 'paid_at', 'cancelled_at',
        'reservation_released_at',
        'label_print_count', 'label_first_printed_at', 'label_last_printed_at',
        // The fulfilment promise — §2 of the order-management addendum. An
        // estimate and an event are separate columns on purpose: sharing one
        // makes «when we said it would go» and «when it went» the same number,
        // and the shop can no longer tell a kept promise from a broken one.
        'confirmed_at', 'estimated_ship_by', 'actual_shipped_at',
        'estimated_delivery_from', 'estimated_delivery_to', 'actual_delivered_at',
        'is_delayed', 'delay_reason', 'carrier', 'shipping_method_id', 'promise_basis',
        // What an instalment purchase was paid up front and when each
        // instalment falls due — written from the panel, see instalmentPlan().
        'instalment_plan',
        'is_test',
    ];

    protected function casts(): array
    {
        return [
            'confirmed_at' => 'datetime',
            'label_first_printed_at' => 'datetime',
            'label_last_printed_at' => 'datetime',
            'reservation_released_at' => 'datetime',
            'estimated_ship_by' => 'date',
            'actual_shipped_at' => 'datetime',
            'estimated_delivery_from' => 'date',
            'estimated_delivery_to' => 'date',
            'actual_delivered_at' => 'datetime',
            'is_delayed' => 'boolean',
            'is_test' => 'boolean',
            'promise_basis' => 'array',
            'instalment_plan' => 'array',
            'subtotal' => 'integer',
            'discount_total' => 'integer',
            'shipping_total' => 'integer',
            'grand_total' => 'integer',
            'placed_at' => 'datetime',
            'paid_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    /**
     * The most recent attempt to pay, whichever gateway it went to.
     *
     * «مشخص باشه که مشتری من از طریق چه درگاهی … می‌خواسته سفارشش رو پرداخت
     * کنه» — the orders list prints this beside the payment badge, so an
     * order that reached a gateway and never came back paid says which one.
     * The newest row by id: a second attempt after a failed first is the
     * shopper's latest choice.
     */
    public function latestPayment(): HasOne
    {
        return $this->hasOne(Payment::class)->latestOfMany();
    }

    /**
     * Every attempt to pay for it — successful or not.
     *
     * A customer who abandons the gateway and comes back leaves two rows, and
     * both are kept: «چرا این سفارش دو بار پرداخت شد» has an answer only if
     * the failures are on the record too.
     */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    /**
     * The settled instalment payment (اسنپ‌پی or ترب‌پی) behind this order, if there is one.
     *
     * Paid *and* through that gateway: an order that opened an اسنپ‌پی attempt
     * and was then paid by card has a row for each, and only one of them is
     * the money. **An order that has one must not be cancelled on this side
     * alone** — after a settle only their `cancel` reverses the purchase, and
     * a cancel that never reaches them leaves the shopper paying instalments
     * on an order nobody is sending. Every cancel in the panel asks this.
     */
    public function settledInstalment(): ?Payment
    {
        return $this->payments()
            ->whereIn('gateway', Payment::INSTALMENT_GATEWAYS)
            ->where('status', Payment::PAID)
            ->latest('id')
            ->first();
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function getRouteKeyName(): string
    {
        return 'number';
    }

    /**
     * What a customer quotes on the phone.
     *
     * Not derived from the id: an id in a URL says how many orders the shop
     * has taken and makes the next one trivial to guess. Eight characters from
     * an alphabet with no 0/O or 1/I in it, because this gets read aloud.
     */
    public static function newNumber(): string
    {
        do {
            $number = 'VP-'.Str::upper(Str::password(8, symbols: false, numbers: true, letters: true, spaces: false));
            $number = str_replace(['O', '0', 'I', '1', 'L'], ['A', '2', 'B', '3', 'C'], $number);
        } while (self::acrossAllBranches()->where('number', $number)->exists());

        return $number;
    }

    public function isCancellable(): bool
    {
        return in_array($this->status, [self::PLACED], true);
    }

    public function holdsStock(): bool
    {
        return in_array($this->status, self::HOLDS_STOCK, true) && ! $this->reservationLapsed();
    }

    /**
     * Whether this unpaid order's fifteen minutes ran out and its shoes went
     * back on the shop.
     *
     * «تا ۱۵ دقیقه نگه دار منظورم فقط توی سایت بود تو پنل ادمین باید کل
     * اطلاعات بمونه». The order itself is untouched — still «ثبت شد», still
     * unpaid, with its customer, its lines and its attempts — because the shop
     * wants to see who came close to buying what. Only the hold on the shelf
     * is gone. See ExpireUnpaidOrders.
     */
    public function reservationLapsed(): bool
    {
        return $this->status === self::PLACED && $this->reservation_released_at !== null;
    }

    /**
     * The statuses, as a customer reads them.
     *
     * @return array<string, string>
     */
    public static function statusLabels(): array
    {
        return [
            self::PLACED => 'ثبت شد',
            self::PAID => 'پرداخت شد',
            self::SHIPPED => 'ارسال شد',
            self::DELIVERED => 'تحویل شد',
            self::CANCELLED => 'لغو شد',
        ];
    }

    public function statusLabel(): string
    {
        if ($this->reservationLapsed()) {
            return 'پرداخت نشد، رزرو آزاد شد';
        }

        return self::statusLabels()[$this->status] ?? $this->status;
    }

    /**
     * What happened to the money.
     *
     * A separate question from the status, and one the panel used to answer
     * with `paid ? … : 'پرداخت‌نشده'`. `SettleOrder::cancelled` writes
     * **refunded** when it reverses an order that had been paid for, and that
     * two-way branch called it «پرداخت‌نشده» — money that was taken and given
     * back, reported as money that never arrived. A shop reconciling a day's
     * takings cannot tell those apart, and nothing anywhere said which it was.
     *
     * Kept beside `statusLabels()` so the next value somebody writes into this
     * column has one place to be named.
     *
     * @return array<string, string>
     */
    public static function paymentLabels(): array
    {
        return [
            'unpaid' => 'پرداخت‌نشده',
            'paid' => 'پرداخت‌شده',
            'refunded' => 'برگشت‌خورده',
        ];
    }

    public function paymentLabel(): string
    {
        return self::paymentLabels()[$this->payment_status] ?? (string) $this->payment_status;
    }

    /**
     * How it was paid for, in words.
     *
     * `payment_method` holds a token — `cash_on_delivery` is the only one this
     * application writes so far — and the order screen printed it raw, which
     * put an English snake_case word in the middle of a Persian panel. Falls
     * back to the token so a method added later is visible rather than blank.
     *
     * @return array<string, string>
     */
    public static function methodLabels(): array
    {
        return [
            'cash_on_delivery' => 'پرداخت در محل',
            'online' => 'پرداخت اینترنتی',
        ];
    }

    public function methodLabel(): string
    {
        return self::methodLabels()[$this->payment_method] ?? (string) $this->payment_method;
    }

    /**
     * How this order is being sent, and what its delivery costs.
     *
     * **Read off the order, not off the method.** The method is a settings row
     * the shop can rename, reprice or switch off, and an order that asked it
     * afresh would answer today's question about last month's parcel. So the
     * name comes from the relation and the *money* from `shipping_total`,
     * which was fixed when the order was placed.
     *
     * «پس‌کرایه» is a shipping total of zero on a method that collects — which
     * is not the same as free delivery, and is why this cannot be a bare check
     * for zero.
     */
    public function shippingLabel(): string
    {
        $method = $this->shippingMethod;

        if (! $method) {
            return $this->shipping_total > 0 ? toman($this->shipping_total).' تومان' : 'رایگان';
        }

        return $method->isCollect() ? 'پس‌کرایه' : ($this->shipping_total > 0
            ? toman($this->shipping_total).' تومان'
            : 'رایگان');
    }

    /** Which badge the payment wears — reversed money reads like a cancellation. */
    public function paymentTone(): string
    {
        return match ($this->payment_status) {
            'paid' => 'delivered',
            'refunded' => 'cancelled',
            default => 'placed',
        };
    }

    /**
     * Whether this purchase is on instalments rather than paid in one go.
     *
     * «قسطی یا نقدی بوده» is the first question the printed invoice answers,
     * and there are two ways an order comes to be one: the money arrived
     * through اسنپ‌پی, or the shop wrote a plan against it on the order's own
     * screen (an instalment agreed at the counter has no gateway behind it).
     * Asked of the settled payment, not of an attempt — an order that opened
     * an اسنپ‌پی attempt and was then paid by card is a cash order.
     */
    public function isInstalment(): bool
    {
        if ($this->instalmentPlan() !== null) {
            return true;
        }

        return $this->payments()
            ->whereIn('gateway', Payment::INSTALMENT_GATEWAYS)
            ->where('status', Payment::PAID)
            ->exists();
    }

    public function purchaseKindLabel(): string
    {
        return $this->isInstalment() ? 'اقساطی' : 'نقدی';
    }

    /**
     * The plan as it was written, cleaned to one shape: the amount paid up
     * front and the instalments in date order. Null when none was written.
     *
     * Amounts are Rial like every other money column here; dates are
     * `Y-m-d`, which is what the panel's date fields post.
     *
     * @return array{down_payment: int, instalments: list<array{due: string, amount: int}>}|null
     */
    public function instalmentPlan(): ?array
    {
        $plan = $this->instalment_plan;

        if (! is_array($plan)) {
            return null;
        }

        $rows = collect($plan['instalments'] ?? [])
            ->filter(fn ($row) => is_array($row) && ! empty($row['due']))
            ->map(fn (array $row) => ['due' => (string) $row['due'], 'amount' => (int) ($row['amount'] ?? 0)])
            ->sortBy('due')
            ->values()
            ->all();

        $down = (int) ($plan['down_payment'] ?? 0);

        if ($rows === [] && $down === 0) {
            return null;
        }

        return ['down_payment' => $down, 'instalments' => $rows];
    }

    public function shippingMethod(): BelongsTo
    {
        return $this->belongsTo(ShippingMethod::class);
    }

    /**
     * Confirmed and not yet sent — what «تعیین وضعیت سفارش‌ها» lists, and
     * what the orders screen counts at the top until it is empty.
     *
     * «فقط تأیید شدن و ارسال نشدن … هر ۲۴ ساعت هی باید برای ما بیاد بالا که
     * یادمون نره ارسالشون کنیم». Confirmed means the shop pressed «تأیید» or
     * the money arrived — a paid order nobody confirmed by hand is still an
     * order to send. Not sent means not shipped, delivered or cancelled and
     * no handover recorded. An unpaid order whose hold has lapsed is not
     * waiting for a courier.
     */
    /**
     * Orders that count in the figures: everything but those marked
     * «سفارش تستی» on the order screen. Every report, the dashboard and the
     * funnel read through this; operational lists (what to pack, what is
     * waiting) do not, because a test order still has to be dealt with.
     */
    public function scopeCounted(Builder $query): Builder
    {
        return $query->where($query->qualifyColumn('is_test'), false);
    }

    public function scopeAwaitingDispatch(Builder $query): Builder
    {
        return $query
            ->whereIn('status', [self::PLACED, self::PAID])
            ->whereNull('actual_shipped_at')
            ->whereNull('reservation_released_at')
            ->where(fn (Builder $q) => $q->where('status', self::PAID)->orWhereNotNull('confirmed_at'));
    }
}
