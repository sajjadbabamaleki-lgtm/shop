<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * «اگر یک بار خروجیشو گرفته باشیم … وقتی دوباره میخوایم خروجیشو بگیریم برامون
 * بنویسه که یک بار خروجی گرفته شده که … مرتکب خطا نشیم» (2026-12-03).
 *
 * How many times an order's address label has been printed, and when first
 * and last — so the label, the order screen and the status sheet can say so
 * before the same parcel is labelled and sent twice.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table): void {
            $table->unsignedInteger('label_print_count')->default(0);
            $table->timestamp('label_first_printed_at')->nullable();
            $table->timestamp('label_last_printed_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table): void {
            $table->dropColumn(['label_print_count', 'label_first_printed_at', 'label_last_printed_at']);
        });
    }
};
