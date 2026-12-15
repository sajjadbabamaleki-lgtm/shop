<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * What has been sent to Digikala for one shoe, and where it stands.
 *
 * sending   → the steps are under way, or stopped part-way (see note)
 * submitted → Digikala has the product and is reviewing it
 * live      → approved, and its sizes are on sale there
 * failed    → Digikala refused a step; `note` carries their words
 */
class DigikalaListing extends Model
{
    public const LABELS = [
        'draft' => 'ارسال نشده',
        'sending' => 'در حال ارسال',
        'submitted' => 'در انتظار تأیید دیجی‌کالا',
        'live' => 'در حال فروش',
        'failed' => 'رد شد',
    ];

    protected $fillable = ['product_id', 'status', 'dk_draft_id', 'dk_product_id', 'price_override', 'note', 'sent_at', 'checked_at', 'answers', 'product_type_id'];

    protected function casts(): array
    {
        return ['sent_at' => 'datetime', 'checked_at' => 'datetime', 'price_override' => 'integer', 'answers' => 'array'];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function sizes(): HasMany
    {
        return $this->hasMany(DigikalaListingSize::class);
    }

    public function label(): string
    {
        return self::LABELS[$this->status] ?? $this->status;
    }
}
