<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * What اسنپ‌پی's feed last said about each shoe, and every change to a name or
 * an address since — their academy: «در صورت تغییر نام … لینک … حتماً به
 * پشتیبانی اسنپ‌پی اطلاع دهید». See `App\Support\SnappPay\FeedWatch`.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('snapppay_feed_entries', function (Blueprint $table) {
            $table->unsignedBigInteger('product_id')->primary();
            $table->string('title', 500);
            $table->string('path', 1000);
            $table->timestamps();
        });

        Schema::create('snapppay_feed_changes', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('product_id')->index();
            $table->string('kind', 16); // title, link, removed
            $table->text('old_value')->nullable();
            $table->text('new_value')->nullable();
            $table->timestamp('detected_at');
            $table->timestamp('acknowledged_at')->nullable()->index();
            $table->foreignId('acknowledged_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('snapppay_feed_changes');
        Schema::dropIfExists('snapppay_feed_entries');
    }
};
