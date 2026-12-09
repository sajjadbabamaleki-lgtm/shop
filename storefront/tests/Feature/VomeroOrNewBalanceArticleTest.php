<?php

namespace Tests\Feature;

use App\Models\Article;
use Database\Seeders\BranchSeeder;
use Database\Seeders\CatalogueSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The article that goes with the model pages (2026-12-09): queued on the first
 * free day from tomorrow at 10:00 Tehran, never on a day another article holds,
 * linking only to pages that answer, and carrying no word the shop has ruled
 * out.
 */
class VomeroOrNewBalanceArticleTest extends TestCase
{
    use RefreshDatabase;

    private const SLUG = 'نایک-وومرو-یا-نیوبالانس-۵۳۰-برای-پیاده-روی';

    public function test_it_takes_the_first_free_morning_from_tomorrow(): void
    {
        $article = Article::where('slug', self::SLUG)->firstOrFail();
        $at = $article->published_at->copy()->setTimezone('Asia/Tehran');

        $this->assertSame('published', $article->status);
        $this->assertTrue($article->published_at->isFuture());
        $this->assertSame('10:00', $at->format('H:i'));

        $others = Article::whereKeyNot($article->id)->whereNotNull('published_at')->get()
            ->map(fn (Article $a) => $a->published_at->copy()->setTimezone('Asia/Tehran')->toDateString());
        $this->assertNotContains($at->toDateString(), $others->all(), 'two articles on one day');

        for ($day = now('Asia/Tehran')->addDay()->startOfDay(); $day->toDateString() < $at->toDateString(); $day->addDay()) {
            $this->assertContains($day->toDateString(), $others->all(), 'a free day was skipped: '.$day->toDateString());
        }
    }

    public function test_it_says_nothing_the_shop_has_ruled_out_and_its_links_answer(): void
    {
        $article = Article::where('slug', self::SLUG)->firstOrFail();

        $this->assertStringNotContainsString('اصل', $article->title.$article->body.$article->excerpt);
        $this->assertDoesNotMatchRegularExpression('/تومان/u', $article->body);

        $this->seed([BranchSeeder::class, CatalogueSeeder::class]);

        foreach ($article->shop_links as $link) {
            $this->get($link['path'])->assertOk();
        }
    }
}
