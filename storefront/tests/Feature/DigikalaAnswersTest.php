<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Category;
use App\Models\DigikalaCategoryMap;
use App\Models\DigikalaListing;
use App\Models\Product;
use App\Models\Role;
use App\Models\User;
use App\Support\Digikala\Attributes;
use App\Support\Digikala\ReadFromProduct;
use App\Support\Digikala\Siblings;
use App\Support\Tenancy\TenantContext;
use Database\Seeders\BranchSeeder;
use Database\Seeders\CatalogueSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Each shoe answers Digikala from its own words before the section's.
 *
 * The descriptions here are the live boots', read from the shop on
 * 2026-12-15, and the attributes are the ones Digikala's «بوت زنانه» asked
 * for that day — the panel's own screenshots. A rule that reads them wrong
 * sends a tall boot as an ankle boot to a marketplace that refuses for less.
 */
class DigikalaAnswersTest extends TestCase
{
    use RefreshDatabase;

    private const UPPER = 1;

    private const SOLE = 2;

    private const HEEL = 3;

    private const SHAFT = 4;

    private const USE = 5;

    private const CLOSING = 6;

    private const KIND = 7;

    private const COUNTRY = 8;

    private const BRAND_COUNTRY = 9;

    private const WEIGHT = 10;

    private function definitions(): array
    {
        $upper = ['جیر طبیعی', 'جیر', 'پلی اورتان', 'پلی استر', 'پلاستیک', 'چرم مصنوعی', 'مواد مصنوعی', 'کتان', 'پارچه', 'چرم طبیعی', 'لاستیک', 'پارچه مش', 'نبوک', 'EVA (اتیلن-وینیل استات)', 'سوییت'];
        $sole = ['نیولایت', 'تانیت', 'چرم طبیعی', 'رزین', 'ویبرام', 'ترموپلاستیک پلی اورتان (TPU)', 'اتیلن وینیل استات (EVA)', 'پلی اورتان (PU)', 'پی‌وی‌سی', 'چرم مصنوعی', 'لاستیک'];

        $list = fn (array $words, int $from) => array_combine(range($from, $from + count($words) - 1), $words);

        return [
            ['id' => self::UPPER, 'title' => 'جنس رویه کفش', 'type' => 'checkbox', 'required' => true, 'values' => $list($upper, 100)],
            ['id' => self::SOLE, 'title' => 'جنس زیره', 'type' => 'checkbox', 'required' => true, 'values' => $list($sole, 200)],
            ['id' => self::HEEL, 'title' => 'ارتفاع پاشنه', 'type' => 'select', 'required' => true, 'values' => [300 => 'بدون پاشنه', 301 => '۱ تا ۳ سانتی‌متر', 302 => '۳ تا ۵ سانتی‌متر', 303 => '۵ تا ۷ سانتی‌متر', 304 => 'بیشتر از ۷ سانتی‌متر']],
            ['id' => self::SHAFT, 'title' => 'ارتفاع ساق', 'type' => 'text', 'required' => true, 'values' => []],
            ['id' => self::USE, 'title' => 'مورد استفاده', 'type' => 'checkbox', 'required' => true, 'values' => [500 => 'اسپرت', 501 => 'روزمره', 502 => 'اداری و رسمی', 503 => 'مجلسی و مهمانی']],
            ['id' => self::CLOSING, 'title' => 'نحوه بسته شدن کفش', 'type' => 'select', 'required' => true, 'values' => [600 => 'بندی', 601 => 'زیپی', 602 => 'کشی', 603 => 'چسبی']],
            ['id' => self::KIND, 'title' => 'نوع بوت زنانه', 'type' => 'checkbox', 'required' => true, 'values' => [700 => 'بوت تخت', 701 => 'بوت برفی', 702 => 'بوت بارانی', 703 => 'بوت پاشنه‌دار', 704 => 'بوت لژدار']],
            ['id' => self::COUNTRY, 'title' => 'کشور تولیدکننده', 'type' => 'select', 'required' => false, 'values' => [800 => 'ایران', 801 => 'چین', 802 => 'ترکیه']],
            ['id' => self::BRAND_COUNTRY, 'title' => 'کشور مبدا برند', 'type' => 'select', 'required' => false, 'values' => [900 => 'ایران', 901 => 'اسپانیا']],
            ['id' => self::WEIGHT, 'title' => 'وزن کفش (یک لنگه)', 'type' => 'text', 'required' => true, 'values' => []],
        ];
    }

