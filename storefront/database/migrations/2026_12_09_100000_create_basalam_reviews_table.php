<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * What buyers wrote about this shop's shoes on its Basalam stall, copied so a
 * product page can show it to a person. Kept apart from `product_comments` on
 * purpose: those were written here and are what the page tells Google about;
 * these were written somewhere else, and Google's rules for review markup say
 * they must not be passed off as this site's. See BasalamReviews.
 *
 * Keyed to Basalam's product id rather than to a product row, because that is
 * what `products.source_id` already holds for every imported shoe — a review
 * whose shoe is imported later finds it without a second pass.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('basalam_reviews', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('basalam_id')->unique();
            $table->string('basalam_product_id')->index();
            $table->unsignedTinyInteger('star');
            $table->text('body')->nullable();
            $table->string('author')->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('basalam_reviews');
    }
};
