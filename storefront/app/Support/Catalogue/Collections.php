<?php

namespace App\Support\Catalogue;

use App\Models\Product;
use App\Support\Search;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;

/**
 * Pages for the searches people actually type, at addresses of their own.
 *
 * «کتونی سفید زنانه» and «ونس زنانه» are searched for far more often than
 * «ویکی پلاس», and until these existed the only answer the shop had was a
 * query string — `/search?q=سفید` — which is `noindex` and canonicalises
 * away, so a search engine had nothing to rank. Each collection is a listing
 * narrowed to one section and to products whose *name* carries one of its
 * words, folded on both sides the way search is; it has its own heading,
 * title, sentence and buying guide (`App\Support\Seo\Guide`), and it is in
 * the sitemap.
 *
 * **A name is the honest filter here.** `color_family` is mostly
 * «unspecified» on this catalogue — the importer cannot always read one — and
 * the colour is in every title, which is also what a shopper reads. Written
 * against the live catalogue of 2026-12-05; a collection that empties because
 * the shop stopped selling something is still a page (it says so), and drops
 * out of the sitemap and out of the links to it until it fills again.
 *
 * Copy rules are the guides' (see the 2026-12-05 guide migration): no «اصل»,
 * no prices, counts or sizes, only what the shop really does.
 */
final class Collections
{
    private const DELIVERY = 'سفارش حداکثر ظرف ۳ روز کاری آماده و ارسال می‌شود و معمولاً ۳ تا ۵ روز بعد به دستتان می‌رسد؛ ارسال به همهٔ شهرهای ایران است.';

    private const SIZE = 'جدول سایز ویکی پلاس را ببینید و طول پایتان را با سانتی‌متر اندازه بگیرید؛ اگر بین دو سایز افتادید، سایز بزرگ‌تر را بگیرید. برای همان مدل هم می‌توانید در واتساپ بپرسید.';

    private const EXCHANGE = 'تعویض سایز تا ۳ روز بعد از تحویل پذیرفته می‌شود، برای کفشی که پوشیده نشده و با جعبه برگردد؛ هزینهٔ ارسال برگشت با خریدار است. شرایط کامل در صفحهٔ قوانین آمده است.';

