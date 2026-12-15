<?php

namespace App\Support\Digikala;

use App\Models\Branch;
use App\Models\DigikalaBrandMap;
use App\Models\DigikalaCategoryMap;
use App\Models\DigikalaListing;
use App\Models\Product;
use App\Models\VariantMedia;

/**
 * One shoe from this shop to Digikala, as a new product for their review.
 *
 * Their creation flow, in their order (specification, «product-creation»):
 *
 *   1. product/detail/validation — section, brand, origin, model, package and
 *      description; answers with a `draft_product_id`
 *   2. images/upload             — each photograph, one at a time, JPEG
 *   3. attributes                — each shoe's own answers: its own
 *                                  corrections, then what its name and
 *                                  description say, then the section's
 *                                  (`Attributes::for`)
 *   4. auto-title, auto-title/save — their title formula, our words where
 *                                  they allow editing
 *   5. save                      — the draft becomes a product for review
 *
 * Sizes and prices are **not** sent here: Digikala refuses a variant on a
 * product it has not approved («کالای موردنظر در وضعیت تایید شده نیست»), so
 * those go from `FollowUp` once it has.
 *
 * A step that fails leaves the listing at `failed` with Digikala's own words
 * in `note`, and pressing «ارسال» again starts over from step 1 — a draft is
 * cheap and expires on their side, and resuming half-way through one would
 * mean trusting state this side cannot see.
 */
class SendProduct
{
    /** Digikala's own id for «متفرقه», named in their specification. */
    public const MISCELLANEOUS_BRAND = 719;

    public function __construct(private readonly Client $client) {}

    public function run(Product $product): DigikalaListing
    {
        $listing = DigikalaListing::query()->firstOrNew(['product_id' => $product->id]);

        if (in_array($listing->status, ['submitted', 'live'], true) && $listing->exists) {
            return $listing;
        }

        $listing->fill(['status' => 'sending', 'note' => null, 'dk_draft_id' => null, 'dk_product_id' => null])->save();

        try {
            $productId = $this->create($product);
        } catch (Refused $e) {
            $listing->forceFill(['status' => 'failed', 'note' => $e->getMessage()])->save();

            return $listing;
        }

        $listing->forceFill([
            'status' => 'submitted',
            'dk_product_id' => $productId,
            'sent_at' => now(),
            'note' => null,
        ])->save();

        return $listing;
    }

    /**
     * What stops a shoe being sent at all, before anything goes to Digikala:
     * a section nobody has matched, or no photograph. Null when it can go.
     */
    public static function blocker(Product $product): ?string
    {
        if (self::sectionFor($product) === null) {
            return 'دسته‌ی این کالا هنوز به دسته‌ای در دیجی‌کالا وصل نشده است.';
        }

        if ($product->media->isEmpty()) {
            return 'این کالا عکس ندارد.';
        }

        return null;
    }

    public static function sectionFor(Product $product): ?DigikalaCategoryMap
    {
        $ids = $product->categories->pluck('id');

        return DigikalaCategoryMap::query()->whereIn('category_id', $ids)->orderBy('id')->first();
    }

    private function create(Product $product): int
    {
        $product->loadMissing(['brand', 'categories', 'media']);

        if ($why = self::blocker($product)) {
            throw new Refused($why);
        }

        $section = self::sectionFor($product);
        $answers = $this->answers($product, $section);
        $kind = $this->kind($product, $section);
        try {
            $draft = $this->details($product, $section, $kind);
        } catch (Refused $refused) {
            // A division refused after the fallback below: say what Digikala
            // listed for this category, verbatim, so the next round is read
            // off their answer rather than guessed again.
            if (str_contains($refused->getMessage(), 'division') && $this->divisionsSeen !== null) {
                throw new Refused($refused->getMessage().' — زیرگروه‌هایی که دیجی‌کالا برای این دسته فرستاد: '
                    .json_encode($this->divisionsSeen, JSON_UNESCAPED_UNICODE));
            }
            throw $refused;
        }
        $images = $this->images($product);
        $this->attributes($draft, $answers);
        $this->title($draft, $product);

        $main = $images[0];
        $saved = $this->client->post('/open-api/v1/product-creation/save', [
            'category_id' => $section->dk_category_id,
            'draft_product_id' => $draft,
            'only_b2b' => false,
            'photos_detail' => [
                'main_image' => $main,
                'order' => implode(',', $images),
                'images' => array_map(fn (string $id) => ['encrypted_id' => $id, 'active' => true], $images),
            ],
        ]);

        $id = Client::pick($saved, 'data.data.product_id', 'data.product_id');
        if (! $id) {
            throw new Refused('دیجی‌کالا کالا را ذخیره کرد اما شناسه‌ی آن را برنگرداند.');
        }

        return (int) $id;
    }

