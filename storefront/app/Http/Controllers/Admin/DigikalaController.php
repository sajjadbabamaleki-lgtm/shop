<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\Brand;
use App\Models\Category;
use App\Models\DigikalaBrandMap;
use App\Models\DigikalaCategoryMap;
use App\Models\DigikalaListing;
use App\Models\DigikalaSetting;
use App\Models\Product;
use App\Support\Catalogue\OfferPrice;
use App\Support\Digikala\Attributes;
use App\Support\Digikala\Client;
use App\Support\Digikala\FollowUp;
use App\Support\Digikala\Keys;
use App\Support\Digikala\Kinds;
use App\Support\Digikala\Price;
use App\Support\Digikala\Refused;
use App\Support\Digikala\SendProduct;
use App\Support\Digikala\Siblings;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * «دیجی‌کالا» — sending this shop's shoes to the shop's Digikala seller
 * account, and keeping their price and stock in step afterwards.
 *
 * Three things have to be decided once before a shoe can go: what Digikala
 * calls each of this shop's sections (and the attributes that section asks
 * for), what it calls each brand and whether this shop sells that brand as
 * the original, and how much dearer Digikala's price is than the site's —
 * Digikala takes a commission the site does not pay. Everything after that
 * is a tick and a button.
 *
 * The token: Digikala's page asks for an RSA public key first and hands the
 * token back locked to it, so the pair is made on this server (`Keys`), the
 * public half is shown here to copy, and what Digikala shows is pasted back and
 * unlocked here — the private half never leaves. The token is stored
 * encrypted and never shown back. `DIGIKALA_TOKEN` on Liara still wins if set.
 *
 * Not branch-scoped: Digikala sells from central's shelf at central's prices.
 */
class DigikalaController extends Controller
{
    /** Sending is slow — photographs go up one at a time — so a press sends at most this many. */
    public const PER_PRESS = 10;

    public function index(Request $request, Client $client, TenantContext $tenant): View
    {
        $settings = DigikalaSetting::current();
        $q = trim((string) $request->query('q', ''));

        $products = Product::query()
            ->where('status', 'active')
            ->whereNotNull('published_at')
            ->with(['categories', 'brand', 'media', 'variants'])
            ->when($q !== '', function ($query) use ($q) {
                $folded = fold_persian($q);
                $query->where(fn ($w) => $w->where('title', 'ilike', "%{$q}%")->orWhere('title', 'ilike', "%{$folded}%")->orWhere('slug', 'ilike', "%{$q}%"));
            })
            ->orderByDesc('id')
            ->paginate(40)
            ->withQueryString();

        $listings = DigikalaListing::query()->whereIn('product_id', $products->pluck('id'))->get()->keyBy('product_id');

        $rows = $tenant->forBranch(Branch::central(), fn () => $products->getCollection()->map(function (Product $product) use ($listings, $settings) {
            $prices = $product->variants->filter->isListed()->map(fn ($v) => (int) $v->offer->price);
            $site = $prices->isEmpty() ? null : $prices->min();
            $listing = $listings->get($product->id);

            return [
                'product' => $product,
                'listing' => $listing,
                'site' => $site,
                'digikala' => $site === null ? null : Price::for($site, $listing, $settings),
                'blocker' => $site === null ? 'این کالا در فروشگاه اصلی قیمت فعال ندارد.' : SendProduct::blocker($product),
            ];
        }));

        return view('admin.digikala', [
            'configured' => $client->configured(),
            'publicKey' => app(Keys::class)->publicKey(),
            'webhook' => rtrim((string) config('storefront.seo.canonical_root', url('/')), '/').'/webhooks/digikala',
            'settings' => $settings,
            'rows' => $rows,
            'products' => $products,
            'q' => $q,
            'categories' => Category::query()->where('is_active', true)->orderBy('position')->get(),
            'categoryMaps' => DigikalaCategoryMap::query()->get()->keyBy('category_id'),
            'brands' => Brand::query()->where('is_active', true)->orderBy('position')->orderBy('name')->get(),
            'brandMaps' => DigikalaBrandMap::query()->get()->keyBy('brand_id'),
            'counts' => DigikalaListing::query()->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status'),
        ]);
    }

    /** Make this server's key pair, once. */
    public function makeKey(Keys $keys): RedirectResponse
    {
        try {
            $keys->make();
        } catch (Refused $e) {
            return back()->withErrors(['key' => $e->getMessage()]);
        }

        return redirect()->route('admin.digikala')->with('status', 'کلید ساخته شد. کلید عمومی را کپی کنید و در صفحهٔ توکن اختصاصی دیجی‌کالا بگذارید.');
    }

