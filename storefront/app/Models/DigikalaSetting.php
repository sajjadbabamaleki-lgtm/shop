<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * The one row of choices behind «دیجی‌کالا» in the panel.
 */
class DigikalaSetting extends Model
{
    protected $hidden = ['private_key', 'token', 'refresh_token'];

    protected $fillable = ['markup_percent', 'warranty_id', 'lead_time', 'shipping_type', 'order_limit'];

    protected function casts(): array
    {
        return [
            'markup_percent' => 'float', 'warranty_id' => 'integer', 'lead_time' => 'integer', 'order_limit' => 'integer',
            // Both encrypted with the app key: a database dump is not the shop's Digikala account.
            'private_key' => 'encrypted', 'token' => 'encrypted', 'refresh_token' => 'encrypted', 'token_saved_at' => 'datetime',
            'access_expires_at' => 'datetime', 'refresh_expires_at' => 'datetime',
        ];
    }

    public static function current(): self
    {
        return self::query()->first() ?? self::query()->create([])->refresh();
    }
}