    /**
     * «نوع کالا» and the division: the shoe's own choice, else the section's,
     * else the only one there is. Refused here, by name, when the category has
     * kinds and nobody chose — Digikala's own refusal names a field, not a fix.
     *
     * @return array{product_type_ids?: list<int>, division_id?: int}
     */
    /** What `category/{id}/validation` listed as divisions, when it was asked. */
    private ?array $divisionsSeen = null;

    private function kind(Product $product, DigikalaCategoryMap $section): array
    {
        $listing = DigikalaListing::query()->where('product_id', $product->id)->first();
        $type = $listing?->product_type_id ?: $section->product_type_id;
        $division = $section->division_id;

        if (! $type || ! $division) {
            $kinds = Kinds::of($this->client, (int) $section->dk_category_id);
            $type = $type ?: (count($kinds['types']) === 1 ? array_key_first($kinds['types']) : null);
            $this->divisionsSeen = $kinds['raw_divisions'];
            $division = $division ?: (count($kinds['divisions']) === 1 ? array_key_first($kinds['divisions']) : null);

            if (! $type && $kinds['types'] !== []) {
                throw new Refused('«نوع کالا» انتخاب نشده است. در صفحهٔ دستهٔ «'.$section->dk_category_title.'» (یا ویژگی‌های همین کفش) نوع کالا را انتخاب کنید.');
            }
            if (! $division && count($kinds['divisions']) > 1) {
                throw new Refused('«زیرگروه» انتخاب نشده است. در صفحهٔ دستهٔ «'.$section->dk_category_title.'» زیرگروه را انتخاب کنید.');
            }
            // A leaf with no divisions of its own is its own division: the
            // detail validation refuses a null division_id outright, and the
            // category's id is the one id this leaf is known to have.
            $division = $division ?: (int) $section->dk_category_id;
        }

        return array_filter([
            'product_type_ids' => $type ? [(int) $type] : null,
            'division_id' => $division ? (int) $division : null,
        ]);
    }

    private function details(Product $product, DigikalaCategoryMap $section, array $kind = []): int
    {

        $answer = $this->client->post('/open-api/v1/product-creation/product/detail/validation', array_filter($kind + [
            'category_id' => $section->dk_category_id,
            'model' => self::model($product),
            'is_iranian' => $section->origin !== 'imported',
            'general_mefa_id' => (int) $section->generalId(),
            'description' => self::description($product),
            'package_length' => $section->package_length,
            'package_width' => $section->package_width,
            'package_height' => $section->package_height,
            'package_weight' => $section->package_weight,
        ] + self::brand($product), fn ($v) => $v !== null));

        if (data_get($answer, 'data.is_valid') === false) {
            throw new Refused(implode('؛ ', (array) data_get($answer, 'data.errors', [])) ?: 'دیجی‌کالا مشخصات کالا را نپذیرفت.');
        }

        $draft = Client::pick($answer, 'data.draft_product_id', 'data.bind.draft_product_id');
        if (! $draft) {
            throw new Refused('دیجی‌کالا پیش‌نویس کالا را نساخت.');
        }

        return (int) $draft;
    }

    /**
     * Brand, the honest way. A brand matched in the panel as «اصل» goes as
     * itself. One matched as not original goes as Digikala's «متفرقه» with
     * `fake` and the brand it resembles as `reference_brand_id` — the field
     * their specification gives for exactly that. A shoe with no brand goes as
     * «متفرقه».
     *
     * @return array<string, mixed>
     */
    public static function brand(Product $product): array
    {
        $map = $product->brand_id
            ? DigikalaBrandMap::query()->where('brand_id', $product->brand_id)->first()
            : null;

        // Nothing this shop sells is the brand's own make («همه کالاهای ما
        // تولید ایران‌اند»), so a brand nobody matched still goes as
        // «فروش کالای غیراصل» — the first send went as original and the
        // shop had to correct it by hand on Digikala.
        if ($map === null) {
            return ['brand_id' => self::MISCELLANEOUS_BRAND, 'fake' => true];
        }

        if ($map->original) {
            return ['brand_id' => $map->dk_brand_id, 'fake' => false];
        }

        return ['brand_id' => self::MISCELLANEOUS_BRAND, 'fake' => true, 'reference_brand_id' => $map->dk_brand_id];
    }

    public static function model(Product $product): string
    {
        return mb_substr(trim((string) ($product->title_latin ?: $product->title)), 0, 120);
    }

    public static function description(Product $product): string
    {
        $text = trim(preg_replace('/\s+/u', ' ', strip_tags((string) $product->description)));

        return $text !== '' ? $text : $product->title.'، از فروشگاه ویکی پلاس.';
    }

