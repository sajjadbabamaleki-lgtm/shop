<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Room for a buying guide under a brand's and a section's grid.
 *
 * `description` and `seo_description` are one sentence each, sized for the
 * line under a search result — and a meta description weighs nothing in
 * ranking. What a search engine reads *on the page* is what ranks it, and a
 * listing page that is forty product names and one sentence says very little
 * about «کتونی نایک زنانه». `seo_body` is the longer text: paragraphs, and
 * questions with their answers, separated by blank lines (`App\Support\Seo\Guide`).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('brands', fn (Blueprint $table) => $table->text('seo_body')->nullable());
        Schema::table('categories', fn (Blueprint $table) => $table->text('seo_body')->nullable());
    }

    public function down(): void
    {
        Schema::table('brands', fn (Blueprint $table) => $table->dropColumn('seo_body'));
        Schema::table('categories', fn (Blueprint $table) => $table->dropColumn('seo_body'));
    }
};
