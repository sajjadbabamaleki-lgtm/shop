<?php

namespace App\Support\Seo;

use App\Models\Article;
use App\Models\BranchOffer;
use App\Models\Product;
use App\Models\ProductComment;
use App\Models\Variant;
use Illuminate\Support\Str;

/**
 * What a machine reading a page is told about the thing on it.
 *
 * **ترب, twice, about the same shop:** «لینک‌های ارسالی شما همچنان فاقد محصول
 * می‌باشند و محتوای کالا در آن‌ها یافت نمی‌شود. این موارد مربوط به زیرساخت سایت
 * شماست.» Measured from a runner on 2026-09-19, against a live, in-stock,
 * perfectly ordinary product page:
 *
 *     title:     <title>VikyPlus</title>      ← the shop's name, not the shoe
 *     og:title:  (none)
 *     json-ld:   0 blocks
 *     itemprop:  0 attributes
 *     canonical: (none)
 *     description: the same one sentence as every other page on the site
 *
 * The shoe's name, its price and its stock were all on the page as *words for
 * a person*, and there was not one field on it that a program is meant to
 * read. A crawler asking «which product is this, what does it cost, is it in
 * stock» got nothing from any of the places it is supposed to look — so
 * «محتوای کالا یافت نمی‌شود» is a literally accurate description of this site,
 * and had been since the first product page was built.
 *
 * This class is the answer to that question, in one place, so the `<head>`,
 * the Open Graph tags and the JSON-LD can never disagree about what the page
 * is selling — three copies of one fact is how one of them goes stale.
 *
 * **Amounts are Rial and are declared as `IRR`, which is what they are.**
 * `TorobFeedController` divides by ten because ترب's own schema asks for
 * Toman; schema.org asks for a currency code beside the number, so here the
 * honest pair is the stored Rial and `IRR`. The two are not inconsistent —
 * they are the same money answering two different questions, and both say so
 * where they are written.
 */
class PageFacts
{
    /** Persian text with no room to breathe reads badly as a search result. */
    private const DESCRIPTION_LIMIT = 160;

    /**
     * The `<title>` for one shoe.
     *
     * `seo_title` first: the column has been on `products` since the first
     * migration and nothing has ever read it, which is why every page on this
     * site is called «VikyPlus». The panel can fill it; the shoe's own name is
     * what it falls back to, and that alone is the whole of the fix.
     */
    public static function title(Product $product): string
    {
        $own = trim((string) $product->seo_title);

        if ($own !== '') {
            return $own;
        }

        return self::nameWithColour($product);
    }

    /**
     * The shoe's name, with its colour when the name does not already carry it.
     *
     * This catalogue names a colourway two ways (CLAUDE.md, under
     * `ProductByOldAddress`): «کتونی گلدن گوس رنگ صورتی» carries it, and five
     * «کتونی نایک وومرو» do not — five pages with one title, which
     * a search engine reads as one page five times and shows once. The colour
     * is the panel's own `display_color`, only when the shoe has exactly one,
     * and only when the title does not contain it already, folded.
     */
    public static function nameWithColour(Product $product): string
    {
        $own = self::colourStart((string) $product->title);
        $title = self::withoutColourWord((string) $product->title);
        $colour = self::colourOf($product);

        if ($colour === null || $own !== null || str_contains(fold_persian($title), fold_persian($colour))) {
            return $title;
        }

        return $title.' '.$colour;
    }

    /**
     * A name with the word «رنگ» taken out before its colour: «کتونی گلدن گوس
     * رنگ صورتی» reads «کتونی گلدن گوس صورتی». «رنگ‌ها لازم نیست نوشته بشه
     * … همون بزنه سفید مشکی» (2026-12-03). Only how a name is *shown* — the
     * stored title and the slug keep it, and `colourInSlug()` and
     * `ProductByOldAddress` still read it there.
     */
    /**
     * Where a name's own colour begins, as a word index, or null when it names
     * none. «پوما ها و جردن های گردن A … خودم از قبل رنگاشونو زدم اما تو باز
     * برای اونها رنگ زدی» (2026-12-04): a title the shop wrote a colour into
     * is not given a second one. The first test was only «does the title
     * contain *this* colour», and a title saying «مشکی سفید» beside a size
     * saying «سفید مشکی», or a colour read off the slug in other words, failed
     * it and got both. Any colour word counts — the panel's own
     * `display_color` vocabulary as well as the list below.
     */
    public static function colourStart(string $title): ?int
    {
        $vocabulary = self::colourVocabulary();

        foreach (preg_split('/\s+/u', trim($title)) as $i => $word) {
            $folded = fold_persian($word);

            if ($folded === 'رنگ' || isset($vocabulary[$folded])) {
                return $i;
            }
        }

        return null;
    }

