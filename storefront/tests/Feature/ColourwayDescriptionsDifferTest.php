<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Support\Seo\PageFacts;
use Database\Seeders\BranchSeeder;
use Database\Seeders\CatalogueSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Two colourways of one shoe must not describe themselves in the same words.
 * Search Console, 2026-12-09: 44 product pages «Duplicate, Google chose
 * different canonical than user», every one a colourway whose supplier
 * description was shared with its siblings.
 */
class ColourwayDescriptionsDifferTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([BranchSeeder::class, CatalogueSeeder::class]);
    }

    private function colourway(string $slug, string $colour, string $description, ?string $seo = null): Product
    {
        $product = Product::create([
            'slug' => $slug,
            'title' => 'کتونی آن رانینگ',
            'short_title' => 'آن رانینگ',
            'description' => $description,
            'seo_description' => $seo,
            'status' => 'active',
            'published_at' => now()->subMinute(),
        ]);

        $product->variants()->create([
            'sku' => 'VP-CWD-'.strtoupper(substr(md5($slug), 0, 8)),
            'size_value' => '38',
            'size_system' => 'EU',
            'display_color' => $colour,
            'color_family' => 'x',
            'status' => 'active',
        ]);

        return $product->load('variants', 'brand');
    }

    public function test_a_shared_supplier_description_is_told_apart_by_colour(): void
    {
        $text = 'کتونی سبک و راحت برای پیاده‌روی روزانه با زیره‌ی نرم.';
        $pink = PageFacts::description($this->colourway('on-pink', 'صورتی', $text));
        $grey = PageFacts::description($this->colourway('on-grey', 'طوسی', $text));

        $this->assertNotSame($pink, $grey);
        $this->assertStringContainsString('صورتی', $pink);
        $this->assertStringContainsString('طوسی', $grey);
        $this->assertStringContainsString('زیره', $pink);
        $this->assertLessThanOrEqual(160, mb_strlen($pink));
    }

    public function test_a_description_that_already_names_its_colour_is_left_alone(): void
    {
        $text = 'کتونی صورتی سبک و راحت.';
        $this->assertSame($text, PageFacts::description($this->colourway('on-pink2', 'صورتی', $text)));
    }

    public function test_the_shops_own_seo_description_is_used_as_written(): void
    {
        $this->assertSame('متن خود فروشگاه', PageFacts::description(
            $this->colourway('on-pink3', 'صورتی', 'متن تأمین‌کننده', 'متن خود فروشگاه')
        ));
    }
}
