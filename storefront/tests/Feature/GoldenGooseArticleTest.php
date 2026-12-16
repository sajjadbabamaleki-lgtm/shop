<?php

namespace Tests\Feature;

use App\Models\Article;
use Database\Seeders\BranchSeeder;
use Database\Seeders\CatalogueSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The Golden Goose styling article (2026-12-16), queued on the first
 * Saturday, Monday or Wednesday from tomorrow that no article holds, and the
 * two older articles linked to newer pages the same day.
 */
class GoldenGooseArticleTest extends TestCase
{
    use RefreshDatabase;

    private const SLUG = 'کتونی-گلدن-گوس-با-چه-بپوشیم';

    public function test_it_takes_the_first_free_saturday_monday_or_wednesday(): void
    {
        $article = Article::where('slug', self::SLUG)->firstOrFail();
        $at = $article->published_at->copy()->setTimezone('Asia/Tehran');

        $this->assertSame('published', $article->status);
        $this->assertTrue($article->published_at->isFuture());
        $this->assertSame('10:00', $at->format('H:i'));
        $this->assertContains($at->dayOfWeek, [6, 1, 3]);

        $others = Article::whereKeyNot($article->id)->whereNotNull('published_at')->get()
            ->map(fn (Article $a) => $a->published_at->copy()->setTimezone('Asia/Tehran')->toDateString());
        $this->assertNotContains($at->toDateString(), $others->all(), 'two articles on one day');
    }

    public function test_it_says_nothing_the_shop_has_ruled_out_and_its_links_answer(): void
    {
        $article = Article::where('slug', self::SLUG)->firstOrFail();

        $this->assertDoesNotMatchRegularExpression('~(?<!\p{L})اصل(?!\p{L})~u', $article->title.$article->body.$article->excerpt);
        $this->assertDoesNotMatchRegularExpression('/تومان|چرم|جیر|برزنت|کتان/u', $article->body);

        $this->seed([BranchSeeder::class, CatalogueSeeder::class]);

        foreach ($article->shop_links as $link) {
            if (str_starts_with($link['path'], '/articles/')) {
                $this->assertTrue(Article::where('slug', substr($link['path'], strlen('/articles/')))->exists(), $link['path']);

                continue;
            }
            $this->get($link['path'])->assertOk();
        }
    }

    public function test_two_older_articles_gain_links_and_keep_their_own(): void
    {
        $light = array_column(Article::where('slug', 'ست-کردن-کتونی-روشن-با-لباس-روزمره')->firstOrFail()->shop_links, 'path');
        $this->assertContains('/brands/golden-goose', $light, 'its own links stay');
        $this->assertContains('/brands/converse', $light);
        $this->assertContains('/articles/کانورس-ال-استار-ساق-بلند-یا-ساق-کوتاه', $light);
        $this->assertSame(count($light), count(array_unique($light)));

        $size = array_column(Article::where('slug', 'اندازه-گرفتن-درست-سایز-پا-در-خانه')->firstOrFail()->shop_links, 'path');
        $this->assertSame(['/size-guide', '/categories/sneaker', '/categories/boot', '/categories/college'], $size);

        $this->seed([BranchSeeder::class, CatalogueSeeder::class]);
        foreach (array_unique(array_merge($light, $size)) as $path) {
            if (str_starts_with($path, '/articles/')) {
                continue;
            }
            $this->get($path)->assertOk();
        }
    }
}
