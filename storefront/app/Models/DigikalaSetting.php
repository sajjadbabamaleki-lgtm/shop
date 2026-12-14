<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * The one row of choices behind «دیجی‌کالا» in the panel.
 */
class DigikalaSetting extends Model
{
    protected $fillable = ['markup_percent', 'warranty_id', 'lead_time', 'shipping_type', 'order_limit'];

    protected function casts(): array
    {
        return ['markup_percent' => 'float', 'warranty_id' => 'integer', 'lead_time' => 'integer', 'order_limit' => 'integer'];
    }

    public static function current(): self
    {
        return self::query()->first() ?? self::query()->create([])->refresh();
    }
}