    /** Colour words that name a colour on their own, folded, as keys. */
    private const COLOUR_WORDS = [
        'سفید', 'مشکی', 'سیاه', 'قرمز', 'آبی', 'سرمه', 'سرمه‌ای', 'سرمه‌اي', 'طوسی',
        'خاکستری', 'کرم', 'کرمی', 'قهوه', 'قهوه‌ای', 'شکلاتی', 'صورتی', 'بنفش',
        'سبز', 'زرد', 'نارنجی', 'طلایی', 'نقره', 'نقره‌ای', 'بژ', 'زرشکی',
        'کالباسی', 'یاسی', 'گلبهی', 'شیری', 'استخوانی', 'نسکافه', 'نسکافه‌ای',
        'زیتونی', 'لیمویی', 'فیروزه‌ای', 'سرخابی', 'عسلی', 'خاکی', 'یشمی',
        'برنزی', 'ذغالی', 'مدادی', 'آجری', 'کاراملی', 'فیروزه', 'موکا', 'پسته',
        'پسته‌ای', 'لجنی', 'شتری', 'نباتی', 'تیره', 'روشن',
    ];

    /** @return array<string, true> */
    private static function colourVocabulary(): array
    {
        static $words = null;

        if ($words !== null) {
            return $words;
        }

        $words = [];

        foreach (self::COLOUR_WORDS as $word) {
            $words[fold_persian($word)] = true;
        }

        // Whatever the panel has called a colour, word by word — but never
        // the two-letter tail of «قهوه ای» on its own, which is also «ای».
        $used = rescue(fn () => Variant::query()->whereNotNull('display_color')->distinct()->pluck('display_color')->all(), [], false);

        foreach ($used as $colour) {
            foreach (preg_split('/[\s\-و]+/u', (string) $colour) as $word) {
                $folded = fold_persian($word);

                if (mb_strlen($folded) > 2 && $folded !== fold_persian(self::UNKNOWN_COLOUR) && ! preg_match('/[A-Za-z0-9]/', $folded)) {
                    $words[$folded] = true;
                }
            }
        }

        return $words;
    }

    public static function withoutColourWord(string $title): string
    {
        return trim((string) preg_replace('/(^|\s)رنگ\s+(?!موجود)/u', '$1', trim($title)));
    }

    /**
     * The one colour a product is sold in, or null when that is not known.
     *
     * The panel's own `display_color` when every active size shares one that
     * is not «نامشخص»; otherwise the words after «رنگ» in the slug, which is
     * where `basalam:import` writes it («…-رنگ-نقره-ای-Nike…»).
     */
    public static function colourOf(Product $product): ?string
    {
        $colours = $product->variants
            ->filter(fn (Variant $v) => $v->status === 'active')
            ->pluck('display_color')
            ->map(fn ($c) => trim((string) $c))
            ->filter(fn ($c) => $c !== '' && fold_persian($c) !== fold_persian(self::UNKNOWN_COLOUR))
            ->unique(fn ($c) => fold_persian($c))
            ->values();

        return $colours->count() === 1 ? $colours->first() : self::colourInSlug((string) $product->slug);
    }

    /** What the panel and the importer write when a colour is not known. */
    private const UNKNOWN_COLOUR = 'نامشخص';

    /**
     * The Persian words after «رنگ» in a slug, up to the first Latin word:
     * «کتونی-نایک-وی-تو-کی-Nike-V2K-رنگ-نقره-ای» → «نقره ای». Null when the
     * slug names no colour.
     */
    private static function colourInSlug(string $slug): ?string
    {
        $words = explode('-', $slug);
        $at = array_search('رنگ', $words, true);

        if ($at === false) {
            return null;
        }

        $colour = [];

        foreach (array_slice($words, $at + 1) as $word) {
            if ($word === '' || preg_match('/[A-Za-z0-9]/', $word)) {
                break;
            }

            $colour[] = $word;
        }

        // «قهوه-ای» is one colour written as two slug words; joined with a
        // space it reads «قهوه ای», which is how the shop spells it.
        $text = implode(' ', $colour);

        return $text === '' ? null : $text;
    }

