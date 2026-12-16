<?php

namespace Tests\Feature;

use App\Models\Article;
use Database\Seeders\BranchSeeder;
use Database\Seeders\CatalogueSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The Samba styling article (2026-12-10), queued on the first Saturday,
 * Monday or Wednesday from tomorrow that no article holds, and the two older
 * articles linked to the pages that came after them.
 */
class SambaStylingArticleTest extends TestCase
{
    use RefreshDatabase;

    private const SLUG = 'آدیداس-سامبا-را-با-چه-بپوشیم';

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

        for ($day = now('Asia/Tehran')->addDay()->startOfDay(); $day->toDateString() < $at->toDateString(); $day->addDay()) {
            if (in_array($day->dayOfWeek, [6, 1, 3], true)) {
                $this->assertContains($day->toDateString(), $others->all(), 'a free article day was skipped: '.$day->toDateString());
            }
        }
    }

    public function test_it_says_nothing_the_shop_has_ruled_out_and_its_links_answer(): void
    {
        $article = Article::where('slug', self::SLUG)->firstOrFail();

        $this->assertDoesNotMatchRegularExpression('~(?<!\p{L})اصل(?!\p{L})~u', $article->title.$article->body.$article->excerpt);
        $this->assertDoesNotMatchRegularExpression('/تومان|چرم|جیر/u', $article->body);

        $this->seed([BranchSeeder::class, CatalogueSeeder::class]);

        foreach ($article->shop_links as $link) {
            $this->get($link['path'])->assertOk();
        }
    }

    public function test_the_jordan_article_gains_the_two_model_pages_and_keeps_its_own(): void
    {
        $paths = array_column(Article::where('slug', 'جردن-وان-ساق-کوتاه-یا-ساق-بلند')->firstOrFail()->shop_links, 'path');

        $this->assertContains('/brands/jordan', $paths);
        $this->assertContains('/collections/jordan-1-low', $paths);
        $this->assertContains('/collections/jordan-1-high', $paths);
        $this->assertSame(count($paths), count(array_unique($paths)));
    }

    public function test_the_winter_article_gets_the_boots(): void
    {
        $paths = array_column(Article::where('slug', 'نگهداری-از-کفش-چرم-در-زمستان')->firstOrFail()->shop_links ?? [], 'path');

        $this->assertSame(['/categories/boot', '/collections/ankle-boots', '/collections/long-boots'], $paths);
    }

    public function test_the_light_sneaker_and_foot_size_articles_gain_their_pages(): void
    {
        $light = array_column(Article::where('slug', 'ست-کردن-کتونی-روشن-با-لباس-روزمره')->firstOrFail()->shop_links, 'path');
        $this->assertContains('/brands/new-balance', $light);
        $this->assertContains('/collections/white-sneakers', $light);
        $this->assertSame(count($light), count(array_unique($light)));

        $size = array_column(Article::where('slug', 'اندازه-گرفتن-درست-سایز-پا-در-خانه')->firstOrFail()->shop_links, 'path');
        // Later runs add more pages to it; these two must stay first.
        $this->assertSame(['/size-guide', '/categories/sneaker'], array_slice($size, 0, 2));

        $this->seed([BranchSeeder::class, CatalogueSeeder::class]);
        // A link to another article is left out: in a fresh database the
        // articles it names are queued for days to come, so they 404 here.
        foreach (array_merge($light, $size) as $path) {
            if (str_starts_with($path, '/articles/')) {
                continue;
            }
            $this->get($path)->assertOk();
        }
    }

    public function test_the_light_sneaker_and_vomero_articles_gain_the_newer_pages(): void
    {
        $light = array_column(Article::where('slug', 'ست-کردن-کتونی-روشن-با-لباس-روزمره')->firstOrFail()->shop_links, 'path');
        $this->assertContains('/articles/'.self::SLUG, $light);
        $this->assertSame(count($light), count(array_unique($light)));

        $walk = array_column(Article::where('slug', 'نایک-وومرو-یا-نیوبالانس-۵۳۰-برای-پیاده-روی')->firstOrFail()->shop_links, 'path');
        $this->assertContains('/collections/nike-vomero', $walk, 'its own links stay');
        $this->assertContains('/collections/sport-sneakers', $walk);
        $this->assertContains('/installments', $walk);
        $this->assertSame(count($walk), count(array_unique($walk)));

        $this->seed([BranchSeeder::class, CatalogueSeeder::class]);
        foreach (['/collections/sport-sneakers', '/installments'] as $path) {
            $this->get($path)->assertOk();
        }
    }
}
