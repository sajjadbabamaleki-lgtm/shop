<?php

namespace App\Http\Controllers;

use App\Models\BranchOffer;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Models\Variant;
use App\Support\Catalogue\Collections;
use App\Support\Catalogue\ShoeModel;
use App\Support\Search;
use App\Support\Seo\Canonical;
use App\Support\Seo\Guide;
use App\Support\Seo\PageFacts;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * The listing: everything this branch sells, narrowed by whatever the visitor
 * asked for.
 *
 * One controller for the shop, a category and a search, because they are one
 * page with a different opening filter — three controllers rendering three
 * copies of a product grid is how the three quietly stop agreeing about what
 * "in stock" means.
 *
 * Every query here is the *branch's*. `purchasable()` reaches through the
 * branch's offers and the branch's stock, so a franchise's listing is its own
 * catalogue and not central's with some rows hidden. With no branch bound it
 * returns nothing, which is the correct answer to "what is for sale" when
 * nobody has said where.
 */
class ShopController extends Controller
{
    /**
     * Twenty-four to a page: six rows of four above 1200, eight rows of three
     * between, twelve rows of two on a phone — a whole number of rows at every
     * width the grid is drawn at.
     *
     * It was twelve, which was the same promise on a shop of twenty-six shoes.
     * The Basalam stall made it a hundred and forty-three, and twelve to a page
     * is thirteen pages: the numbers under the last card became the biggest
     * thing on the listing. Doubling it is the other half of that fix — the
     * paginator's window stops it *looking* long, this stops it *being* long —
     * and 143 comes to six pages.
     *
     * **Only multiples of twelve keep the promise above**, because the grid is
     * four, three and two across. Eighteen would land on eight pages exactly,
     * which is the number that was asked for, at the cost of a half-empty last
     * row on every desktop page. Whole rows won.
     */
    private const PER_PAGE = 24;

    /**
     * What the page calls itself when nothing has been asked of it. Named
     * because two methods compare against it: rewording it in one place and
     * not the other would put «همه محصولات، نایک» on a page filtered to one
     * brand, which is two answers to one question.
     */
    private const EVERYTHING = 'همه محصولات';

    /**
     * What the sort control offers, and what each one means to the database.
     *
     * `branch_price` is the subquery `pricedHere()` adds, so cheapest-first is
     * cheapest at *this* branch. Sorting on a column that came from somewhere
     * else is how a franchise's listing would end up ordered by the main
     * store's prices.
     */
    private const SORTS = [
        'popular' => ['پرطرفدار', 'units_sold_recent', 'desc'],
        'newest' => ['تازه‌ترین', 'published_at', 'desc'],
        'bestselling' => ['پرفروش‌ترین', 'units_sold', 'desc'],
        'cheapest' => ['ارزان‌ترین', 'branch_price', 'asc'],
        'dearest' => ['گران‌ترین', 'branch_price', 'desc'],
    ];

    /**
     * The four the phone's tab row offers, in its order.
     *
     * The listing's own select still carries all five; this is the reference's
     * «Popular / Latest / Best Sellers / Price», with the last one a pair
     * rather than a tab because a price sort has a direction and the other
     * three do not.
     */
    public const TABS = ['popular', 'newest', 'bestselling'];

    /** Where the shop's own studio photographs live — see `opening()`. */
    private const STUDIO_BASALAM = 'storage/basalam/';

    private const STUDIO_OWN = 'assets/img/product/';

    /** What the listing is sorted by when the visitor has not said. */
    private const DEFAULT_SORT = 'newest';

    public const PRICE_TABS = ['cheapest', 'dearest'];

    /**
     * `/brands/{brand}`: the listing narrowed to one brand, at an address of
     * its own. It is `?brand=<slug>` and nothing else — the filter is put on
     * the request so the rail, the chips and the paging all read it the way
     * they already do — and `seo()` makes this address the canonical one for
     * that filter, so the two addresses are one page to a search engine.
     */
    public function brand(Request $request, Brand $brand): View
    {
        abort_unless($brand->is_active, 404);

        $request->query->set('brand', $brand->slug);

        return $this->__invoke($request);
    }

