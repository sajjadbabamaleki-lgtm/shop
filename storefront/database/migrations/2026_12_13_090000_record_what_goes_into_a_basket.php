<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * One row the first time a basket takes a size — the funnel's first step.
 *
 * Until now nothing remembered it: `cart_items` rows are deleted when a size
 * is removed and when the order is placed, so a basket that became an order
 * leaves no trace that it was ever a basket. That makes «how many people put
 * something in a basket» unanswerable from the tables the shop already has.
 *
 * Unique on (cart, variant): adding the same size twice is one intention, and
 * counting it twice would make a shopper pressing «+» look like two shoppers.
 * `product_id` is copied so the «carted, rarely bought» table needs no join
 * through variants.
 *
 * The baskets still holding something are copied in with their own dates, so
 * the page has the abandoned ones from before today; the ones that became
 * orders are gone and cannot be recovered.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('basket_adds', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->constrained()->cascadeOnDelete();
            $table->foreignId('cart_id')->constrained()->cascadeOnDelete();
            $table->foreignId('variant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->timestamp('created_at')->useCurrent();

            $table->unique(['cart_id', 'variant_id']);
            $table->index(['branch_id', 'created_at']);
        });

        DB::statement(<<<'SQL'
            INSERT INTO basket_adds (branch_id, cart_id, variant_id, product_id, created_at)
            SELECT DISTINCT ON (ci.cart_id, ci.variant_id)
                   c.branch_id, ci.cart_id, ci.variant_id, v.product_id, ci.created_at
              FROM cart_items ci
              JOIN carts c ON c.id = ci.cart_id
              JOIN variants v ON v.id = ci.variant_id
             WHERE ci.created_at IS NOT NULL
             ORDER BY ci.cart_id, ci.variant_id, ci.created_at
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('basket_adds');
    }
};
