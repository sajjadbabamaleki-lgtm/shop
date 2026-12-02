<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * «در فروشگاه ببینید» under an article: the shop's own pages it is about.
 *
 * An article's body is plain text, printed escaped, so it cannot carry a link;
 * and a guide that never leads to the shoes it describes sends a reader — and a
 * search engine — nowhere. A list of [label, path] pairs, written in the panel
 * one per line, printed as chips under the text.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('articles', function (Blueprint $table): void {
            $table->json('shop_links')->nullable()->after('tags');
        });
    }

    public function down(): void
    {
        Schema::table('articles', function (Blueprint $table): void {
            $table->dropColumn('shop_links');
        });
    }
};
