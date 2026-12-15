<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Digikala refuses a product with no «نوع کالا» (product_type_ids) and no
 * division. Both come from the leaf category; a section picks the usual one
 * and a shoe may pick its own.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('digikala_category_maps', function (Blueprint $table) {
            $table->unsignedBigInteger('product_type_id')->nullable();
            $table->unsignedBigInteger('division_id')->nullable();
        });
        Schema::table('digikala_listings', function (Blueprint $table) {
            $table->unsignedBigInteger('product_type_id')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('digikala_category_maps', function (Blueprint $table) {
            $table->dropColumn(['product_type_id', 'division_id']);
        });
        Schema::table('digikala_listings', function (Blueprint $table) {
            $table->dropColumn('product_type_id');
        });
    }
};
