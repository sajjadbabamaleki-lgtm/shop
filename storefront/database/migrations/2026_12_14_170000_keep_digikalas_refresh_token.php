<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Digikala's validation code is not the token: unlocked, it is an
 * authorization code that `/open-api/v1/auth/token` trades for an access
 * token and a refresh token, each with its own expiry. The refresh token is
 * what keeps the shop connected after the access token lapses.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('digikala_settings', function (Blueprint $table): void {
            $table->text('refresh_token')->nullable();
            $table->timestamp('access_expires_at')->nullable();
            $table->timestamp('refresh_expires_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('digikala_settings', function (Blueprint $table): void {
            $table->dropColumn(['refresh_token', 'access_expires_at', 'refresh_expires_at']);
        });
    }
};
