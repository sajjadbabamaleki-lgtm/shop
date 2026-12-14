<?php

namespace Tests\Feature;

use App\Models\Article;
use Database\Seeders\BranchSeeder;
use Database\Seeders\CatalogueSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The Converse All Star article (2026-12-14), queued on the first Saturday,
 * Monday or Wednesday from tomorrow that no article holds.
 */
class ConverseAllStarArticleTest extends TestCase
{
    use RefreshDatabase;

    private const SLUG = 'کانورس-ال-استار-ساق-بلند-یا-ساق-کوتاه';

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
            // Another article is queued in a fresh database, so it 404s here.
            if (str_starts_with($link['path'], '/articles/')) {
                $this->assertTrue(Article::where('slug', substr($link['path'], strlen('/articles/')))->exists(), $link['path']);

                continue;
            }
            $this->get($link['path'])->assertOk();
        }
    }

    public function test_the_wholesale_and_cleaning_articles_link_to_the_model_pages(): void
    {
        $wholesale = array_column(Article::where('slug', 'راهنمای-خرید-عمده-کفش-زنانه-برای-بوتیک')->firstOrFail()->shop_links, 'path');
        $this->assertContains('/wholesale', $wholesale, 'its own links stay');
        $this->assertContains('/brands/converse', $wholesale);
        $this->assertContains('/collections/adidas-samba', $wholesale);
        $this->assertContains('/brands/new-balance', $wholesale);
        $this->assertSame(count($wholesale), count(array_unique($wholesale)));

        $cleaning = array_column(Article::where('slug', 'تمیز-کردن-و-نگهداری-کتونی-و-ونس')->firstOrFail()->shop_links, 'path');
        $this->assertSame(['/categories/sneaker', '/brands/converse', '/collections/adidas-samba', '/collections/white-sneakers'], $cleaning);

        $this->seed([BranchSeeder::class, CatalogueSeeder::class]);
        foreach (array_unique(array_merge($wholesale, $cleaning)) as $path) {
            $this->get($path)->assertOk();
        }
    }
}