    private function read(string $title, string $description): array
    {
        return ReadFromProduct::answers(new Product(['title' => $title, 'description' => $description]), $this->definitions());
    }

    public function test_a_tall_boot_on_a_platform_with_a_pu_sole(): void
    {
        $answers = $this->read('بوت بلند سربازی چیتاک مشکی', 'بوت زنانه ساق‌بلند ویکی، تولید ایران، با رویه چرم صنعتی مشکی و زیره سبک و راحت PU است. لژ ۵ سانتی‌متری این مدل برای کسانی مناسب است که ظاهر کفش‌های لژدار را می‌پسندند و به سبک بودن زیره هم اهمیت می‌دهند.
بندهای جلوی ساق امکان تنظیم میزان جمع‌شدن رویه دور پا و ساق را فراهم می‌کنند و زیپ کناری، پوشیدن و درآوردن بوت را آسان‌تر می‌کند. طراحی ساق‌بلند و زیره حجیم آن با پالتو، کاپشن، دامن و شلوار جذب هماهنگ می‌شود و برای استایل‌های اسپرت و کژوال انتخاب مناسبی است.');

        $this->assertSame([105], $answers[self::UPPER], 'چرم صنعتی is their چرم مصنوعی, and nothing else');
        $this->assertSame([207], $answers[self::SOLE], 'PU, and not the upper\'s leather');
        $this->assertSame(302, $answers[self::HEEL], 'a 5cm platform');
        $this->assertSame('ساق بلند', $answers[self::SHAFT]);
        $this->assertSame(601, $answers[self::CLOSING], 'a zip, though it has laces too');
        $this->assertSame([704], $answers[self::KIND], 'a platform, not a heel');
        $this->assertSame([500, 501], $answers[self::USE]);
        $this->assertSame(800, $answers[self::COUNTRY]);
        $this->assertArrayNotHasKey(self::BRAND_COUNTRY, $answers);
        $this->assertArrayNotHasKey(self::WEIGHT, $answers, 'nothing says how much it weighs, so nothing is made up');
    }

    public function test_a_heeled_ankle_boot_whose_sole_and_heel_share_one_material(): void
    {
        $answers = $this->read('بوت چادری قهوه ای', 'عکس‌های این محصول اختصاصی‌اند و توسط مجموعه ویکی پلاس از خودِ کفش‌های موجود در فروشگاه عکاسی شده‌اند.
بوت زنانه نیم‌ساق ویکی، تولید ایران، با رویه سوییت و زیره و پاشنه PVC است. این مدل دارای پاشنه پهن ۵ سانتی‌متری و ساق چین‌دار با طراحی آزاد است.
این مدل با پالتو، مانتو، دامن، شلوار جین و شلوار جذب به‌خوبی ست می‌شود و برای استایل‌های روزمره و نیمه‌رسمی پاییزی و زمستانی مناسب است.');

        $this->assertSame([114], $answers[self::UPPER]);
        $this->assertSame([208], $answers[self::SOLE], '«زیره و پاشنه PVC» is a PVC sole');
        $this->assertSame(302, $answers[self::HEEL]);
        $this->assertSame('نیم ساق', $answers[self::SHAFT]);
        $this->assertSame([703], $answers[self::KIND]);
        $this->assertSame([501, 502], $answers[self::USE]);
        $this->assertArrayNotHasKey(self::CLOSING, $answers, 'it does not say how it closes');
    }

    public function test_an_upper_of_two_materials_and_a_stiletto(): void
    {
        $two = $this->read('بوت پاشنه چروک نسکافه ای', 'بوت زنانه نیم‌ساق ویکی، تولید ایران، با رویه ترکیبی از سوییت (جیر مصنوعی) و چرم صنعتی و زیره دافوس است. این مدل دارای پاشنه پهن ۵ سانتی‌متری بوده است.');
        $this->assertSame([105, 114], $two[self::UPPER], 'suede-look and synthetic leather, and not natural suede');
        $this->assertArrayNotHasKey(self::SOLE, $two, 'دافوس is none of their soles');

        $stiletto = $this->read('بوت پاشنه لوبوتین پارامیس مشکی', 'نیم‌بوت زنانه ویکی، تولید ایران، با رویه چرم صنعتی، زیره دافوس و پاشنه سوزنی ۱۰ سانتی‌متری است. دارای پنجه نوک‌تیز و زیپ کناری برای پوشیدن آسان‌تر.
طراحی ساده و شیک این مدل برای مهمانی، مجالس و استایل‌های رسمی مناسب است.');
        $this->assertSame(304, $stiletto[self::HEEL]);
        $this->assertSame([703], $stiletto[self::KIND]);
        $this->assertSame('نیم ساق', $stiletto[self::SHAFT]);
        $this->assertSame([502, 503], $stiletto[self::USE]);
    }

    public function test_a_flat_tall_boot_and_an_elastic_ankle_boot(): void
    {
        $zara = $this->read('چکمه  زارا کش‌دار مشکی', 'چکمه ساق‌بلند زنانه ویکی، تولید ایران، با رویه چرم صنعتی و زیره لاستیکی است. دارای کش پهن وارداتی در کنار ساق برای انعطاف بیشتر و زیپ وارداتی برای پوشیدن آسان‌تر.
طراحی ساده، رنگ مشکی، پنجه گرد و پاشنه کوتاه و پهن، این مدل را برای استفاده روزمره و استایل‌های پاییزی و زمستانی مناسب کرده است.');
        $this->assertSame([210], $zara[self::SOLE]);
        $this->assertSame(301, $zara[self::HEEL], 'a short heel, the lowest band that has one');
        $this->assertSame([700], $zara[self::KIND]);
        $this->assertSame(601, $zara[self::CLOSING], 'zip before elastic');

        $elastic = $this->read('بوت نیم‌ساق کشی دو متریال کرم', 'بوت نیم‌ساق کرم با طراحی مینیمال و کش بافت کرم، مناسب استایل‌های روزمره و پاییزی.
نوع ساق: نیم‌ساق
نوع بسته‌شدن: کشی و بدون بند');
        $this->assertSame(602, $elastic[self::CLOSING], '«کشی و بدون بند» is elastic, and not laced');
        $this->assertSame('نیم ساق', $elastic[self::SHAFT]);
        $this->assertArrayNotHasKey(self::HEEL, $elastic);
    }

    public function test_a_plain_material_question_is_the_upper_and_not_the_sole(): void
    {
        $plain = [['id' => 20, 'title' => 'جنس', 'type' => 'checkbox', 'required' => true, 'values' => [2000 => 'پلی اورتان', 2001 => 'چرم مصنوعی', 2002 => 'پارچه']]];
        $answers = ReadFromProduct::answers(new Product(['title' => 'کتونی', 'description' => 'با رویه چرم صنعتی و زیره PU.']), $plain);

        $this->assertSame([2001], $answers[20]);
    }

    public function test_a_medical_insole_is_read_off_the_shoe_and_beats_the_sections_plain_one(): void
    {
        $insole = [['id' => 30, 'title' => 'ویژگی کفی کفش', 'type' => 'checkbox', 'required' => true, 'values' => [3000 => 'ساده', 3001 => 'طبی', 3002 => 'قابل تعویض']]];

        $this->assertSame([3001], ReadFromProduct::answers(new Product(['title' => 'کتونی طبی', 'description' => 'راحت و سبک.']), $insole)[30]);
        $this->assertSame([3001], ReadFromProduct::answers(new Product(['title' => 'کتونی', 'description' => 'کفی طبی و زیره PU.']), $insole)[30]);
        $this->assertArrayNotHasKey(30, ReadFromProduct::answers(new Product(['title' => 'کتونی', 'description' => 'رویه پارچه.']), $insole));
    }

    public function test_a_free_field_named_some_other_way_is_still_read_as_text(): void
    {
        $defs = Attributes::flatten(['data' => ['category_group_attributes' => [['attributes' => [
            40 => ['id' => 40, 'title' => 'ارتفاع ساق', 'type' => 'input', 'required' => false, 'values' => []],
        ]]]]]);

        $this->assertSame('text', $defs[0]['type']);
        $this->assertSame('ساق بلند', ReadFromProduct::answers(new Product(['title' => 'جردن ساق بلند کرم گرید A']), $defs)[40]);
    }

    public function test_an_option_with_two_names_is_found_by_either(): void
    {
        $sole = [['id' => 50, 'title' => 'جنس زیره', 'type' => 'checkbox', 'required' => true, 'values' => [5000 => 'رابر - لاستیک', 5001 => 'پی‌وی‌سی', 5002 => 'پلی اورتان (PU)']]];

        $this->assertSame([5000], ReadFromProduct::answers(new Product(['title' => 'جردن', 'description' => 'رویه چرم مصنوعی، زیره لاستیک عطری.']), $sole)[50]);
        $this->assertSame([5000], ReadFromProduct::answers(new Product(['title' => 'جردن', 'description' => 'زیره‌ی لاستیکی و سبک']), $sole)[50]);
        $this->assertSame([5001], ReadFromProduct::answers(new Product(['title' => 'ونس', 'description' => 'زیره PVC']), $sole)[50]);
    }

    public function test_the_care_sentence_is_the_shops_own(): void
    {
        $defs = [
            ['id' => 60, 'title' => 'نگهداری', 'type' => 'text', 'required' => false, 'values' => []],
            ['id' => 61, 'title' => 'جنس', 'type' => 'checkbox', 'required' => true, 'values' => [6100 => 'چرم مصنوعی', 6101 => 'پارچه']],
            ['id' => 62, 'title' => 'جنس زیره', 'type' => 'checkbox', 'required' => true, 'values' => [6200 => 'رابر - لاستیک', 6201 => 'چرم مصنوعی']],
        ];
        $shoe = new Product([
            'title' => 'جردن ساق بلند کرم گرید A',
            'material' => 'جنس زیره: لاستیک عطری جنس رویه: چرم مصنوعی',
            'care_instructions' => 'با دستمال نرم و مرطوب تمیز کنید.',
        ]);
        $answers = ReadFromProduct::answers($shoe, $defs);

        $this->assertSame('با دستمال نرم و مرطوب تمیز کنید.', $answers[60]);
        $this->assertSame([6100], $answers[61]);
        $this->assertSame([6200], $answers[62]);
    }

    public function test_the_shoes_own_answer_beats_its_words_and_its_words_beat_the_section(): void
    {
        $product = new Product(['title' => 'چکمه بلند', 'description' => 'با رویه چرم صنعتی و زیره لاستیکی.']);
        $section = new DigikalaCategoryMap(['attributes' => ['2' => [209], '10' => '450']]);
        $definitions = $this->definitions();

        $answers = Attributes::for($product, $section, $definitions);
        $this->assertSame(['value' => [210], 'from' => 'text'], $answers[self::SOLE]);
        $this->assertSame(['value' => '450', 'from' => 'section'], $answers[self::WEIGHT]);
        $this->assertSame(['value' => null, 'from' => null], $answers[self::CLOSING]);
        $this->assertContains('نحوه بسته شدن کفش', Attributes::missing($definitions, $answers));

        $own = new DigikalaListing(['answers' => ['2' => [209], '6' => 601]]);
        $answers = Attributes::for($product, $section, $definitions, $own);
        $this->assertSame(['value' => [209], 'from' => 'shoe'], $answers[self::SOLE]);
        $this->assertSame(['value' => 601, 'from' => 'shoe'], $answers[self::CLOSING]);
    }

    public function test_the_shoes_page_shows_each_answer_and_where_it_came_from_and_saves_corrections(): void
    {
        $this->seed([RolesAndPermissionsSeeder::class, BranchSeeder::class, CatalogueSeeder::class]);
        app(TenantContext::class)->set(Branch::central());
        $staff = User::factory()->create();
        $staff->roles()->attach(Role::where('slug', Role::ADMIN)->firstOrFail());

        $shoe = Product::query()->whereHas('categories')->with('categories')->firstOrFail();
        $shoe->forceFill(['description' => 'چکمه ساق‌بلند با رویه چرم صنعتی و زیره لاستیکی و زیپ.'])->save();
        DigikalaCategoryMap::query()->create(['category_id' => $shoe->categories->first()->id, 'dk_category_id' => 7001, 'attributes' => []]);

        config(['services.digikala.token' => 'test-token']);
        Http::preventStrayRequests();
        Http::fake(['*/product-creation/attributes/7001' => Http::response(['status' => 'ok', 'data' => ['category_group_attributes' => [
            ['attributes' => collect($this->definitions())->keyBy('id')->map(fn ($a) => $a + ['values' => []])->map(fn ($a) => [
                'id' => $a['id'], 'title' => $a['title'], 'type' => $a['type'], 'required' => $a['required'],
                'values' => collect($a['values'])->map(fn ($t) => ['text' => $t])->all(),
            ])->all()],
        ]]]),
            '*/product-creation/category/7001/validation' => Http::response(['status' => 'ok', 'data' => ['bind' => [
                'category_product_types' => [['value' => '301', 'text' => 'کتانی'], ['value' => '302', 'text' => 'بوت']],
            ]]]),
        ]);

        $this->actingAs($staff->fresh(), 'web')->get('/admin/digikala/products/'.$shoe->slug)
            ->assertOk()
            ->assertSee('نوع کالا')
            ->assertSee('از اسم و توضیحات همین کفش')
            ->assertSee('وزن کفش (یک لنگه)')
            ->assertSee('خالی — باید پر شود');

        $this->actingAs($staff->fresh(), 'web')->post('/admin/digikala/products/'.$shoe->slug, [
            'attr' => ['10' => '۴۵۰', '6' => '601'],
            'attr_kind' => ['10' => 'text', '6' => 'select'],
            'product_type_id' => '302',
        ])->assertRedirect();

        $this->assertSame(302, (int) DigikalaListing::query()->where('product_id', $shoe->id)->value('product_type_id'));

        $this->assertSame(['10' => '450', '6' => 601], DigikalaListing::query()->where('product_id', $shoe->id)->firstOrFail()->answers);
    }

    public function test_the_shops_name_for_a_material_finds_digikalas(): void
    {
        $sole = [['id' => 70, 'title' => 'جنس زیره', 'type' => 'checkbox', 'required' => true, 'values' => [
            7000 => 'رابر - لاستیک', 7001 => 'پی‌وی‌سی', 7002 => 'پلی اورتان (PU)', 7003 => 'ترموپلاستیک پلی اورتان (TPU)', 7004 => 'اتیلن وینیل استات (EVA)',
        ]]];
        $upper = [['id' => 71, 'title' => 'جنس رویه', 'type' => 'checkbox', 'required' => true, 'values' => [7100 => 'برزنت', 7101 => 'چرم طبیعی', 7102 => 'پلی استر']]];
        $read = fn (array $defs, string $copy) => ReadFromProduct::answers(new Product(['title' => 'کفش', 'description' => $copy]), $defs)[$defs[0]['id']] ?? null;

        $this->assertSame([7000], $read($sole, 'زیره رابر'));
        $this->assertSame([7001], $read($sole, 'زیره پی وی سی'));
        $this->assertSame([7001], $read($sole, 'زیره PVC'));
        $this->assertSame([7002], $read($sole, 'زیره پی یو'));
        $this->assertSame([7002], $read($sole, 'زیره پلی‌یورتان'));
        $this->assertSame([7003], $read($sole, 'زیره تی پی یو'));
        $this->assertSame([7004], $read($sole, 'زیره ای وی ای'));
        $this->assertSame([7100], $read($upper, 'رویه کانواس'));
        $this->assertSame([7101], $read($upper, 'رویه چرم گاوی'));
        $this->assertSame([7102], $read($upper, 'رویه پلی‌استر'));
    }

    public function test_the_other_colours_of_a_shoe_are_offered_and_take_the_same_answers(): void
    {
        $this->seed([RolesAndPermissionsSeeder::class, BranchSeeder::class, CatalogueSeeder::class]);
        app(TenantContext::class)->set(Branch::central());
        $staff = User::factory()->create();
        $staff->roles()->attach(Role::where('slug', Role::ADMIN)->firstOrFail());
        $section = Category::query()->firstOrFail();
        $make = function (string $title) use ($section) {
            $p = Product::query()->create(['title' => $title, 'slug' => Str::slug($title).'-'.uniqid(), 'status' => 'active']);
            $p->categories()->attach($section->id);

            return $p;
        };
        $cream = $make('جردن ساق بلند کرم گرید A');
        $pink = $make('جردن ساق بلند صورتی گرید A');
        $black = $make('جردن ساق بلند مشکی گرید A');
        $plus = $make('جردن ساق بلند کرم گرید A+');
        $low = $make('جردن ساق کوتاه کرم گرید A');

        $this->assertEqualsCanonicalizing([$pink->id, $black->id], Siblings::of($cream)->pluck('id')->all());

        $this->actingAs($staff, 'web')->post('/admin/digikala/products/'.$cream->slug, [
            'attr' => ['10' => '450'],
            'attr_kind' => ['10' => 'text'],
            'siblings' => [$pink->id, $plus->id],
        ])->assertRedirect();

        $this->assertSame(['10' => '450'], DigikalaListing::query()->where('product_id', $pink->id)->value('answers'));
        $this->assertNull(DigikalaListing::query()->where('product_id', $black->id)->first(), 'unticked');
        $this->assertNull(DigikalaListing::query()->where('product_id', $plus->id)->first(), 'not a colour of it');
        $this->assertNull(DigikalaListing::query()->where('product_id', $low->id)->first());
    }
}
