<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One change to a shoe's name or address in اسنپ‌پی's feed. See FeedWatch. */
class SnappPayFeedChange extends Model
{
    protected $table = 'snapppay_feed_changes';

    public const KINDS = [
        'title' => 'نام عوض شد',
        'link' => 'لینک عوض شد',
        'removed' => 'از لیست بیرون رفت',
    ];

    protected $fillable = ['product_id', 'kind', 'old_value', 'new_value', 'detected_at', 'acknowledged_at', 'acknowledged_by'];

    protected $casts = ['detected_at' => 'datetime', 'acknowledged_at' => 'datetime'];

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function scopeWaiting(Builder $query): Builder
    {
        return $query->whereNull('acknowledged_at');
    }

    public function label(): string
    {
        return self::KINDS[$this->kind] ?? $this->kind;
    }
}
