<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Digikala refuses a product with neither a general nor an exclusive
 * «شناسه کالا» (general_mefa_id / exclusive_mefa_id). For women's shoes
 * their panel offers two general ids, one for made in Iran and one for
 * imported, so a section records its origin and the id that goes with it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('digikala_category_maps', function (Blueprint $table) {
            $table->string('origin', 16)->nullable();
            $table->string('general_mefa_id', 32)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('digikala_category_maps', function (Blueprint $table) {
            $table->dropColumn(['origin', 'general_mefa_id']);
        });
    }
};
