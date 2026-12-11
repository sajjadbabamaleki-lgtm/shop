<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A price a dated campaign moved, and what it was before. See PriceCampaign.
 */
class PriceCampaignOffer extends Model
{
    protected $fillable = [
        'campaign', 'label', 'branch_offer_id', 'price_before', 'compare_before',
        'price_during', 'ends_at', 'restored_at',
    ];

    protected function casts(): array
    {
        return [
            'price_before' => 'integer',
            'compare_before' => 'integer',
            'price_during' => 'integer',
            'ends_at' => 'datetime',
            'restored_at' => 'datetime',
        ];
    }

    public function offer(): BelongsTo
    {
        return $this->belongsTo(BranchOffer::class, 'branch_offer_id')->acrossAllBranches();
    }
}