    /** @return list<string> Digikala's ids for the uploaded photographs, main first. */
    private function images(Product $product): array
    {
        $shots = $product->media->sortByDesc('is_primary')->values()->take(8);
        $ids = [];

        foreach ($shots as $shot) {
            /** @var VariantMedia $shot */
            $jpeg = Photo::jpeg($shot->path);
            if ($jpeg === null) {
                continue;
            }

            $answer = $this->client->upload('/open-api/v1/product-creation/images/upload', $jpeg, 'vikyplus-'.$shot->id.'.jpg');
            $id = Client::pick($answer, 'data.data.id', 'data.id', 'id');
            if (! $id) {
                continue;
            }

            $main = $ids === [];
            $objections = $this->inspect((string) $id, $main);

            if ($objections !== null && $main) {
                throw new Refused('دیجی‌کالا عکس اصلی را نپذیرفت: '.$objections);
            }
            if ($objections === null) {
                $ids[] = (string) $id;
            }
        }

        if ($ids === []) {
            throw new Refused('هیچ عکسی از این کالا به دیجی‌کالا نرسید.');
        }

        return $ids;
    }

    /**
     * Digikala's own photograph check (`images/ai`), asked before anything is
     * submitted for review: it answers `isValid` and its reasons in Persian
     * («بک گراند عکس بهتر است سفید باشد»). A main photograph it refuses stops
     * the send with those reasons on the listing — sending it on would only
     * collect the same refusal days later from a reviewer. A gallery shot it
     * refuses is left out. Null when the photograph passed, or when the check
     * itself could not be asked: it is advice, not a gate of theirs.
     */
    private function inspect(string $imageId, bool $main): ?string
    {
        try {
            $answer = $this->client->post('/open-api/v1/product-creation/images/ai', ['image_id' => $imageId, 'is_main' => $main]);
        } catch (Refused) {
            return null;
        }

        if (data_get($answer, 'data.isValid', true) !== false) {
            return null;
        }

        $reasons = array_filter(array_map('strval', (array) data_get($answer, 'data.data', [])));

        return $reasons === [] ? 'بدون توضیح' : implode('؛ ', $reasons);
    }

    /**
     * The shoe's answers, asked of Digikala's current list for its section —
     * read each time, since they add attributes. A required one nobody
     * answered stops the send before anything is uploaded, by name, rather
     * than as a reviewer's refusal days later.
     *
     * @return list<array{id: int, value: mixed}>
     */
    private function answers(Product $product, DigikalaCategoryMap $section): array
    {
        $definitions = Attributes::flatten($this->client->get('/open-api/v1/product-creation/attributes/'.$section->dk_category_id));
        $listing = DigikalaListing::query()->where('product_id', $product->id)->first();
        $answers = Attributes::for($product, $section, $definitions, $listing);

        if ($missing = Attributes::missing($definitions, $answers)) {
            throw new Refused('این ویژگی‌های الزامی خالی است: '.implode('، ', $missing).'. از «ویژگی‌ها» کنار همین کالا پرشان کنید.');
        }

        $values = [];
        foreach ($answers as $id => $answer) {
            if (Attributes::said($answer['value'])) {
                $values[] = ['id' => (int) $id, 'value' => $answer['value']];
            }
        }

        return $values;
    }

    /** @param list<array{id: int, value: mixed}> $values */
    /**
     * Their document never showed this request's body, and the first real
     * send was refused «attributes: کلید [[…]] در آرایه وجود ندارد» for the
     * list-in-a-list it guessed. The answer is keyed by attribute id
     * everywhere else they describe a product (`attribute_1597`), so that
     * is asked first, then a plain list; the first shape they accept wins,
     * and a refusal of every shape is reported in their words.
     */
    private function attributes(int $draft, array $values): void
    {
        $keyed = [];
        foreach ($values as $value) {
            $keyed[(string) $value['id']] = $value['value'];
        }

        $refusal = null;
        foreach ([$keyed, $values, [$values]] as $shape) {
            try {
                $this->client->post('/open-api/v1/product-creation/attributes', [
                    'draft_product_id' => $draft,
                    'attributes' => $shape,
                ]);

                return;
            } catch (Refused $refused) {
                $refusal = $refused;
                if (! str_contains($refused->getMessage(), 'attributes')) {
                    throw $refused;
                }
            }
        }

        throw $refusal;
    }

    private function title(int $draft, Product $product): void
    {
        $suggested = $this->client->get("/open-api/v1/product-creation/{$draft}/auto-title");
        $editable = (bool) data_get($suggested, 'data.enable_edit', true);
        $theirs = (string) data_get($suggested, 'data.title_fa', '');

        $this->client->post('/open-api/v1/product-creation/auto-title/save', array_filter([
            'draft_product_id' => $draft,
            'title_fa' => $editable || $theirs === '' ? mb_substr($product->title, 0, 200) : $theirs,
            'title_en' => $product->title_latin ?: null,
            'description' => self::description($product),
        ], fn ($v) => $v !== null));
    }

    /** Central's shelf is what Digikala sells from. */
    public static function branch(): Branch
    {
        return Branch::central();
    }
}
