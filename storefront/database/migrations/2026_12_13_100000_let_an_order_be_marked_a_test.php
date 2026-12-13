<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * «سفارش تستی» — an order the shop placed itself to try a gateway.
 *
 * Nothing about such an order is different from a customer's: same checkout,
 * same gateway, no mark. So the only way to keep it out of the figures is for
 * somebody to say so, once, on the order screen. The order is never hidden or
 * deleted; it is only left out of the dashboard, the reports and the funnel.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->boolean('is_test')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn('is_test');
        });
    }
};
