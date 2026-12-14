<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * «دیجی‌کالا» — selling the shop's own shoes on Digikala from this panel.
 *
 * Four tables, because there are four separate facts:
 *  - one row of choices (the markup, the warranty, how a parcel leaves);
 *  - which Digikala section each of this shop's sections becomes, with the
 *    attributes that section asks for filled in once rather than per shoe;
 *  - which Digikala brand each brand here is, and whether the shop sells it
 *    as the maker's own goods or declares it non-original;
 *  - what has been sent for each shoe and for each of its sizes.
 *
 * Prices are Rial, like everything else here and like Digikala's own API.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('digikala_settings', function (Blueprint $table): void {
            $table->id();
            // The default buys back a 22% commission: price ÷ (1 − 0.22) ≈ +28%.
            $table->decimal('markup_percent', 5, 2)->default(28);
            $table->unsignedBigInteger('warranty_id')->nullable();
            $table->unsignedSmallInteger('lead_time')->default(2);
            $table->string('shipping_type', 16)->default('seller');
            $table->unsignedSmallInteger('order_limit')->default(2);
            $table->timestamps();
        });

        Schema::create('digikala_category_maps', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('category_id')->unique()->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('dk_category_id');
            $table->string('dk_category_title')->nullable();
            $table->json('attributes')->nullable();
            $table->unsignedSmallInteger('package_length')->default(35);
            $table->unsignedSmallInteger('package_width')->default(22);
            $table->unsignedSmallInteger('package_height')->default(13);
            $table->unsignedInteger('package_weight')->default(900);
            $table->timestamps();
        });

        Schema::create('digikala_brand_maps', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('brand_id')->unique()->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('dk_brand_id');
            $table->string('dk_brand_title')->nullable();
            $table->boolean('original')->default(false);
            $table->timestamps();
        });

        Schema::create('digikala_listings', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('product_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('status', 16)->default('sending');
            $table->unsignedBigInteger('dk_draft_id')->nullable();
            $table->unsignedBigInteger('dk_product_id')->nullable();
            $table->unsignedBigInteger('price_override')->nullable();
            $table->text('note')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('checked_at')->nullable();
            $table->timestamps();
        });

        Schema::create('digikala_listing_sizes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('digikala_listing_id')->constrained()->cascadeOnDelete();
            $table->foreignId('variant_id')->unique()->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('dk_variant_id')->nullable();
            $table->unsignedBigInteger('sent_price')->nullable();
            $table->integer('sent_stock')->nullable();
            $table->text('note')->nullable();
            $table->timestamp('synced_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('digikala_listing_sizes');
        Schema::dropIfExists('digikala_listings');
        Schema::dropIfExists('digikala_brand_maps');
        Schema::dropIfExists('digikala_category_maps');
        Schema::dropIfExists('digikala_settings');
    }
};