    /**
     * The trail to a shoe: the shop, its first section, the shoe.
     */
    public static function breadcrumbs(Product $product, string $url): array
    {
        $trail = [config('storefront.seo.site_name') => Canonical::url(storefront_route('home'))];

        if ($category = $product->categories->first()) {
            $trail[$category->name] = Canonical::url(storefront_route('category', $category));
        }

        $trail[self::nameWithColour($product)] = $url;

        return self::trail($trail);
    }

    /**
     * schema.org's BreadcrumbList from name ⇒ absolute URL, in order.
     *
     * @param  array<string, string>  $trail
     */
    public static function trail(array $trail): array
    {
        $items = [];
        $position = 1;

        foreach ($trail as $name => $url) {
            $items[] = [
                '@type' => 'ListItem',
                'position' => $position++,
                'name' => (string) $name,
                'item' => $url,
            ];
        }

        return [
            '@context' => 'https://schema.org',
            '@type' => 'BreadcrumbList',
            'itemListElement' => $items,
        ];
    }

    /**
     * Who the shop is and how it is searched — the home page's two blocks.
     *
     * `SearchAction` is what lets a search engine draw a search box under the
     * shop's own result; the target is the listing's search, which already
     * reads `q`.
     */
    public static function site(): array
    {
        $home = Canonical::url(storefront_route('home'));
        $contact = config('storefront.contact');

        return [
            [
                '@context' => 'https://schema.org',
                '@type' => 'OnlineStore',
                'name' => config('storefront.seo.site_name'),
                'alternateName' => 'VikyPlus',
                'url' => $home,
                'logo' => Canonical::url(url(config('storefront.seo.logo'))),
                'telephone' => $contact['phone'] ?? null,
                'address' => [
                    '@type' => 'PostalAddress',
                    'streetAddress' => $contact['address'] ?? null,
                    'addressLocality' => 'تهران',
                    'addressCountry' => 'IR',
                ],
                'sameAs' => array_values(array_filter([$contact['whatsapp_href'] ?? null])),
                'hasMerchantReturnPolicy' => self::returnPolicy(),
            ],
            [
                '@context' => 'https://schema.org',
                '@type' => 'WebSite',
                'name' => config('storefront.seo.site_name'),
                'url' => $home,
                'inLanguage' => 'fa-IR',
                'potentialAction' => [
                    '@type' => 'SearchAction',
                    'target' => [
                        '@type' => 'EntryPoint',
                        'urlTemplate' => Canonical::url(storefront_route('search')).'?q={search_term_string}',
                    ],
                    'query-input' => 'required name=search_term_string',
                ],
            ],
        ];
    }

    /**
     * One article, as schema.org's Article.
     */
    public static function article(Article $article, string $url): array
    {
        return array_filter([
            '@context' => 'https://schema.org',
            '@type' => 'Article',
            'headline' => $article->title,
            'description' => $article->summary(),
            'url' => $url,
            'mainEntityOfPage' => $url,
            'image' => $article->image ? Canonical::url(url($article->image)) : null,
            'datePublished' => $article->published_at?->toAtomString(),
            'dateModified' => $article->updated_at?->toAtomString(),
            'inLanguage' => 'fa-IR',
            'author' => ['@type' => 'Organization', 'name' => config('storefront.seo.site_name')],
            'publisher' => [
                '@type' => 'Organization',
                'name' => config('storefront.seo.site_name'),
                'logo' => ['@type' => 'ImageObject', 'url' => Canonical::url(url(config('storefront.seo.logo')))],
            ],
        ], fn ($value) => $value !== null && $value !== '');
    }