    /**
     * slug ⇒ [name, description, section slug, words (any of), guide].
     *
     * @var array<string, array{name: string, description: string, category: string, words: list<string>, guide: string}>
     */
    public const ALL = [
        'white-sneakers' => [
            'name' => 'کتونی سفید زنانه',
            'description' => 'خرید کتونی سفید زنانه از ویکی پلاس: جردن، ایرفورس، نیوبالانس ۵۳۰، وومرو، آدیداس سامبا و ال استار سفید، با ارسال به سراسر ایران و امکان خرید اقساطی.',
            'category' => 'sneaker',
            'words' => ['سفید'],
            'guide' => "کتونی سفید ساده‌ترین کفشی است که با همه‌چیز جور می‌شود؛ با جین، شلوار پارچه‌ای، دامن و مانتو. در این صفحه همهٔ کتونی‌ها و ونس‌های ویکی پلاس که سفید یا سفیدِ ترکیبی‌اند کنار هم آمده‌اند: از ایرفورس سفید و جردن وان سفید تا نیوبالانس ۵۳۰، وومرو، سامبا و ال استار.\n\nاگر یک کتونی برای همه‌جا می‌خواهید، سفید یک‌دست یا سفید با رنگ ملایم کنار آن انتخاب امنی است. سفید مشکی و سفید سرمه‌ای کمتر کثیفی را نشان می‌دهند.\n\nکتونی سفید را چطور تمیز نگه دارم؟\nپیش از اولین بیرون رفتن، اسپری محافظ بزنید و لکه را همان روز با دستمال مرطوب پاک کنید. رویهٔ چرمی را با پارچهٔ نم‌دار و جیر را با برس نرم و خشک تمیز کنید.\n\nسایز کتونی را چطور انتخاب کنم؟\n".self::SIZE."\n\nارسال چقدر طول می‌کشد؟\n".self::DELIVERY,
        ],
        'black-sneakers' => [
            'name' => 'کتونی مشکی زنانه',
            'description' => 'خرید کتونی مشکی زنانه از ویکی پلاس: جردن، ایرفورس مشکی، وی‌تو‌کی، وومرو، نیوبالانس، سامبا و ال استار مشکی، با ارسال به سراسر ایران و خرید اقساطی.',
            'category' => 'sneaker',
            'words' => ['مشکی'],
            'guide' => "کتونی مشکی کم‌دردسرترین کفش روزمره است؛ کثیفی را نشان نمی‌دهد و با مانتوی اداری هم مرتب می‌ماند. در این صفحه کتونی‌ها و ونس‌های مشکی و ترکیبی با مشکی ویکی پلاس آمده‌اند؛ ایرفورس مشکی مات و براق، جردن وان، وی‌تو‌کی، وومرو، نیوبالانس ۵۳۰، سامبا و ال استار.\n\nمشکی یک‌دست رسمی‌تر است و مشکی با رنگ دوم، مثل مشکی قرمز یا مشکی طوسی، اسپرت‌تر.\n\nکتونی مشکی با چه لباسی جور است؟\nتقریباً با همه‌چیز؛ با جین آبی و مشکی، شلوار پارچه‌ای و مانتوی ساده. اگر لباس رنگی است، مشکی یک‌دست را انتخاب کنید که با آن رقابت نکند.\n\nسایز کتونی را چطور انتخاب کنم؟\n".self::SIZE."\n\nاگر سایز اندازه نبود چه کنم؟\n".self::EXCHANGE,
        ],
        'high-top-sneakers' => [
            'name' => 'کتونی ساق بلند زنانه',
            'description' => 'خرید کتونی و ونس ساق بلند زنانه از ویکی پلاس: جردن وان ساق بلند، کانورس ال استار ساق بلند و گلدن استار ساق بلند، با ارسال به سراسر ایران.',
            'category' => 'sneaker',
            'words' => ['ساق بلند'],
            'guide' => "کتونی ساق بلند دور مچ را می‌گیرد، در هوای سرد گرم‌تر است و با شلوار جین و دامن جلوهٔ بیشتری دارد. در این صفحه جردن وان ساق بلند، کانورس ال استار ساق بلند و گلدن استار ساق بلند ویکی پلاس کنار هم آمده‌اند.\n\nجردن ساق بلند زیرهٔ ضخیم‌تر و ظاهر اسپرت‌تری دارد؛ ال استار ساق بلند پارچه‌ای و سبک است و رنگ‌های بیشتری دارد.\n\nکتونی ساق بلند را با چه بپوشم؟\nبا شلوار جین جذب یا پاچه‌تاخورده که ساق کفش دیده شود، با دامن و با شلوار اسلش. بند را می‌شود تا بالا بست یا کمی باز گذاشت.\n\nسایز کتونی ساق بلند را چطور انتخاب کنم؟\n".self::SIZE."\n\nارسال چقدر طول می‌کشد؟\n".self::DELIVERY,
        ],
        'vans' => [
            'name' => 'ونس زنانه',
            'description' => 'خرید ونس زنانه از ویکی پلاس: آدیداس سامبا، کانورس ال استار، ونس زارا، پولو، تامی و برشکا در رنگ‌های متنوع، با ارسال به سراسر ایران و خرید اقساطی.',
            'category' => 'sneaker',
            'words' => ['ونس'],
            'guide' => "ونس کفش تخت و کم‌ارتفاعی است با زیرهٔ نازک‌تر از کتونی؛ سبک است، زود پوشیده می‌شود و با لباس روزمره و حتی مانتوی ساده جور است. در این صفحه ونس‌های ویکی پلاس آمده‌اند: آدیداس سامبا، کانورس ال استار ساق کوتاه و ساق بلند، و ونس‌های زارا، پولو، تامی و برشکا.\n\nسامبا با پنجهٔ جیر و سه خط کناری این روزها بیشتر از همه پوشیده می‌شود؛ ال استار پارچه‌ای و کلاسیک است و رنگ‌های زیادی دارد.\n\nونس بخرم یا کتونی؟\nاگر کفشی سبک و ساده برای رفت‌وآمد شهری می‌خواهید، ونس. اگر روزی چند ساعت راه می‌روید، کتونی با زیرهٔ ضخیم‌تر مثل نیوبالانس یا وومرو راحت‌تر است.\n\nسایز ونس را چطور انتخاب کنم؟\n".self::SIZE."\n\nاگر سایز اندازه نبود چه کنم؟\n".self::EXCHANGE,
        ],
        'walking-sneakers' => [
            'name' => 'کتونی پیاده‌روی زنانه',
            'description' => 'خرید کتونی پیاده‌روی زنانه با زیرهٔ نرم از ویکی پلاس: نیوبالانس ۵۳۰، نایک وومرو و آن رانینگ، با ارسال به سراسر ایران و امکان خرید اقساطی.',
            'category' => 'sneaker',
            'words' => ['نیوبالانس', 'وومرو', 'آن رانینگ'],
            'guide' => "برای پیاده‌روی و روزهایی که زیاد سرپا هستید، کتونی با زیرهٔ ضخیم و نرم و رویهٔ توری که هوا را رد کند راحت‌تر از ونس و کفش تخت است. در این صفحه سه طرحی از ویکی پلاس آمده که برای همین ساخته شده‌اند: نیوبالانس ۵۳۰، نایک وومرو ۵ و آن رانینگ.\n\nنیوبالانس ۵۳۰ سبک و همه‌جایی است، وومرو زیرهٔ پرحجم‌تری دارد و آن رانینگ با زیرهٔ حفره‌دار ضربهٔ قدم را می‌گیرد.\n\nکتونی پیاده‌روی خوب چه ویژگی‌ای دارد؟\nزیرهٔ نرم و کمی ضخیم، پاشنه‌ای که پا را نگه دارد، رویهٔ سبک و توری، و سایزی که جلوی انگشت‌ها کمی جای خالی بگذارد.\n\nسایز کتونی پیاده‌روی را چطور انتخاب کنم؟\nطول پایتان را عصر اندازه بگیرید، چون پا در طول روز کمی بزرگ‌تر می‌شود، و با جدول سایز ویکی پلاس مقایسه کنید؛ اگر بین دو سایز افتادید، سایز بزرگ‌تر را بگیرید.\n\nارسال چقدر طول می‌کشد؟\n".self::DELIVERY,
        ],
        'ankle-boots' => [
            'name' => 'نیم بوت زنانه',
            'description' => 'خرید نیم بوت زنانه از ویکی پلاس: نیم‌بوت کشی دو متریال در رنگ‌های مشکی، قهوه‌ای، نسکافه‌ای، موکا و کرم، با ارسال به سراسر ایران و امکان خرید اقساطی.',
            'category' => 'boot',
            'words' => ['نیم ساق', 'نیم‌ساق', 'نیم بوت', 'نیم‌بوت'],
            'guide' => "نیم‌بوت تا بالای قوزک می‌آید؛ برای پاییز و زمستان گرم است ولی مثل چکمه سنگین نیست و زیر شلوار هم پوشیده می‌شود. نیم‌بوت‌های کشی دو متریال ویکی پلاس بدون زیپ و بند پوشیده می‌شوند و کش کناری‌شان دور مچ را می‌گیرد.\n\nرنگ‌ها مشکی براق، قهوه‌ای، قهوه‌ای سوییت، نسکافه‌ای، موکا و کرم‌اند؛ مشکی و قهوه‌ای با بیشتر مانتوها و پالتوها جور می‌شوند.\n\nنیم بوت کشی برای پای پهن مناسب است؟\nکش کناری کمی جا باز می‌کند و پوشیدن را راحت می‌کند؛ اگر پایتان پهن است و بین دو سایز هستید، سایز بزرگ‌تر را بگیرید.\n\nسایز نیم بوت را چطور انتخاب کنم؟\nطول پایتان را عصر و با جوراب زمستانی اندازه بگیرید و با جدول سایز ویکی پلاس مقایسه کنید؛ برای همان مدل هم می‌توانید در واتساپ بپرسید.\n\nاگر سایز اندازه نبود چه کنم؟\n".self::EXCHANGE,
        ],
        'long-boots' => [
            'name' => 'چکمه زنانه',
            'description' => 'خرید چکمه و بوت بلند زنانه از ویکی پلاس: چکمه زارا کش‌دار و سگک‌دار، چکمه بلند و بوت سربازی بلند مشکی، با ارسال به سراسر ایران و خرید اقساطی.',
            'category' => 'boot',
            'words' => ['چکمه', 'بوت بلند'],
            'guide' => "چکمه و بوت بلند تا زیر زانو یا ساق پا می‌آیند و گرم‌ترین انتخاب برای زمستان‌اند؛ روی شلوار جذب، با دامن و زیر پالتو. در این صفحه چکمه‌های زارا با کش یا سگک، چکمهٔ بلند و بوت بلند سربازی ویکی پلاس آمده‌اند.\n\nچکمهٔ کش‌دار دور ساق را بهتر می‌گیرد و راحت‌تر پوشیده می‌شود؛ سگک‌دار ظاهر رسمی‌تری دارد و بوت سربازی برای راه‌رفتن روی برف و باران محکم‌تر است.\n\nچکمه را روی شلوار بپوشم یا زیر آن؟\nچکمهٔ بلند معمولاً روی شلوار جذب یا ساپورت پوشیده می‌شود تا ساقش دیده شود؛ با شلوار گشاد، نیم‌بوت انتخاب بهتری است.\n\nسایز چکمه را چطور انتخاب کنم؟\nطول پایتان را عصر و با جوراب زمستانی اندازه بگیرید و با جدول سایز ویکی پلاس مقایسه کنید؛ اگر بین دو سایز افتادید، سایز بزرگ‌تر را بگیرید.\n\nارسال چقدر طول می‌کشد؟\n".self::DELIVERY,
        ],
        'slippers' => [
            'name' => 'اسلیپر زنانه',
            'description' => 'خرید اسلیپر حصیری زنانه از ویکی پلاس در رنگ‌های مشکی، سفید، کرم، طلایی و نقره‌ای، برای تابستان و سفر، با ارسال به سراسر ایران.',
            'category' => 'sandal',
            'words' => ['اسلیپر'],
            'guide' => "اسلیپر کفش تابستانی بدون پشت است که در یک لحظه پوشیده می‌شود؛ برای رفت‌وآمد کوتاه، سفر و کنار دریا. اسلیپرهای حصیری ویکی پلاس رویه‌ای بافته دارند که هوا را رد می‌کند و پا را خنک نگه می‌دارد.\n\nمشکی، سفید و کرم با بیشتر لباس‌های تابستانی جورند و طلایی و نقره‌ای برای مهمانی‌های ساده و عصرانه.\n\nاسلیپر برای پیاده‌روی طولانی مناسب است؟\nبرای مسیرهای کوتاه راحت است؛ برای پیاده‌روی طولانی صندل بند چسبی که پشت پا را نگه می‌دارد بهتر است.\n\nسایز اسلیپر را چطور انتخاب کنم؟\nچون پشت ندارد، اگر بین دو سایز هستید سایز بزرگ‌تر را بگیرید تا پاشنه از کف بیرون نزند؛ جدول سایز ویکی پلاس را هم ببینید.\n\nارسال چقدر طول می‌کشد؟\n".self::DELIVERY,
        ],
    ];

