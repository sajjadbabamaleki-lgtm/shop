<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One size of a shoe on Digikala — their variant — and the price and stock
 * last sent for it, so only a change is sent again.
 */
class DigikalaListingSize extends Model
{
    protected $fillable = ['digikala_listing_id', 'variant_id', 'dk_variant_id', 'sent_price', 'sent_stock', 'note', 'synced_at'];

    protected function casts(): array
    {
        return ['synced_at' => 'datetime', 'sent_price' => 'integer', 'sent_stock' => 'integer'];
    }

    public function listing(): BelongsTo
    {
        return $this->belongsTo(DigikalaListing::class, 'digikala_listing_id');
    }

    public function variant(): BelongsTo
    {
        return $this->belongsTo(Variant::class);
    }
}
