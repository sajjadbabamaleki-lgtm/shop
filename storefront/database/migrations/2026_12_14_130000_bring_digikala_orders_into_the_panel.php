<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Digikala's orders for this shop, copied into the panel.
 *
 * Their own tables and not `orders`: a Digikala order was priced, paid and
 * invoiced by Digikala, and `orders` carries a branch, a basket's arithmetic,
 * payments and CHECK constraints that would all be lies about it. What the two
 * share is the shelf, and that is written through `inventory_movements` like
 * every other sale.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('digikala_orders', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('shipment_id')->unique();
            $table->unsignedBigInteger('dk_order_id')->nullable();
            $table->string('status')->nullable();
            $table->string('status_label')->nullable();
            $table->string('next_status')->nullable();
            $table->boolean('is_cancelled')->default(false);
            $table->string('order_date')->nullable();
            $table->string('promise_date')->nullable();
            $table->string('customer_name')->nullable();
            $table->string('customer_phone')->nullable();
            $table->text('customer_address')->nullable();
            $table->string('customer_postal_code')->nullable();
            $table->string('tracking_code')->nullable();
            $table->unsignedBigInteger('shipping_cost')->default(0);
            $table->json('cancel_reasons')->nullable();
            $table->text('note')->nullable();
            $table->timestamp('seen_at')->nullable();
            $table->timestamps();
        });

        Schema::create('digikala_order_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('digikala_order_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('order_item_id')->unique();
            $table->unsignedBigInteger('dk_variant_id')->nullable();
            $table->foreignId('variant_id')->nullable()->constrained()->nullOnDelete();
            $table->string('title');
            $table->string('size')->nullable();
            $table->string('image_url', 500)->nullable();
            $table->unsignedInteger('count')->default(1);
            $table->unsignedBigInteger('price')->default(0);
            $table->boolean('is_cancelled')->default(false);
            // Pairs taken off central's shelf for this line, so a cancel puts
            // back exactly that and a second pass never takes them twice.
            $table->unsignedInteger('stock_taken')->default(0);
            // The shelf has been asked once. A line it could not cover stays
            // short rather than taking pairs that arrive later for somebody else.
            $table->boolean('stock_settled')->default(false);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('digikala_order_items');
        Schema::dropIfExists('digikala_orders');
    }
};