    /**
     * A page for a search people type — «کتونی سفید زنانه» — at its own
     * address (`App\Support\Catalogue\Collections`): the section's listing,
     * narrowed to the products whose name carries one of the page's words.
     */
    public function collection(Request $request, string $collection): View
    {
        $found = Collections::find($collection);

        abort_if($found === null, 404);

        $category = Category::query()->where('slug', $found['category'])->where('is_active', true)->first();

        return $this->render($request, $category, ['slug' => $collection] + $found);
    }

    public function __invoke(Request $request, ?Category $category = null): View
    {
        return $this->render($request, $category);
    }

    /** @param  array{slug: string, name: string, description: string, category: string, words: list<string>, guide: string}|null  $collection */
    private function render(Request $request, ?Category $category, ?array $collection = null): View
    {
        $filters = $this->filters($request, $category);
        $filters['collection'] = $collection;
        $filters['words'] = $collection['words'] ?? [];

        $products = $this->products($filters);

        $heading = $this->heading($filters);

        return view('shop.index', [
            'products' => $products,
            'filters' => $filters,
            'sorts' => array_map(fn (array $sort) => $sort[0], self::SORTS),
            'facets' => $this->facets(),
            'heading' => $heading,
            'seo' => $this->seo($request, $filters, $heading, $products),
            // The strip of categories above the grid. The same list the phone
            // drawer and the home page's tiles read, in the same order, so a
            // category is in the same place wherever it is offered.
            'strip' => Category::query()->where('is_active', true)->orderBy('position')->get(),
        ]);
    }

    /**
     * What the visitor asked for, reduced to values the query can use.
     *
     * Everything arrives from a query string, so everything is treated as a
     * string until it has been checked. An unknown sort falls back to the
     * default rather than reaching the order-by clause; prices are read in
     * Toman, because that is what the page writes and therefore what somebody
     * types into the box, and become Rial here — the one place the conversion
     * happens on the way in.
     *
     * @return array{category: ?Category, brand: list<string>, size: ?string, color: ?string, min: ?int, max: ?int, sale: bool, cut: ?int, sort: string, q: ?string}
     */
    /**
     * The discount thresholds the shop filters by.
     *
     * The five buttons under the stepped sale on the front page, and the only
     * values `?cut=` accepts. `theme/make-rtl-page.js` writes the same five
     * into the static preview and `config/storefront.php`'s ladder steps are
     * the campaign they describe — if those move, these move with them.
     *
     * @var list<int>
     */
    public const CUTS = [15, 30, 45, 60, 70];

    private function filters(Request $request, ?Category $category): array
    {
        $toman = function (?string $value): ?int {
            $digits = preg_replace('/\D/', '', latin_digits((string) $value));

            return $digits === '' ? null : (int) $digits * 10;
        };

        return [
            'category' => $category ?? Category::where('slug', $request->query('category'))->first(),
            'brand' => $this->slugList($request->query('brand')),
            'size' => $this->trimmedOrNull($request->query('size')),
            'color' => $this->slugOrNull($request->query('color')),
            'min' => $toman($request->query('min')),
            'max' => $toman($request->query('max')),
            'sale' => $request->boolean('sale'),
            // **A whitelist, not a number.** These are the five steps the
            // stepped sale offers and the five buttons under it link to; any
            // other value is somebody typing in the address bar, and a listing
            // headed «تخفیف‌های ٪۳۷ و بیشتر» is a promise the shop never made.
            'cut' => in_array((int) $request->query('cut'), self::CUTS, true)
                ? (int) $request->query('cut')
                : null,
            'sort' => array_key_exists((string) $request->query('sort'), self::SORTS)
                ? (string) $request->query('sort')
                : self::DEFAULT_SORT,
            'q' => $this->trimmedOrNull($request->query('q')),
        ];
    }

    private function slugOrNull(mixed $value): ?string
    {
        return is_string($value) && preg_match('/^[a-z0-9-]{1,64}$/', $value) ? $value : null;
    }

