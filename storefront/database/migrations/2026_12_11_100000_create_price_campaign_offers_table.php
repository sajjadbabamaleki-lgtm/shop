<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * One row per price a dated campaign moved, holding what it was before, so the
 * campaign can put it back by itself when it ends. See PriceCampaign.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('price_campaign_offers', function (Blueprint $table): void {
            $table->id();
            $table->string('campaign', 60)->index();
            $table->string('label', 60);
            $table->foreignId('branch_offer_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('price_before');
            $table->unsignedBigInteger('compare_before')->nullable();
            $table->unsignedBigInteger('price_during');
            $table->timestamp('ends_at')->index();
            $table->timestamp('restored_at')->nullable();
            $table->timestamps();
            $table->unique(['campaign', 'branch_offer_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('price_campaign_offers');
    }
};
