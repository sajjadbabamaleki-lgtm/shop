<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\Role;
use App\Models\SnappPayFeedChange;
use App\Models\User;
use Database\Seeders\BranchSeeder;
use Database\Seeders\CatalogueSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/**
 * «لیست اسنپ‌پی»: every change to a shoe's name or address in the feed is
 * written down until somebody marks it told, because اسنپ‌پی's rule is to tell
 * their support before the listing breaks.
 */
class SnappPayFeedWatchTest extends TestCase
{
    use RefreshDatabase;

    private User $staff;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([RolesAndPermissionsSeeder::class, BranchSeeder::class, CatalogueSeeder::class]);
        $this->staff = User::factory()->create();
        $this->staff->roles()->attach(Role::where('slug', Role::ADMIN)->firstOrFail());
        $this->staff = $this->staff->fresh();
    }

    private function fetch(): void
    {
        Cache::flush();
        $this->get('/feeds/snapppay.json')->assertOk();
    }

    public function test_the_first_fetch_only_learns_the_list(): void
    {
        $this->fetch();

        $this->assertSame(0, SnappPayFeedChange::query()->count());
        $this->assertGreaterThan(0, \DB::table('snapppay_feed_entries')->count());
    }

    public function test_a_renamed_shoe_and_a_moved_address_are_written_down(): void
    {
        $this->fetch();

        $product = Product::query()->findOrFail((int) \DB::table('snapppay_feed_entries')->value('product_id'));
        $oldSlug = $product->slug;
        $product->forceFill(['title' => 'کتونی کاملاً تازه', 'slug' => 'brand-new-slug'])->save();

        $this->fetch();

        $kinds = SnappPayFeedChange::query()->where('product_id', $product->id)->pluck('kind')->sort()->values()->all();
        $this->assertSame(['link', 'title'], $kinds);

        $link = SnappPayFeedChange::query()->where('kind', 'link')->firstOrFail();
        $this->assertStringEndsWith('/products/'.$oldSlug, $link->old_value);
        $this->assertStringEndsWith('/products/brand-new-slug', $link->new_value);

        $this->fetch();
        $this->assertSame(2, SnappPayFeedChange::query()->count(), 'the same change was written twice');
    }

    public function test_the_same_shoe_on_another_host_is_not_a_change(): void
    {
        Cache::flush();
        $this->get('https://vikyplus.ir/feeds/snapppay.json')->assertOk();
        Cache::flush();
        $this->get('https://www.vikyplus.ir/feeds/snapppay.json')->assertOk();

        $this->assertSame(0, SnappPayFeedChange::query()->count());
    }

    public function test_a_shoe_that_leaves_the_feed_is_written_down(): void
    {
        $this->fetch();

        $product = Product::query()->findOrFail((int) \DB::table('snapppay_feed_entries')->value('product_id'));
        $product->forceFill(['published_at' => null])->save();

        $this->fetch();

        $this->assertSame('removed', SnappPayFeedChange::query()->where('product_id', $product->id)->value('kind'));
    }

    public function test_the_panel_lists_what_is_waiting_and_marks_it_told(): void
    {
        $this->fetch();
        $product = Product::query()->findOrFail((int) \DB::table('snapppay_feed_entries')->value('product_id'));
        $product->forceFill(['title' => 'نام تازهٔ کفش'])->save();

        // Opening the screen compares at once: no wait for the next fetch.
        $this->actingAs($this->staff, 'web')->get('/admin/snapppay-feed')
            ->assertOk()->assertSee('نام تازهٔ کفش')->assertSee('به پشتیبانی اسنپ‌پی خبر دادم')
            ->assertSee('متن آماده برای پشتیبانی اسنپ‌پی')
            ->assertSee('تغییر نام محصول — نام قبلی:', false)
            ->assertSee('نام جدید: «نام تازهٔ کفش»', false)
            ->assertSee('/feeds/snapppay.json', false);

        $this->actingAs($this->staff, 'web')->get('/admin/orders')->assertOk()->assertSee('هنوز به اسنپ‌پی گفته نشده');

        $this->actingAs($this->staff, 'web')->post('/admin/snapppay-feed/told')->assertRedirect('/admin/snapppay-feed');

        $this->assertSame(0, SnappPayFeedChange::query()->waiting()->count());
        $this->assertSame($this->staff->id, SnappPayFeedChange::query()->value('acknowledged_by'));
        $this->actingAs($this->staff, 'web')->get('/admin/orders')->assertDontSee('هنوز به اسنپ‌پی گفته نشده');
    }
}
