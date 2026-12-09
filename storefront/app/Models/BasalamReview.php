<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * A buyer's review from the shop's Basalam stall. Shown to people on the
 * product page under its own heading and never put in the page's JSON-LD:
 * Google counts review markup only for reviews written on the site itself.
 */
class BasalamReview extends Model
{
    protected $fillable = ['basalam_id', 'basalam_product_id', 'star', 'body', 'author', 'reviewed_at'];

    protected $casts = ['reviewed_at' => 'datetime', 'star' => 'integer'];

    /** The reviews of one shoe, if it came from Basalam; none otherwise. */
    public function scopeFor(Builder $query, Product $product): Builder
    {
        if ($product->source !== 'basalam' || blank($product->source_id)) {
            return $query->whereRaw('1 = 0');
        }

        return $query->where('basalam_product_id', (string) $product->source_id)
            ->orderByRaw('body is null')
            ->orderByDesc('reviewed_at');
    }

    /** The first word of the name Basalam shows, which is all this page prints. */
    public function authorName(): string
    {
        $words = preg_split('/\s+/u', trim((string) $this->author)) ?: [];

        return $words[0] ?? '' ?: 'خریدار';
    }

    public function authorInitial(): string
    {
        return mb_substr($this->authorName(), 0, 1);
    }
}