    /** Unlock and keep what Digikala's token page showed. The token is never shown back. */
    public function token(Request $request, Keys $keys): RedirectResponse
    {
        $data = $request->validate(['token' => ['required', 'string', 'max:20000']], ['token.required' => 'کد اعتبارسنجی را بگذارید.']);

        try {
            $keys->keepToken($data['token']);
        } catch (Refused $e) {
            return back()->withErrors(['token' => $e->getMessage()]);
        }

        return redirect()->route('admin.digikala')->with('status', 'توکن از دیجی‌کالا گرفته شد و پنل وصل است. حالا «ثبت وب‌هوک» را در دیجی‌کالا انجام دهید (قدم ۳).');
    }

    public function settings(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'markup_percent' => ['required', 'string', 'max:6'],
            'warranty_id' => ['nullable', 'string', 'max:12'],
            'lead_time' => ['required', 'string', 'max:3'],
            'order_limit' => ['required', 'string', 'max:3'],
        ]);

        $percent = (float) str_replace('/', '.', latin_digits($data['markup_percent']));
        if ($percent < 0 || $percent > 200) {
            return back()->withErrors(['markup_percent' => 'درصد باید بین ۰ و ۲۰۰ باشد.']);
        }

        DigikalaSetting::current()->forceFill([
            'markup_percent' => $percent,
            'warranty_id' => ($w = (int) latin_digits((string) $data['warranty_id'])) > 0 ? $w : null,
            'lead_time' => max(1, (int) latin_digits($data['lead_time'])),
            'shipping_type' => 'seller',
            'order_limit' => max(1, (int) latin_digits($data['order_limit'])),
        ])->save();

        return redirect()->route('admin.digikala')->with('status', 'تنظیمات دیجی‌کالا ذخیره شد.');
    }

    /**
     * One section's page: Digikala's sections matching a word, the one chosen,
     * and the attributes that section requires — read from Digikala each time
     * the page opens, because they add attributes and a stored copy would
     * quietly go stale.
     */
    public function category(Request $request, Category $category, Client $client): View
    {
        $map = DigikalaCategoryMap::query()->where('category_id', $category->id)->first();
        $search = trim((string) $request->query('find', ''));
        $found = [];
        $attributes = [];
        $problem = null;

        try {
            if ($search !== '') {
                $answer = $client->get('/open-api/v1/product-creation/search/category/v2/'.rawurlencode($search));
                $found = collect((array) data_get($answer, 'data.items', []))
                    ->map(fn ($i) => ['id' => (int) data_get($i, 'id'), 'text' => (string) data_get($i, 'text'), 'leaf' => (bool) data_get($i, 'leaf', true)])
                    ->filter(fn ($i) => $i['id'] > 0)
                    ->values()->all();
            }

            if ($map) {
                $attributes = Attributes::flatten($client->get('/open-api/v1/product-creation/attributes/'.$map->dk_category_id));
                $kinds = Kinds::of($client, (int) $map->dk_category_id);
            }
        } catch (Refused $e) {
            $problem = $e->getMessage();
        }
        $kinds ??= ['types' => [], 'divisions' => []];

        return view('admin.digikala-category', compact('category', 'map', 'search', 'found', 'attributes', 'problem', 'kinds'));
    }

    public function chooseCategory(Request $request, Category $category): RedirectResponse
    {
        $data = $request->validate(['dk_category_id' => ['required', 'integer', 'min:1'], 'dk_category_title' => ['nullable', 'string', 'max:255']]);

        $map = DigikalaCategoryMap::query()->firstOrNew(['category_id' => $category->id]);
        if ((int) $map->dk_category_id !== (int) $data['dk_category_id']) {
            $map->attributes = [];
        }
        $map->forceFill(['dk_category_id' => $data['dk_category_id'], 'dk_category_title' => $data['dk_category_title'] ?? null])->save();

        return redirect()->route('admin.digikala.category', $category)->with('status', 'دسته وصل شد. حالا ویژگی‌هایش را پر کنید.');
    }

    public function categoryDetails(Request $request, Category $category): RedirectResponse
    {
        $map = DigikalaCategoryMap::query()->where('category_id', $category->id)->firstOrFail();
        $data = $request->validate([
            'attr' => ['array'],
            'package_length' => ['required', 'string', 'max:5'],
            'package_width' => ['required', 'string', 'max:5'],
            'package_height' => ['required', 'string', 'max:5'],
            'package_weight' => ['required', 'string', 'max:6'],
        ]);

        $attributes = Attributes::fromRequest($request);

        $map->forceFill([
            'attributes' => $attributes,
            'product_type_id' => ((int) $request->input('product_type_id')) ?: null,
            'division_id' => ((int) $request->input('division_id')) ?: null,
            'origin' => array_key_exists((string) $request->input('origin'), DigikalaCategoryMap::ORIGINS) ? $request->input('origin') : null,
            'general_mefa_id' => latin_digits(trim((string) $request->input('general_mefa_id'))) ?: null,
            'package_length' => max(1, (int) latin_digits($data['package_length'])),
            'package_width' => max(1, (int) latin_digits($data['package_width'])),
            'package_height' => max(1, (int) latin_digits($data['package_height'])),
            'package_weight' => max(1, (int) latin_digits($data['package_weight'])),
        ])->save();

        return redirect()->route('admin.digikala.category', $category)->with('status', 'ویژگی‌های دسته ذخیره شد.');
    }

    public function brand(Request $request, Brand $brand, Client $client): View
    {
        $map = DigikalaBrandMap::query()->where('brand_id', $brand->id)->first();
        $search = trim((string) $request->query('find', $brand->name));
        $found = [];
        $problem = null;

        try {
            $answer = $client->get('/open-api/v1/product-creation/brand', ['search' => ['title_fa' => $search]]);
            $found = collect((array) (data_get($answer, 'data.items') ?? data_get($answer, 'data', [])))
                ->map(fn ($i) => ['id' => (int) data_get($i, 'id'), 'text' => trim(data_get($i, 'title_fa', '').' '.data_get($i, 'title_en', ''))])
                ->filter(fn ($i) => $i['id'] > 0)
                ->values()->all();
        } catch (Refused $e) {
            $problem = $e->getMessage();
        }

        return view('admin.digikala-brand', compact('brand', 'map', 'search', 'found', 'problem'));
    }

    public function chooseBrand(Request $request, Brand $brand): RedirectResponse
    {
        $data = $request->validate([
            'dk_brand_id' => ['required', 'integer', 'min:1'],
            'dk_brand_title' => ['nullable', 'string', 'max:255'],
            'original' => ['nullable', 'boolean'],
        ]);

        DigikalaBrandMap::query()->updateOrCreate(['brand_id' => $brand->id], [
            'dk_brand_id' => $data['dk_brand_id'],
            'dk_brand_title' => $data['dk_brand_title'] ?? null,
            'original' => (bool) ($data['original'] ?? false),
        ]);

        return redirect()->route('admin.digikala')->with('status', 'برند «'.$brand->name.'» به دیجی‌کالا وصل شد.');
    }

    public function forgetBrand(Brand $brand): RedirectResponse
    {
        DigikalaBrandMap::query()->where('brand_id', $brand->id)->delete();

        return redirect()->route('admin.digikala')->with('status', 'کالاهای «'.$brand->name.'» از این به بعد با برند «متفرقه» فرستاده می‌شوند.');
    }

    /** A price for one shoe on Digikala that is not the markup's. Empty puts the markup back. */
    public function price(Request $request, Product $product): RedirectResponse
    {
        $typed = trim((string) $request->input('price_override', ''));
        $rial = null;

        if ($typed !== '') {
            try {
                $rial = OfferPrice::rial($typed);
            } catch (\Throwable) {
                return back()->withErrors(['price_override' => 'قیمت را به تومان و فقط با عدد بنویسید.']);
            }
        }

        DigikalaListing::query()->firstOrNew(['product_id' => $product->id], ['status' => 'draft'])
            ->forceFill(['price_override' => $rial])->save();

        return back()->with('status', $rial === null
            ? 'قیمت دیجی‌کالای «'.$product->title.'» دوباره از درصد افزایش حساب می‌شود.'
            : 'قیمت دیجی‌کالای «'.$product->title.'» شد '.toman($rial).'.');
    }

    public function send(Request $request, SendProduct $sender): RedirectResponse
    {
        $ids = array_slice(array_map('intval', (array) $request->input('products', [])), 0, self::PER_PRESS);
        if ($ids === []) {
            return back()->withErrors(['products' => 'هیچ کالایی تیک نخورده است.']);
        }

        @set_time_limit(300);
        $sent = 0;
        $failed = [];

        foreach (Product::query()->whereIn('id', $ids)->with(['categories', 'brand', 'media'])->get() as $product) {
            $listing = $sender->run($product);
            $listing->status === 'failed' ? $failed[] = $product->title.': '.$listing->note : $sent++;
        }

        $message = fa_number($sent).' کالا در دیجی‌کالا ساخته شد؛ در پنل دیجی‌کالا روی هر کدام «انتشار کالا» را بزنید تا برای بررسی برود.';

        $back = back()->with('status', $message);

        return $failed === [] ? $back : $back->withErrors(['send' => implode(' | ', $failed)]);
    }

    public function followUp(FollowUp $followUp): RedirectResponse
    {
        @set_time_limit(300);
        $done = $followUp->run();

        return back()->with('status', 'بررسی شد: '.fa_number($done['approved']).' کالا تأیید و سایزهایش ساخته شد، '
            .fa_number($done['synced']).' سایز قیمت یا موجودی‌اش به‌روز شد.'
            .($done['failed'] ? ' '.fa_number($done['failed']).' مورد خطا داد؛ یادداشت هر کالا را ببینید.' : ''));
    }

    /** @see Attributes::flatten() */
    public static function attributes(array $answer): array
    {
        return Attributes::flatten($answer);
    }

    /**
     * One shoe's answers to Digikala, before it goes: what its own name and
     * description say, what the section says, and the shoe's own corrections,
     * each marked with where it came from.
     */
    public function product(Product $product, Client $client): View
    {
        $product->load(['categories', 'brand']);
        $section = SendProduct::sectionFor($product);
        $listing = DigikalaListing::query()->where('product_id', $product->id)->first();
        $definitions = [];
        $kinds = ['types' => [], 'divisions' => []];
        $problem = null;

        if ($section) {
            try {
                $definitions = Attributes::flatten($client->get('/open-api/v1/product-creation/attributes/'.$section->dk_category_id));
                $kinds = Kinds::of($client, (int) $section->dk_category_id);
            } catch (Refused $e) {
                $problem = $e->getMessage();
            }
        }

        $answers = Attributes::for($product, $section, $definitions, $listing);

        return view('admin.digikala-product', [
            'product' => $product,
            'section' => $section,
            'definitions' => $definitions,
            'answers' => $answers,
            'missing' => Attributes::missing($definitions, $answers),
            'problem' => $problem,
            'kinds' => $kinds,
            'listing' => $listing,
            'siblings' => Siblings::of($product)->map(fn (Product $p) => [
                'product' => $p,
                'listing' => DigikalaListing::query()->where('product_id', $p->id)->first(),
            ]),
        ]);
    }

    /**
     * Saves a shoe's answers, and the same answers for the other colours of it
     * that were ticked — they are one shoe to Digikala's questions. «ذخیره و
     * ارسال» then sends this one and the ticked ones in one press.
     */
    public function productAnswers(Request $request, Product $product, SendProduct $sender): RedirectResponse
    {
        $answers = Attributes::fromRequest($request);
        $type = ((int) $request->input('product_type_id')) ?: null;

        $chosen = array_map('intval', (array) $request->input('siblings', []));
        $siblings = Siblings::of($product)->filter(fn (Product $p) => in_array($p->id, $chosen, true));
        $all = collect([$product])->merge($siblings);

        foreach ($all as $shoe) {
            $listing = DigikalaListing::query()->firstOrNew(['product_id' => $shoe->id], ['status' => 'draft']);
            $listing->forceFill(['answers' => $answers, 'product_type_id' => $type])->save();
        }

        $saved = $siblings->isEmpty()
            ? 'ویژگی‌های «'.$product->title.'» برای دیجی‌کالا ذخیره شد.'
            : 'ویژگی‌ها برای «'.$product->title.'» و '.fa_number($siblings->count()).' رنگ دیگرش ذخیره شد.';

        if (! $request->boolean('and_send')) {
            return redirect()->route('admin.digikala.product', $product)->with('status', $saved);
        }

        @set_time_limit(300);
        $sent = 0;
        $failed = [];
        foreach ($all->take(self::PER_PRESS) as $shoe) {
            $shoe->load(['categories', 'brand', 'media']);
            $listing = $sender->run($shoe);
            $listing->status === 'failed' ? $failed[] = $shoe->title.': '.$listing->note : $sent++;
        }

        $back = redirect()->route('admin.digikala.product', $product)
            ->with('status', $saved.' '.fa_number($sent).' کالا در دیجی‌کالا ساخته شد؛ در پنل دیجی‌کالا روی هر کدام «انتشار کالا» را بزنید تا برای بررسی برود.');

        return $failed === [] ? $back : $back->withErrors(['send' => implode(' | ', $failed)]);
    }
}
