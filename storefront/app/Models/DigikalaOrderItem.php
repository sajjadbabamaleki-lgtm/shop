<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DigikalaOrderItem extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['is_cancelled' => 'boolean', 'stock_settled' => 'boolean'];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(DigikalaOrder::class, 'digikala_order_id');
    }

    public function variant(): BelongsTo
    {
        return $this->belongsTo(Variant::class);
    }
}