    /**
     * Brands, of which there can now be several.
     *
     * «وقتی مثلا در اینجا رو یه برند زده میشه پاپاپ بسته میشه و نمیتونم دوتا
     * یا چنتا برند انتخاب کنم» — the sheet posts `brand[]` and this reads it.
     *
     * A bare `?brand=nike` still works and still means one brand: every link
     * this application has written until today is that shape, and so is every
     * one a customer has bookmarked or shared. Both arrive here as a list.
     *
     * @return list<string>
     */
    private function slugList(mixed $value): array
    {
        $values = is_array($value) ? $value : [$value];

        return array_values(array_unique(array_filter(
            array_map(fn ($one) => $this->slugOrNull($one), $values)
        )));
    }

    private function trimmedOrNull(mixed $value): ?string
    {
        $value = is_string($value) ? trim($value) : '';

        return $value === '' ? null : mb_substr($value, 0, 64);
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return LengthAwarePaginator<int, Product>
     */
    /**
     * The shop's first page with nothing asked of it: the default sort, no
     * filter, the first `$count` cards.
     *
     * The home page's «فروشگاه» band reads this, so the shoes it draws are
     * in the order the listing opens with — one rule for what the shop leads
     * with, not a second one that could drift from the first.
     *
     * **Only shoes with a photograph.** «مگه مرض داری از کالاهای اصلی استفاده
     * نمیکنی چیین این کالاهای تستی» — the two payment-test items are the
     * newest products in the shop and have no picture, so the band opened on
     * two grey boxes. A card without a photograph has nothing to show on a
     * front page; the listing still carries it.
     *
     * **Only the studio's side shot, on the studio's ground.** «هر ۸ مدل باید
     * عکسشون از بغل باشه رنگ بکگراند شبیه اون نیو بالانس». Measured on all
     * 166 live cards (2026-10-16): the shop's own studio shots — imported from
     * Basalam (`storage/basalam/`) or cut by `make-product-photos.js`
     * (`assets/img/product/`) — sit on one warm grey ground, 150–200 in every
     * channel with red highest, and lead with the side profile. What is
     * uploaded in the panel (`storage/products/`) is white or pale grey, 240
     * and above, and sometimes a pair. The folder is the fact that tells them
     * apart, so the folder is what is asked; the listing keeps the rest.
     *
     * **And one shoe per model** — see `ShoeModel`.
     *
     * **And only what can be bought today.** The listing shows a sold-out
     * shoe marked «ناموجود»; the front page's bands exist to sell, and every
     * one of them drops a shoe that sells out — the rule `purchasable()`'s
     * own docblock states. The band is one of those bands.
     */
    public static function opening(int $count): Collection
    {
        [, $column, $direction] = self::SORTS[self::DEFAULT_SORT];

        $candidates = self::shelf()
            ->setEagerLoads([])
            ->whereHas('media', fn (Builder $m) => $m
                ->where('is_primary', true)
                ->where(fn (Builder $q) => $q
                    ->where('path', 'like', self::STUDIO_BASALAM.'%')
                    ->orWhere('path', 'like', self::STUDIO_OWN.'%')))
            ->whereHas('variants', fn (Builder $v) => $v->sellable())
            ->orderBy($column, $direction)
            ->orderBy('products.id')
            ->get();

        // One shoe per model, newest first — «باید از ۸ مدل متفاوت باشن».
        // A supplier lists every colourway as its own product, so the eight
        // newest are often one model eight times. Only if the shop has fewer
        // than eight models does a second colourway fill a gap.
        $picked = $candidates->unique(fn (Product $p) => ShoeModel::key($p->title))->take($count);
        if ($picked->count() < $count) {
            $picked = $picked->concat($candidates->diff($picked))->take($count);
        }

        $ids = $picked->pluck('id')->all();

        return self::shelf()
            ->whereKey($ids)
            ->get()
            ->sortBy(fn (Product $p) => array_search($p->id, $ids, true))
            ->values();
    }

    /**
     * The listing's own shelf narrowed to names carrying any of the words —
     * what a collection page lists, for a band that previews one.
     */
    public static function shelfOf(array $words): Builder
    {
        return Collections::narrow(self::shelf(), $words);
    }

    /**
     * Everything the listing draws, before any filter or sort is applied.
     *
     * `listable()`, not `purchasable()`: the shop shows what it sells and
     * marks what it has run out of, rather than hiding it. `inStockFirst()`
     * keeps the empty shelves at the back, whatever the shopper sorted by.
     * The eager loads are everything `shop/card.blade.php` reads.
     */
    private static function shelf(): Builder
    {
        return Product::query()
            ->listable()
            ->inStockFirst()
            ->pricedHere()
            ->countingSales()
            ->countingRecentSales()
            ->with(['brand', 'media', 'variants.offer', 'variants.stock', 'defaultVariant.offer', 'defaultVariant.stock']);
    }

    private function products(array $filters): LengthAwarePaginator
    {
        [, $column, $direction] = self::SORTS[$filters['sort']];

        $query = self::shelf();

        if ($filters['category']) {
            $query->whereHas('categories', fn (Builder $c) => $c->whereKey($filters['category']->id));
        }

        if ($filters['brand']) {
            $query->whereHas('brand', fn (Builder $b) => $b->whereIn('slug', $filters['brand']));
        }

        // Size and colour are asked of the *sellable* variants only. A shoe
        // that exists in 42 but has none left in this branch is not an answer
        // to "show me 42".
        if ($filters['size']) {
            $query->whereHas('variants', fn (Builder $v) => $v->sellable()->where('size_value', $filters['size']));
        }

        if ($filters['color']) {
            $query->whereHas('variants', fn (Builder $v) => $v->sellable()->where('color_family', $filters['color']));
        }

        foreach ([['min', '>='], ['max', '<=']] as [$bound, $operator]) {
            if ($filters[$bound] !== null) {
                $query->whereHas('variants', fn (Builder $v) => $v->sellable()
                    ->whereHas('offer', fn (Builder $o) => $o->where('price', $operator, $filters[$bound])));
            }
        }

        // Only what is actually on sale *here*, and only inside the promotion's
        // own window — `promoted()` is the SQL twin of the rule a card uses to
        // decide whether to strike a price through, so this listing and the
        // badges on it cannot disagree. Asked of the sellable variants, so a
        // shoe discounted in a size the branch has none of is not an answer.
        if ($filters['sale']) {
            $query->whereHas('variants', fn (Builder $v) => $v->sellable()
                ->whereHas('offer', fn (Builder $o) => $o->promoted()));
        }

        // «تبدیل بشه به پنج دکمه فیلتر درصد قیمت» — the five buttons under the
        // stepped sale. Asked of the sellable variants for the same reason the
        // plain sale filter is: a shoe cut 30% in a size this branch has none
        // of is not an answer to «show me ٪۳۰».
        if ($filters['cut']) {
            $query->whereHas('variants', fn (Builder $v) => $v->sellable()
                ->whereHas('offer', fn (Builder $o) => $o->cutBy($filters['cut'])));
        }

        if ($filters['words'] ?? []) {
            Collections::narrow($query, $filters['words']);
        }

        if ($filters['q']) {
            // Both sides folded to one spelling. Persian is typed three ways by
            // three keyboards and none of them is wrong: ي and ی are different
            // code points that look identical, a zero-width non-joiner is
            // invisible, and copied text carries harakat. Folding the needle
            // and not the column would fail for exactly the rows somebody
            // typed on a different keyboard — and nobody could see why.
            $needle = '%'.fold_persian($filters['q']).'%';

            $query->where(function (Builder $q) use ($needle): void {
                // `title_latin` is the half of a supplier's title that the page
                // stopped printing — «Air Jordan 1 Low» and whatever followed
                // it. It is here so that taking the English off the heading did
                // not take it out of the search with it: a shopper who types
                // «jordan» is typing the only name they were given.
                foreach (['products.title', 'products.title_latin', 'products.short_title', 'products.description'] as $column) {
                    $q->orWhere(Search::fold($column), 'ilike', $needle);
                }

                $q->orWhereHas('brand', fn (Builder $b) => $b
                    ->where(Search::fold('brands.name'), 'ilike', $needle)
                    ->orWhere(Search::fold('brands.name_latin'), 'ilike', $needle));
            });
        }

        return $query
            ->orderBy($column, $direction)
            // Second key, always. Without it two products published the same
            // day can swap places between page one and page two and a visitor
            // sees one of them twice and the other never.
            ->orderBy('products.id')
            ->paginate(self::PER_PAGE)
            ->withQueryString();
    }

    /**
     * What the filter rail can offer: only values that would actually return
     * something at this branch.
     *
     * Deliberately computed against the branch's whole sellable catalogue
     * rather than against the current result set. Facets that narrow as you
     * choose read as the shop running out of things; facets that stay put let
     * somebody swap one size for another without starting again.
     *
     * @return array{categories: Collection<int, Category>, brands: Collection<int, Brand>, sizes: Collection<int, string>, colors: Collection<int, string>, price: array{min: ?int, max: ?int}}
     */
    private function facets(): array
    {
        $colors = Variant::sellable()->distinct()->orderBy('color_family')->pluck('color_family');

        return [
            'categories' => Category::query()
                ->where('is_active', true)
                ->open()
                ->whereHas('products', fn (Builder $p) => $p->purchasable())
                ->orderBy('position')
                ->get(),
            'brands' => Brand::query()
                ->where('is_active', true)
                ->whereHas('products', fn (Builder $p) => $p->purchasable())
                ->orderBy('position')
                ->get(),
            'sizes' => Variant::sellable()->distinct()->orderBy('size_value')->pluck('size_value'),
            // One colour across the whole catalogue is not a choice. Every
            // variant currently says «نامشخص», so the rail leaves the control
            // out entirely rather than offering a filter that cannot narrow
            // anything — it comes back on its own when real colourways do.
            'colors' => $colors->count() > 1 ? $colors : collect(),
            'price' => [
                'min' => BranchOffer::active()->min('price'),
                'max' => BranchOffer::active()->max('price'),
            ],
        ];
    }

    /**
     * What this listing tells a search engine: its name, one sentence, the
     * address it is indexed under, and the shoes on it.
     *
     * A section's own `seo_title` and `seo_description` come first — the
     * columns have been on `categories` since the first migration and nothing
     * read them. A search result is `noindex`: a query string is an unbounded
     * space of pages, which is also why the sitemap leaves `/search` out.
     * Sorting and the price, size and colour boxes narrow one listing rather
     * than making another, so the canonical keeps only the page number and a
     * single brand, which is the one filter the shop links to as a page.
     *
     * @param  array<string, mixed>  $filters
     * @return array{title: string, description: string, robots: string, canonical: string, data: list<array>, about: ?array{heading: string, text: string, guide: list<array{question: ?string, text: string}>}}
     */
    private function seo(Request $request, array $filters, string $heading, LengthAwarePaginator $products): array
    {
        $category = $filters['category'];
        $page = $products->currentPage();

        if ($filters['q'] || $request->routeIs('search', 'branch.search')) {
            return [
                'title' => $heading,
                'description' => '',
                'robots' => 'noindex,follow',
                'canonical' => '',
                'data' => [],
                'about' => null,
                'collections' => [],
            ];
        }

        if ($collection = $filters['collection'] ?? null) {
            return $this->collectionSeo($collection, $category, $page, $products);
        }

        $title = ($category?->seo_title && $heading === $category->name) ? $category->seo_title : $heading;

        if ($title === self::EVERYTHING) {
            $title = 'خرید کفش و کیف زنانه';
        }

        $own = trim(strip_tags((string) ($category?->seo_description ?: $category?->description)));
        $description = $own !== '' && $heading === $category?->name
            ? $own
            : 'خرید '.$heading.' از ویکی پلاس: '.fa_number($products->total()).' مدل با قیمت روز، ارسال به سراسر ایران و امکان خرید اقساطی.';

        if ($page > 1) {
            $title .= ' — صفحه '.fa_number($page);
        }

        $trail = [config('storefront.seo.site_name') => Canonical::url(storefront_route('home'))];

        // One brand and nothing else that makes a page: that is the brand's
        // own page, whichever of its two addresses was asked.
        $brand = ! $category && count($filters['brand']) === 1
            ? Brand::where('slug', $filters['brand'][0])->where('is_active', true)->first()
            : null;

        if ($brand) {
            $address = Canonical::url(storefront_route('brand', $brand));
            $canonical = $address.($page > 1 ? '?page='.$page : '');
            $trail[$brand->name] = $address;

            $latin = $brand->name_latin && $brand->name_latin !== $brand->name ? ' '.$brand->name_latin : '';
            $title = 'خرید کفش '.$brand->name.$latin.($page > 1 ? ' — صفحه '.fa_number($page) : '');

            $own = trim(strip_tags((string) $brand->description));
            $description = $own !== ''
                ? $own
                : 'خرید کفش '.$brand->name.$latin.' از ویکی پلاس: '.fa_number($products->total()).' مدل با قیمت روز، ارسال به سراسر ایران و امکان خرید اقساطی.';
        } else {
            $canonical = Canonical::forRequest($request, ['brand', 'page']);
            $trail[$category ? $category->name : self::EVERYTHING] = $category
                ? Canonical::url(storefront_route('category', $category))
                : Canonical::url(storefront_route('shop'));
        }

        // The same words under the grid, as text a search engine reads on the
        // page itself — a meta description is shown in a result and weighs
        // nothing in ranking. Only on the brand's or the section's own first
        // page, never on a filtered or later page, and only when the shop
        // wrote something: the generated sentence is for a result, not a page.
        //
        // Under it, the longer buying guide (`seo_body`, see Guide) — the part
        // that gives a listing enough words about its subject to rank for it —
        // and its questions again as FAQPage data. Same first-page-only rule,
        // or the same text on every page of a listing is duplicate content.
        $about = null;
        $owner = null;

        if ($page === 1 && $brand) {
            $owner = $brand;
            $text = trim(strip_tags((string) $brand->description));
            $about = ['heading' => 'دربارهٔ کفش '.$brand->name, 'text' => $text];
        } elseif ($page === 1 && $category && $heading === $category->name) {
            $owner = $category;
            $text = trim(strip_tags((string) ($category->seo_description ?: $category->description)));
            $about = ['heading' => 'دربارهٔ '.$category->name, 'text' => $text];
        }

        $guide = Guide::blocks($owner?->seo_body);

        if ($about !== null) {
            $about['guide'] = $guide;
            $about = $about['text'] === '' && $guide === [] ? null : $about;
        }

        // The searches this section answers, as links — the only way a
        // shopper or a crawler reaches a collection from inside the shop. A
        // section's own first page offers its own; the whole listing offers
        // them all. Never on a brand's page or a filtered one.
        $plain = $page === 1 && ! $brand && ! $filters['sale'] && ! $filters['cut'];
        $collections = ! $plain ? [] : array_filter(
            Collections::listed(),
            fn (array $c) => $category ? $c['category'] === $category->slug && $heading === $category->name : $heading === self::EVERYTHING,
        );

        return [
            'about' => $about,
            'collections' => $collections,
            'title' => $title,
            'description' => Str::limit(preg_replace('/\s+/u', ' ', $description), 160, ''),
            'robots' => '',
            'canonical' => $canonical,
            'data' => [
                PageFacts::collection($heading, $canonical, $products->getCollection()),
                PageFacts::trail($trail),
                ...array_filter([$about ? Guide::faq($guide) : null]),
            ],
        ];
    }

    /**
     * A collection's own words for a search engine. Its address is the
     * canonical whatever else was ticked on it — sorting and the boxes narrow
     * one listing rather than making another — and an empty one, a search the
     * shop has stopped having an answer to, is `noindex` until it fills.
     *
     * @param  array{slug: string, name: string, description: string, category: string, words: list<string>, guide: string}  $collection
     * @return array<string, mixed>
     */
    private function collectionSeo(array $collection, ?Category $category, int $page, LengthAwarePaginator $products): array
    {
        $address = Canonical::url(storefront_route('collection', $collection['slug']));
        $canonical = $address.($page > 1 ? '?page='.$page : '');

        $trail = [config('storefront.seo.site_name') => Canonical::url(storefront_route('home'))];

        if ($category) {
            $trail[$category->name] = Canonical::url(storefront_route('category', $category));
        }

        $trail[$collection['name']] = $address;

        $guide = $page === 1 ? Guide::blocks($collection['guide']) : [];

        return [
            'about' => $guide === [] ? null : ['heading' => 'دربارهٔ '.$collection['name'], 'text' => '', 'guide' => $guide],
            'title' => 'خرید '.$collection['name'].($page > 1 ? ' — صفحه '.fa_number($page) : ''),
            'description' => Str::limit($collection['description'], 160, ''),
            'robots' => $products->total() === 0 ? 'noindex,follow' : '',
            'canonical' => $canonical,
            'data' => array_values(array_filter([
                PageFacts::collection($collection['name'], $canonical, $products->getCollection()),
                PageFacts::trail($trail),
                Guide::faq($guide),
            ])),
            'collections' => [],
        ];
    }

    /**
     * What the page calls itself.
     *
     * The sale reads as a qualifier on whatever else was asked for — «صندل، با
     * تخفیف» — rather than replacing it, so arriving from the drawer's
     * «تخفیف‌دارها» and then picking a category still says both things. **The
     * brand is a qualifier of the same kind**, and it is here because of where
     * the shopper arrives from: «وقتی روش زده میشه وارد فروشگاه بشه و همه اون
     * موجودی هارو نشون بده» — the home page's brand tile opens this listing
     * filtered to one brand, and a page that answered «همه محصولات» read as a
     * filter that had not taken.
     *
     * One brand only. Two or three ticked in the rail is a list the shopper
     * built and can see ticked; spelling it back into the heading says nothing
     * and gets long. A search says what was searched for and nothing else.
     *
     * @param  array<string, mixed>  $filters
     */
    private function heading(array $filters): string
    {
        if ($filters['collection'] ?? null) {
            $brand = count($filters['brand']) === 1 ? Brand::where('slug', $filters['brand'][0])->value('name') : null;

            return $brand ? $filters['collection']['name'].'، '.$brand : $filters['collection']['name'];
        }

        if ($filters['q']) {
            return "نتیجه جست‌وجو برای «{$filters['q']}»";
        }

        $brand = count($filters['brand']) === 1
            // One lookup, and only on a page that asked for a brand. A slug
            // nobody has is not a heading — the listing below it is empty and
            // says so in its own words.
            ? Brand::where('slug', $filters['brand'][0])->value('name')
            : null;

        return $this->qualify($this->withoutTheBrand($filters), $brand);
    }

    /**
     * The heading as it read before a brand could be part of it.
     *
     * @param  array<string, mixed>  $filters
     */
    private function withoutTheBrand(array $filters): string
    {
        if ($filters['cut']) {
            $cut = 'تخفیف ٪'.fa_number($filters['cut']).' و بیشتر';

            return $filters['category'] ? $filters['category']->name.'، '.$cut : $cut;
        }

        if ($filters['sale']) {
            return $filters['category']
                ? $filters['category']->name.'، با تخفیف'
                : 'تخفیف‌دارها';
        }

        return $filters['category']?->name ?? self::EVERYTHING;
    }

    /**
     * The brand added to whatever the page was already called — except when
     * nothing else was asked for, where the brand *is* the answer.
     */
    private function qualify(string $heading, ?string $brand): string
    {
        if ($brand === null) {
            return $heading;
        }

        return $heading === self::EVERYTHING ? $brand : $heading.'، '.$brand;
    }
}
