<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A section's Digikala attributes are one answer for every shoe in it, and in
 * «بوت و نیم‌بوت» that is false for half of them: a tall boot and an ankle
 * boot, a flat sole and a 10cm stiletto, a zip and an elastic side. This is
 * where one shoe's own answers are kept once somebody has looked at them.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('digikala_listings', function (Blueprint $table): void {
            $table->json('answers')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('digikala_listings', function (Blueprint $table): void {
            $table->dropColumn('answers');
        });
    }
};
