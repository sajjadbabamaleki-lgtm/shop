<?php

namespace Tests\Feature;

use App\Models\BasalamReview;
use App\Models\Branch;
use App\Models\Product;
use App\Support\Reviews\BasalamReviews;
use App\Support\Tenancy\TenantContext;
use Database\Seeders\BranchSeeder;
use Database\Seeders\CatalogueSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * The stall's Basalam reviews: copied by the shape the service really answers
 * (measured 2026-12-09), shown on the shoe they were written about, and kept
 * out of the JSON-LD, which Google reads as this site's own reviews.
 */
class BasalamReviewsTest extends TestCase
{
    use RefreshDatabase;

    private Product $shoe;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([BranchSeeder::class, CatalogueSeeder::class]);
        app(TenantContext::class)->set(Branch::central());

        $this->shoe = Product::query()->where('status', 'active')->firstOrFail();
        $this->shoe->forceFill(['source' => 'basalam', 'source_id' => '51930761'])->save();
    }

    private function review(int $id, string $product, int $star, ?string $text, bool $public = true): array
    {
        return [
            'id' => $id, 'productId' => $product, 'star' => $star, 'description' => $text,
            'isPublic' => $public, 'createdAt' => '2026-12-06T23:42:42',
            'user' => ['name' => 'سارا رضائی'], 'product' => ['id' => (int) $product, 'title' => 'x'],
        ];
    }

    private function serve(array ...$pages): void
    {
        $sequence = Http::sequence();
        foreach ($pages as $i => $reviews) {
            $sequence->push(['reviews' => $reviews, 'has_next' => $i < count($pages) - 1]);
        }
        Http::fake(['review.basalam.com/*' => $sequence]);
    }

    public function test_it_walks_every_page_and_keeps_only_public_reviews(): void
    {
        $this->serve(
            [$this->review(1, '51930761', 5, 'از همه نظر عالی'), $this->review(2, '51930761', 4, null)],
            [$this->review(3, '999', 5, 'خوب'), $this->review(4, '51930761', 1, 'بد', false)],
        );

        $result = app(BasalamReviews::class)->run();

        $this->assertSame(3, $result['seen']);
        $this->assertSame([1, 2, 3], BasalamReview::orderBy('basalam_id')->pluck('basalam_id')->all());
        Http::assertSent(fn ($r) => str_contains($r->url(), '/vendor/1583151/reviews') && str_contains($r->url(), 'offset=10'));
    }

    public function test_a_review_gone_from_basalam_goes_from_here_but_not_after_a_failed_walk(): void
    {
        BasalamReview::create(['basalam_id' => 9, 'basalam_product_id' => '51930761', 'star' => 5, 'body' => 'قدیمی']);

        Http::fake(['review.basalam.com/*' => Http::sequence()
            ->push('down', 502)
            ->push(['reviews' => [$this->review(1, '51930761', 5, 'تازه')], 'has_next' => false])]);
        try {
            app(BasalamReviews::class)->run();
        } catch (\RuntimeException) {
        }
        $this->assertTrue(BasalamReview::where('basalam_id', 9)->exists());

        app(BasalamReviews::class)->run();
        $this->assertFalse(BasalamReview::where('basalam_id', 9)->exists());
    }

    public function test_the_shoe_page_shows_its_reviews_to_people_and_not_to_google(): void
    {
        BasalamReview::create(['basalam_id' => 1, 'basalam_product_id' => '51930761', 'star' => 5,
            'body' => 'از همه نظر عالی پاسخگو', 'author' => 'سارا رضائی', 'reviewed_at' => now()]);
        BasalamReview::create(['basalam_id' => 2, 'basalam_product_id' => '777', 'star' => 5, 'body' => 'کفش دیگری']);

        $html = $this->get(route('product', $this->shoe))->assertOk()->getContent();

        $this->assertStringContainsString('نظر خریداران ما در باسلام', $html);
        $this->assertStringContainsString('از همه نظر عالی پاسخگو', $html);
        $this->assertStringContainsString('سارا', $html);
        $this->assertStringNotContainsString('رضائی', $html, 'only the first word of a name is printed');
        $this->assertStringNotContainsString('کفش دیگری', $html);
        $this->assertStringContainsString('href="https://basalam.com/viky-plus/product/51930761"', $html, 'the reader can check the review where it was written');
        $this->assertStringContainsString('دیدن همین نظرها در باسلام', $html);

        preg_match_all('~<script type="application/ld\+json">(.*?)</script>~s', $html, $blocks);
        $this->assertNotEmpty($blocks[1]);
        foreach ($blocks[1] as $json) {
            $this->assertStringNotContainsString('از همه نظر عالی', $json);
            $this->assertStringNotContainsString('aggregateRating', $json);
        }
    }

    public function test_a_shoe_without_basalam_reviews_draws_no_basalam_panel(): void
    {
        $this->get(route('product', $this->shoe))->assertOk()->assertDontSee('نظر خریداران ما در باسلام');
    }
}
