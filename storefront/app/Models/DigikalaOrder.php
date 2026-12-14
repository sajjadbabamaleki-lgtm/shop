<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** An order Digikala took for this shop, which this shop ships itself. */
class DigikalaOrder extends Model
{
    /** Digikala's next steps for a seller-shipped parcel, in the panel's words. */
    public const STEPS = [
        'processing' => 'در حال آماده‌سازی',
        'processed' => 'ارسال شد',
        'full_delivered_to_customer' => 'به مشتری تحویل شد',
    ];

    protected $guarded = [];

    protected function casts(): array
    {
        return ['is_cancelled' => 'boolean', 'cancel_reasons' => 'array', 'seen_at' => 'datetime'];
    }

    public function items(): HasMany
    {
        return $this->hasMany(DigikalaOrderItem::class);
    }

    public function needsAction(): bool
    {
        return ! $this->is_cancelled && in_array($this->next_status, ['processing', 'processed'], true);
    }
}
