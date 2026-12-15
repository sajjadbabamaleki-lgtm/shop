<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Which Digikala section one of this shop's sections becomes, and the answers
 * to the attributes that section asks for — given once, sent with every shoe.
 */
class DigikalaCategoryMap extends Model
{
    /**
     * The general «شناسه کالا» for women's shoes («کفش زنانه پوشاک»). Their
     * panel shows the codes 2720000068494 (made in Iran) and 2710000068495
     * (imported), in that order; the API refused the code and named its own
     * ids instead — «not an element of the valid values: 8162, 8163» — so
     * they are matched in the order both lists were shown (2026-12-15).
     */
    public const GENERAL_IDS = [
        'iranian' => '8162',
        'imported' => '8163',
    ];

    public const ORIGINS = [
        'iranian' => 'تولید داخل (ایرانی)',
        'imported' => 'وارداتی',
    ];

    /** The general id this section sends: the one typed, else its origin's. */
    public function generalId(): string
    {
        $typed = trim((string) $this->general_mefa_id);

        // Every shoe this shop sells is made in Iran, so a section nobody
        // has set is Iranian.
        return $typed !== '' ? $typed : self::GENERAL_IDS[$this->origin ?: 'iranian'];
    }

    protected $fillable = [
        'category_id', 'dk_category_id', 'dk_category_title', 'attributes',
        'package_length', 'package_width', 'package_height', 'package_weight',
        'product_type_id', 'division_id', 'origin', 'general_mefa_id',
    ];

    protected function casts(): array
    {
        return ['attributes' => 'array'];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }
}