    /** @return array{name: string, description: string, category: string, words: list<string>, guide: string}|null */
    public static function find(string $slug): ?array
    {
        return self::ALL[$slug] ?? null;
    }

    /**
     * Any of the words, in the product's name or its slug. The slug because
     * this catalogue often keeps the colour there and not in the title — five
     * «کتونی نایک وومرو» differ only in «…-رنگ-سفید» — read with its hyphens
     * as spaces, so «ساق بلند» finds «…-ساق-بلند-…». Folded on both sides,
     * the way search is.
     *
     * @param  list<string>  $words
     */
    public static function narrow(Builder $query, array $words): Builder
    {
        return $query->where(function (Builder $q) use ($words): void {
            foreach ($words as $word) {
                $needle = '%'.fold_persian($word).'%';
                $q->orWhere(Search::fold('products.title'), 'ilike', $needle)
                    ->orWhere(Search::fold("replace(products.slug, '-', ' ')"), 'ilike', $needle);
            }
        });
    }

    /**
     * The collections this branch has something listed in, slug ⇒ name and
     * section — what the links to them and the sitemap offer. An empty one is
     * a page nobody should be sent to. Remembered ten minutes per branch: it
     * is eight queries, and the listing that draws the links is the page a
     * slow machine can least afford them on.
     *
     * @return array<string, array{name: string, category: string}>
     */
    public static function listed(): array
    {
        $branch = app(TenantContext::class)->id();

        if ($branch === null) {
            return [];
        }

        return Cache::remember('collections:listed:'.$branch, 600, function (): array {
            $listed = [];

            foreach (self::ALL as $slug => $collection) {
                $any = self::narrow(Product::query()->listable(), $collection['words'])
                    ->whereHas('categories', fn (Builder $c) => $c->where('slug', $collection['category']))
                    ->exists();

                if ($any) {
                    $listed[$slug] = ['name' => $collection['name'], 'category' => $collection['category']];
                }
            }

            return $listed;
        });
    }
}