    /**
     * The questions on a page, as schema.org's FAQPage.
     *
     * Read off the rendered `partials/faq-items` rather than written a second
     * time: the answers are built from the application (the delivery answer is
     * the shipping methods the checkout offers), and a second copy of them here
     * would be the copy that goes stale.
     */
    public static function faq(string $html): ?array
    {
        preg_match_all('~<summary>(.*?)</summary>\s*<div class="vp-faq-a">(.*?)</div>\s*</details>~su', $html, $found, PREG_SET_ORDER);

        $clean = fn (string $text): string => trim((string) preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($text), ENT_QUOTES)));

        $questions = [];

        foreach ($found as [, $question, $answer]) {
            $questions[] = [
                '@type' => 'Question',
                'name' => $clean($question),
                'acceptedAnswer' => ['@type' => 'Answer', 'text' => $clean($answer)],
            ];
        }

        return $questions === [] ? null : [
            '@context' => 'https://schema.org',
            '@type' => 'FAQPage',
            'mainEntity' => $questions,
        ];
    }

    /**
     * A listing: what it is called, and the shoes on this page of it, in order.
     *
     * @param  iterable<Product>  $products
     */
    public static function collection(string $name, string $url, iterable $products): array
    {
        $items = [];
        $position = 1;

        foreach ($products as $product) {
            $items[] = [
                '@type' => 'ListItem',
                'position' => $position++,
                'url' => Canonical::url(storefront_route('product', $product)),
                'name' => self::nameWithColour($product),
            ];
        }

        return [
            '@context' => 'https://schema.org',
            '@type' => 'CollectionPage',
            'name' => $name,
            'url' => $url,
            'inLanguage' => 'fa-IR',
            'mainEntity' => [
                '@type' => 'ItemList',
                'numberOfItems' => count($items),
                'itemListElement' => $items,
            ],
        ];
    }

    /**
     * One sentence about this shoe, for the search result and the share card.
     *
     * The shop's own description when it has one, and otherwise a sentence
     * built from what the catalogue knows — brand, name, sizes. Never the
     * site-wide sentence: that is what made every product page look like the
     * same page to a crawler.
     */
    public static function description(Product $product, ?BranchOffer $offer = null): string
    {
        $written = trim((string) $product->seo_description);

        if ($written !== '') {
            return Str::limit(preg_replace('/\s+/u', ' ', strip_tags($written)), self::DESCRIPTION_LIMIT, '');
        }

        $own = preg_replace('/\s+/u', ' ', trim(strip_tags((string) $product->description)));

        if ($own !== '') {
            // A supplier writes one description per shoe and lists each colour
            // as its own product, so every colourway carried the same sentence
            // and Search Console counted 44 of them as duplicates of each other
            // (2026-12-09, «Duplicate, Google chose different canonical»). The
            // name with its colour goes first unless the sentence already says
            // which colour this page is. A description the shop wrote for this
            // page in `seo_description` is used as it stands, above.
            $name = self::nameWithColour($product);
            $colour = self::colourOf($product);

            if ($colour !== null && ! str_contains(fold_persian($own), fold_persian($colour))) {
                $own = $name.' — '.$own;
            }

            return Str::limit($own, self::DESCRIPTION_LIMIT, '');
        }

        $parts = [self::nameWithColour($product)];

        if ($product->brand?->name) {
            $parts[] = 'برند '.$product->brand->name;
        }

        // Persian digits one size at a time: `fa_number()` takes a number,
        // and a joined «۳۷، ۳۸» is a string. A bag's «تک‌سایز» is not a number
        // either, so it is passed through as the word it is.
        $sizes = $product->variants
            ->filter(fn (Variant $v) => $v->status === 'active')
            ->pluck('size_value')->filter()->unique()->sort()->values()
            ->map(fn ($size) => is_numeric($size) ? fa_number((int) $size) : (string) $size);

        if ($sizes->isNotEmpty()) {
            $parts[] = 'سایزهای '.$sizes->implode('، ');
        }

        if ($offer) {
            $parts[] = 'قیمت '.toman($offer->price);
        }

        $parts[] = 'خرید از ویکی پلاس با ارسال به سراسر ایران';

        return Str::limit(implode('، ', $parts), self::DESCRIPTION_LIMIT, '');
    }

    /**
     * schema.org's answer to «what is on this page», as an array ready for
     * `json_encode`.
     *
     * `AggregateOffer` and not `Offer`: a shoe here is several sizes, each its
     * own `branch_offers` row, and they are not always the same price — a
     * single `Offer` would have to pick one and would be wrong about the rest.
     * `lowPrice`/`highPrice` is the shape that says so truthfully, and a shop
     * with one price for every size still reports the same number twice.
     *
     * **Availability is the branch's shelf**, through `isSellable()`, which is
     * the same question the basket asks. A page that says InStock for a shoe
     * the checkout then refuses is worse than one that says nothing.
     */
    public static function product(Product $product, ?BranchOffer $offer, string $url, ?iterable $comments = null): array
    {
        $prices = $product->variants
            ->map(fn (Variant $v) => $v->offer?->status === 'active' ? $v->offer->price : null)
            ->filter()
            ->values();

        if ($prices->isEmpty() && $offer) {
            $prices = collect([$offer->price]);
        }

        $sellable = $product->variants->contains(fn (Variant $v) => $v->isSellable());

        $data = array_filter([
            '@context' => 'https://schema.org',
            '@type' => 'Product',
            'name' => self::nameWithColour($product),
            'description' => self::description($product, $offer),
            'url' => $url,
            'image' => self::images($product),
            'sku' => $product->defaultVariant?->sku,
            'brand' => $product->brand ? [
                '@type' => 'Brand',
                'name' => $product->brand->name,
            ] : null,
            'category' => self::googleCategory($product),
            'material' => $product->material ?: null,
        ], fn ($value) => $value !== null && $value !== '' && $value !== []);

        if ($prices->isNotEmpty()) {
            /*
             * One price for every size — which is how this shop prices nearly
             * every shoe — is an `Offer`, because Google's merchant listing
             * reads only that: an `AggregateOffer` passes «Product snippets»
             * and is invisible to «Merchant listings» (measured in its Rich
             * Results Test on a live Samba page, 2026-12-04). Sizes priced
             * differently keep the range, which is then the true statement.
             */
            $single = (int) $prices->min() === (int) $prices->max();

            $data['offers'] = array_filter([
                '@type' => $single ? 'Offer' : 'AggregateOffer',
                'priceCurrency' => 'IRR',
                'price' => $single ? (int) $prices->min() : null,
                'lowPrice' => $single ? null : (int) $prices->min(),
                'highPrice' => $single ? null : (int) $prices->max(),
                'offerCount' => $single ? null : $prices->count(),
                'itemCondition' => 'https://schema.org/NewCondition',
                'availability' => $sellable
                    ? 'https://schema.org/InStock'
                    : 'https://schema.org/OutOfStock',
                'url' => $url,
                'shippingDetails' => self::shipping(),
                'hasMerchantReturnPolicy' => self::returnPolicy(),
            ], fn ($value) => $value !== null);
        }

        if ($comments !== null && ($rating = self::rating($comments)) !== []) {
            $data += $rating;
        }

        return $data;
    }

    /**
     * The shop's section, as Google's product taxonomy names it.
     *
     * `category` used to carry the section's own Persian name («ونس و
     * کتونی»), and Search Console's merchant-listings report flagged it on
     * 2026-12-11 as «Invalid value in field 'category'»: Google reads that
     * field against its own taxonomy, by path or by number, and a free word is
     * neither. The breadcrumb already carries the Persian section, so nothing
     * a person reads is lost. A section with no entry here sends no category
     * rather than a guess.
     */
    public const GOOGLE_CATEGORIES = [
        'majlesi' => 'Apparel & Accessories > Shoes',
        'sneaker' => 'Apparel & Accessories > Shoes',
        'college' => 'Apparel & Accessories > Shoes',
        'sandal' => 'Apparel & Accessories > Shoes',
        'boot' => 'Apparel & Accessories > Shoes',
        'bag-set' => 'Apparel & Accessories > Shoes',
        'accessory' => 'Apparel & Accessories',
        'sport-set' => 'Apparel & Accessories > Clothing > Activewear',
    ];

    public static function googleCategory(Product $product): ?string
    {
        foreach ($product->categories as $category) {
            if (isset(self::GOOGLE_CATEGORIES[$category->slug])) {
                return self::GOOGLE_CATEGORIES[$category->slug];
            }
        }

        return null;
    }

    /**
     * How a shoe reaches somebody, as the shop's own pages say it.
     *
     * The numbers are `storefront.content`'s — the same ones `/terms` and
     * `/faq` print — so Google is told nothing the site does not tell a
     * shopper: dispatched within `dispatch_days`, then the carrier's
     * `delivery_days_min`–`max`. **No `shippingRate`, on purpose**: the shop
     * sends most parcels پس‌کرایه, where the carrier names its own tariff at
     * the door, so any figure here would be one nobody quoted — and a rate of
     * nought would tell a search result delivery is free. Google treats the
     * missing rate as a warning, not an error.
     */
    public static function shipping(): array
    {
        $content = config('storefront.content');

        return [
            '@type' => 'OfferShippingDetails',
            'shippingDestination' => ['@type' => 'DefinedRegion', 'addressCountry' => 'IR'],
            'deliveryTime' => [
                '@type' => 'ShippingDeliveryTime',
                'handlingTime' => ['@type' => 'QuantitativeValue', 'minValue' => 0, 'maxValue' => (int) $content['dispatch_days'], 'unitCode' => 'DAY'],
                'transitTime' => ['@type' => 'QuantitativeValue', 'minValue' => (int) $content['delivery_days_min'], 'maxValue' => (int) $content['delivery_days_max'], 'unitCode' => 'DAY'],
            ],
        ];
    }

    /**
     * The exchange rule of `/terms` §۶, as schema.org's MerchantReturnPolicy.
     *
     * An exchange for another size only (`ExchangeRefund`), within
     * `exchange_days` of delivery, posted back at the customer's cost
     * (`ReturnFeesCustomerResponsibility`). Change the page and this follows,
     * because both read the same config.
     */
    public static function returnPolicy(): array
    {
        return [
            '@type' => 'MerchantReturnPolicy',
            'applicableCountry' => 'IR',
            'returnPolicyCategory' => 'https://schema.org/MerchantReturnFiniteReturnWindow',
            'merchantReturnDays' => (int) config('storefront.content.exchange_days'),
            'returnMethod' => 'https://schema.org/ReturnByMail',
            'returnFees' => 'https://schema.org/ReturnFeesCustomerResponsibility',
            'refundType' => 'https://schema.org/ExchangeRefund',
            'merchantReturnLink' => Canonical::url(storefront_route('terms')),
        ];
    }

    /**
     * Stars beside the shoe in a search result, from the shop's own reviews.
     *
     * Only what the page itself prints: published comments that carry a
     * score, written by somebody who bought the shoe (the comment form is
     * closed to anybody else — `ProductCommentController::boughtIt()`). No
     * rating is invented for a shoe nobody has scored; Google's rule and this
     * shop's are the same there, and the product page already draws no stars
     * in that case. At most five reviews are spelled out; the aggregate counts
     * them all.
     *
     * @param  iterable<ProductComment>  $comments
     */
    public static function rating(iterable $comments): array
    {
        $scored = collect($comments)->filter(fn ($c) => $c->rating !== null && (int) $c->rating >= 1)->values();

        if ($scored->isEmpty()) {
            return [];
        }

        $reviews = $scored->take(5)->map(fn ($c) => array_filter([
            '@type' => 'Review',
            'author' => ['@type' => 'Person', 'name' => $c->authorIsNumber() ? 'خریدار ویکی پلاس' : $c->authorName()],
            'reviewBody' => trim(strip_tags((string) $c->body)) ?: null,
            'datePublished' => $c->approved_at?->toDateString(),
            'reviewRating' => ['@type' => 'Rating', 'ratingValue' => (int) $c->rating, 'bestRating' => 5, 'worstRating' => 1],
        ], fn ($v) => $v !== null))->all();

        return [
            'aggregateRating' => [
                '@type' => 'AggregateRating',
                'ratingValue' => round((float) $scored->avg('rating'), 1),
                'ratingCount' => $scored->count(),
                'reviewCount' => $scored->count(),
                'bestRating' => 5,
                'worstRating' => 1,
            ],
            'review' => $reviews,
        ];
    }

    /**
     * The same shape for a shoe the shop has stopped selling.
     *
     * `Discontinued` is schema.org's own word for it, and saying it plainly is
     * the point: an aggregator that reads this knows to drop the address
     * rather than to keep asking why there is no product on it. That is the
     * conversation `shop/gone.blade.php` can only have in Persian prose.
     */
    public static function discontinued(Product $product, string $url): array
    {
        $data = self::product($product, null, $url);

        $data['offers'] = [
            '@type' => 'Offer',
            'priceCurrency' => 'IRR',
            'availability' => 'https://schema.org/Discontinued',
            'url' => $url,
        ];

        return $data;
    }

    /** Every photograph, absolute, the main one first. Their rule and ours. */
    private static function images(Product $product): array
    {
        $primary = $product->primaryMedia();

        return $product->media
            ->sortByDesc(fn ($media) => $media->is($primary))
            ->map(fn ($media) => Canonical::url(url($media->path)))
            ->unique()
            ->values()
            ->all();
    }
}
