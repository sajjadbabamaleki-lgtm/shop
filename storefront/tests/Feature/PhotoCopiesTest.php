<?php

namespace Tests\Feature;

use App\Http\Middleware\MakeSmallPhotosAfterResponse;
use App\Models\Product;
use App\Models\VariantMedia;
use App\Support\Media\SmallPhoto;
use Database\Seeders\BranchSeeder;
use Database\Seeders\CatalogueSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * «حجم تمام عکس های درون سایت رو کم کنی … بدون اینکه ذره ای از کیفیت عکس ها
 * افت کنن». An uploaded photograph gets a phone-sized copy and, when it is
 * much heavier than it needs to be, a full-size one; the page offers both and
 * the original is never touched.
 */
class PhotoCopiesTest extends TestCase
{
    use RefreshDatabase;

    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([BranchSeeder::class, CatalogueSeeder::class]);

        // `public/storage` is a link on the server (`storage:link`); here the
        // test makes the folder it needs and removes it again.
        $this->dir = public_path('storage/vp-photo-test');
        File::ensureDirectoryExists($this->dir);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->dir);

        if (is_dir(public_path('storage')) && ! is_link(public_path('storage')) && File::isEmptyDirectory(public_path('storage'))) {
            rmdir(public_path('storage'));
        }

        parent::tearDown();
    }

    /** A 1200px photograph saved as PNG — the shape of the heaviest files on the live shop. */
    private function pngPhoto(string $name): string
    {
        $source = imagecreatefromjpeg(public_path('assets/img/product/college-lock-cream/1.jpg'));
        $image = imagescale($source, 1200, 1200);
        imagepng($image, $this->dir.'/'.$name);

        return 'storage/vp-photo-test/'.$name;
    }

    private function onTheShoe(string $path): Product
    {
        $product = Product::where('slug', 'new-balance-530')->firstOrFail();
        $product->media()->update(['is_primary' => false, 'position' => 9]);
        VariantMedia::create(['product_id' => $product->id, 'path' => $path, 'position' => 0, 'is_primary' => true]);

        return $product;
    }

    public function test_a_heavy_photograph_gets_two_lighter_copies_and_keeps_its_original(): void
    {
        $path = $this->pngPhoto('shoe.png');
        $before = md5_file(public_path($path));

        $this->assertTrue(SmallPhoto::make($path));

        $small = public_path(SmallPhoto::pathFor($path));
        $full = public_path(SmallPhoto::pathFor($path, 'full'));

        $this->assertSame(SmallPhoto::WIDTH, getimagesize($small)[0]);
        $this->assertSame(1200, getimagesize($full)[0], 'the full copy is never made smaller than the original');
        $this->assertLessThan(filesize(public_path($path)) * 0.5, filesize($full));
        $this->assertSame($before, md5_file(public_path($path)), 'the original was changed');
    }

    /**
     * «بدون اینکه ذره ای از کیفیت افت کنه»: the full copy, compared with the
     * original pixel by pixel, differs by less than one level in 255.
     */
    public function test_the_full_copy_looks_the_same_as_the_original(): void
    {
        $path = $this->pngPhoto('same.png');
        SmallPhoto::make($path);

        $a = imagecreatefrompng(public_path($path));
        $b = imagecreatefromwebp(public_path(SmallPhoto::pathFor($path, 'full')));
        $total = 0;
        $n = 0;

        for ($x = 0; $x < 1200; $x += 3) {
            for ($y = 0; $y < 1200; $y += 3) {
                $p = imagecolorat($a, $x, $y);
                $q = imagecolorat($b, $x, $y);

                foreach ([16, 8, 0] as $shift) {
                    $total += abs(($p >> $shift & 255) - ($q >> $shift & 255));
                    $n++;
                }
            }
        }

        $this->assertLessThan(1.0, $total / $n);
    }

    public function test_the_card_and_the_product_page_offer_the_copies(): void
    {
        $path = $this->pngPhoto('card.png');
        $product = $this->onTheShoe($path);
        SmallPhoto::make($path);

        $small = asset(SmallPhoto::pathFor($path));
        $full = asset(SmallPhoto::pathFor($path, 'full'));

        $this->get('/products')->assertOk()
            ->assertSee('src="'.$full.'" srcset="'.$small.' 640w, '.$full.' 1200w" sizes="(min-width: 768px) 200px, 46vw"', false)
            ->assertDontSee('src="'.asset($path).'"', false);

        $this->get('/products/'.$product->slug)->assertOk()->assertSee($full, false);
    }

    public function test_a_photograph_without_copies_is_drawn_exactly_as_before(): void
    {
        $path = $this->pngPhoto('plain.png');
        $this->onTheShoe($path);

        $this->get('/products')->assertOk()
            ->assertSee('<img src="'.asset($path).'" alt=', false);
    }

    public function test_the_backlog_is_made_after_the_response_and_by_command(): void
    {
        $first = $this->pngPhoto('one.png');
        $this->onTheShoe($first);

        config(['storefront.small_photos' => true]);
        Cache::flush();

        $this->get('/products')->assertOk();
        $this->assertFileExists(public_path(SmallPhoto::pathFor($first)));
        $this->assertTrue(Cache::has(MakeSmallPhotosAfterResponse::DONE_KEY) === false);

        $second = $this->pngPhoto('two.png');
        $this->onTheShoe($second);
        Artisan::call('photos:small');

        $this->assertFileExists(public_path(SmallPhoto::pathFor($second)));
        $this->assertStringContainsString('1 small copies made', Artisan::output());
    }

    public function test_deleting_a_photograph_in_the_panel_deletes_its_copies(): void
    {
        $path = $this->pngPhoto('gone.png');
        SmallPhoto::make($path);
        SmallPhoto::forget($path);

        $this->assertFileDoesNotExist(public_path(SmallPhoto::pathFor($path)));
        $this->assertFileDoesNotExist(public_path(SmallPhoto::pathFor($path, 'full')));
    }
}
