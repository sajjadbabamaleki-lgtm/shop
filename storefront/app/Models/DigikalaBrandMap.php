<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Which Digikala brand a brand here is, and whether the shop sells it as the
 * maker's own goods (`original`) or declares it a non-original that resembles
 * it — Digikala's own field for that, `fake` with a `reference_brand_id`.
 */
class DigikalaBrandMap extends Model
{
    protected $fillable = ['brand_id', 'dk_brand_id', 'dk_brand_title', 'original'];

    protected function casts(): array
    {
        return ['original' => 'boolean'];
    }

    public function brand(): BelongsTo
    {
        return $this->belongsTo(Brand::class);
    }
}
