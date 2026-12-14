<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Digikala's «توکن اختصاصی» asks the seller for an RSA public key before it
 * issues anything, and sends what is sensitive locked to it. The private half
 * is made on this server and kept here, encrypted with the app key, so it
 * never travels — not to a chat, a phone, or the Liara panel. The token it
 * unlocks is kept beside it the same way.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('digikala_settings', function (Blueprint $table): void {
            $table->text('private_key')->nullable();
            $table->text('public_key')->nullable();
            $table->text('token')->nullable();
            $table->timestamp('token_saved_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('digikala_settings', function (Blueprint $table): void {
            $table->dropColumn(['private_key', 'public_key', 'token', 'token_saved_at']);
        });
    }
};
