<?php

namespace Tests\Feature;

use App\Models\Article;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The college-shoes article from the daily SEO run of 2026-12-07: queued a
 * week after the last article already waiting, never on the same day, and
 * carrying no word the shop has ruled out.
 */
class CollegeShoesArticleTest extends TestCase
{
    use RefreshDatabase;

    private const SLUG = 'کفش-کالج-زنانه-با-چه-لباسی-ست-کنیم';

    public function test_it_waits_a_week_after_the_last_queued_article(): void
    {
        $article = Article::where('slug', self::SLUG)->firstOrFail();
        // Only the articles queued before it count: later daily articles are
        // queued around it and must not move the yardstick.
        $before = Article::where('id', '<', $article->id)
            ->where('status', 'published')
            ->max('published_at');

        $this->assertSame('published', $article->status);
        $this->assertTrue($article->published_at->isFuture());
        $this->assertSame(
            now()->parse($before)->addWeek()->toDateTimeString(),
            $article->published_at->toDateTimeString(),
        );
    }

    public function test_it_says_nothing_the_shop_has_ruled_out(): void
    {
        $article = Article::where('slug', self::SLUG)->firstOrFail();

        $this->assertStringNotContainsString('اصل', $article->title.$article->body.$article->excerpt);
        $this->assertDoesNotMatchRegularExpression('/[۰-۹0-9]{3,}\s*تومان/u', $article->body);
        $this->assertStringContainsString('/categories/college', json_encode($article->shop_links, JSON_UNESCAPED_SLASHES));
    }
}
