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
    protected $fillable = [
        'category_id', 'dk_category_id', 'dk_category_title', 'attributes',
        'package_length', 'package_width', 'package_height', 'package_weight',
        'product_type_id', 'division_id',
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
