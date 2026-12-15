<?php

namespace App\Support\Digikala;

use App\Models\Product;

/**
 * Digikala's attributes, answered from what this shop already wrote about a
 * shoe — its name and its description.
 *
 * The descriptions are prose, and they are specific. Read off the live boots
 * on 2026-12-15:
 *
 *     بوت زنانه ساق‌بلند ویکی، تولید ایران، با رویه چرم صنعتی مشکی و زیره
 *     سبک و راحت PU است. لژ ۵ سانتی‌متری … و زیپ کناری …
 *
 *     نوع ساق: نیم‌ساق
 *     نوع بسته‌شدن: کشی و بدون بند
 *
 * So an attribute is answered by looking **next to the word it is about**:
 * the upper's material is whatever follows «رویه», the sole's whatever follows
 * «زیره», and the window stops at the next part of the shoe, so «رویه چرم
 * صنعتی و زیره PU» cannot tick PU for the upper. The shop's own words are
 * translated to Digikala's where they differ («چرم صنعتی» is their «چرم
 * مصنوعی», «PVC» their «پی‌وی‌سی»), and an option is only chosen when one of
 * its own words is there — nothing here guesses a value the text does not
 * state. The panel shows every answer beside where it came from, and a person
 * confirms it before it is sent.
 */
class ReadFromProduct
{
    /** The parts of a shoe a description names; a window stops at the next one. */
    private const PARTS = ['رویه', 'زیره', 'پاشنه', 'ساق', 'آستر', 'لژ', 'پنجه', 'کفی', 'زیپ', 'رنگ'];

    /** Words that join two parts without saying anything about either. */
    private const JOINERS = ['و', 'از', 'با', 'ترکیبی', 'آن', 'این', 'است', 'آن،'];

    /** The shop's words, in Digikala's. Applied to the folded text, whole words. */
    private const SAME_THING = [
        // Persian spellings of a Latin name become the Latin name first, so
        // the expansions below cover «پی یو», «PU» and «پلی اورتان (PU)» alike.
        'تی پی یو' => 'tpu',
        'پی یو' => 'pu',
        'پی وی سی' => 'pvc',
        'ای وی ای' => 'eva',
        'پلی یورتان' => 'پلی اورتان',
        'پلییورتان' => 'پلی اورتان',
        'پلیاورتان' => 'پلی اورتان',
        'پلیاستر' => 'پلی استر',
        'رابر' => 'لاستیک',
        'کانواس' => 'برزنت',
        'کنواس' => 'برزنت',
        'چرم گاوی' => 'چرم طبیعی',
        'چرم اصل' => 'چرم طبیعی',
        'چرم صنعتی' => 'چرم مصنوعی',
        'جیر مصنوعی' => 'سوییت',
        'سویت' => 'سوییت',
        'لاستیکی' => 'لاستیک',
        'pu' => 'پلی اورتان pu',
        'pvc' => 'پی وی سی pvc',
        'tpu' => 'ترموپلاستیک پلی اورتان tpu',
        'eva' => 'اتیلن وینیل استات eva',
    ];

    /**
     * @param  list<array{id: int, title: string, type: string, required: bool, values: array<int, string>}>  $definitions
     * @return array<int, mixed> attribute id ⇒ an option id, a list of them, or words
     */
    public static function answers(Product $product, array $definitions): array
    {
        $text = self::read(implode(' | ', array_filter([
            (string) $product->title,
            (string) $product->description,
            (string) $product->material,
            (string) $product->use_case,
        ])));

        $out = [];
        foreach ($definitions as $attribute) {
            // «نگهداری» is a sentence the shop already wrote for its own page.
            $value = $attribute['type'] === 'text' && self::contains(self::read($attribute['title']), 'نگهداری')
                ? trim((string) $product->care_instructions)
                : self::answer($attribute, $text);
            if (Attributes::said($value)) {
                $out[$attribute['id']] = $value;
            }
        }

        return $out;
    }

    /** @param array{id: int, title: string, type: string, required: bool, values: array<int, string>} $attribute */
    private static function answer(array $attribute, string $text): mixed
    {
        $title = self::read($attribute['title']);
        $has = fn (string $word) => self::contains($title, $word);

        if ($has('دور')) {
            return self::number($attribute, self::after($text, 'دور ساق'));
        }
        if ($has('رویه')) {
            return self::options($attribute, self::after($text, 'رویه'));
        }
        // «کفش روزمره زنانه» asks for plain «جنس», and means the upper. Read
        // anywhere in the text it would tick a sneaker's PU sole as its upper.
        if (trim($title) === 'جنس' || trim($title) === 'جنس کفش') {
            return self::options($attribute, self::after($text, 'رویه').' '.self::after($text, 'جنس'));
        }
        // «ویژگی کفی کفش»: a medical insole is said as «کفی طبی», and as often
        // as «طبی» alone anywhere in the copy. The section's «ساده» stands only
        // where the shoe's own words say nothing.
        if ($has('کفی')) {
            return self::options($attribute, ' '.self::after($text, 'کفی').' '.(self::contains($text, 'طبی') ? 'طبی ' : ''));
        }
        if ($has('زیره') && ! $has('ارتفاع')) {
            return self::options($attribute, self::after($text, 'زیره'));
        }
        if ($has('آستر')) {
            return self::options($attribute, self::after($text, 'آستر'));
        }
        if ($has('پاشنه') && $has('ارتفاع')) {
            return self::heelHeight($attribute, $text);
        }
        if ($has('پاشنه')) {
            return self::options($attribute, self::after($text, 'پاشنه').' '.(self::contains($text, 'لژ') ? 'لژ لژدار' : ''));
        }
        if ($has('ساق')) {
            return self::shaft($attribute, $text);
        }
        if ($has('مورد استفاده') || $has('کاربرد') || $has('مناسب برای')) {
            return self::usage($attribute, $text);
        }
        if ($has('بسته شدن') || $has('نحوه بستن')) {
            return self::closure($attribute, $text);
        }
        if ($has('نوع') && ($has('بوت') || $has('کفش'))) {
            return self::kind($attribute, $text);
        }
        // «کشور تولیدکننده», not «کشور مبدا برند»: a shoe made here in the
        // likeness of a foreign brand is still not that brand's country.
        if ($has('کشور') && mb_strpos($title, 'تولید') !== false) {
            return self::country($attribute, $text);
        }
        if ($has('نوک') || $has('پنجه')) {
            return self::options($attribute, self::after($text, 'پنجه').' '.self::after($text, 'نوک'));
        }
        if ($has('فصل')) {
            return self::options($attribute, $text, minWords: 1);
        }

        // Anything else: only an option of two words or more, said in so many
        // words somewhere — «ضد آب» is a claim, «آب» is not.
        return $attribute['type'] === 'text' ? null : self::options($attribute, $text, minWords: 2);
    }

    /** The text after each mention of a part, up to the next part of the shoe. */
    private static function after(string $text, string $part): string
    {
        $windows = [];
        $offset = 0;

        while (($at = mb_strpos($text, ' '.$part.' ', $offset)) !== false) {
            $offset = $at + 1;
            $tokens = explode(' ', trim(mb_substr($text, $at + mb_strlen($part) + 2, 120)));
            $kept = [];
            $said = false;

            foreach ($tokens as $token) {
                if ($token === '|' || count($kept) >= 10) {
                    break;
                }
                if ($said && in_array($token, self::PARTS, true)) {
                    break;
                }
                $kept[] = $token;
                $said = $said || ! in_array($token, self::JOINERS, true) && ! in_array($token, self::PARTS, true);
            }

            $windows[] = implode(' ', $kept);
        }

        return ' '.implode(' | ', $windows).' ';
    }

    /**
     * The options whose words are in the window. A select takes the one that
     * says most; ticks take every one, less any contained in a longer one
     * («جیر» when «جیر طبیعی» matched).
     *
     * @param  array{id: int, title: string, type: string, required: bool, values: array<int, string>}  $attribute
     */
    private static function options(array $attribute, string $window, int $minWords = 1): mixed
    {
        $found = [];
        foreach ($attribute['values'] as $id => $label) {
            foreach (self::spellings($label) as $spelling) {
                if (count(explode(' ', trim($spelling))) >= $minWords && self::contains($window, $spelling)) {
                    $found[$id] = $spelling;
                    break;
                }
            }
        }

        foreach ($found as $id => $spelling) {
            foreach ($found as $other => $longer) {
                if ($other !== $id && $longer !== $spelling && self::contains(' '.$longer.' ', $spelling)) {
                    unset($found[$id]);
                    break;
                }
            }
        }

        return self::shape($attribute, $found);
    }

    /** @param array<int, string> $found */
    private static function shape(array $attribute, array $found): mixed
    {
        if ($found === []) {
            return null;
        }

        if ($attribute['type'] === 'select') {
            uasort($found, fn ($a, $b) => mb_strlen($b) <=> mb_strlen($a));

            return (int) array_key_first($found);
        }

        if ($attribute['type'] === 'checkbox') {
            $ids = array_map('intval', array_keys($found));
            sort($ids);

            return $ids;
        }

        return null;
    }

    /** An option as it might be written: whole, without its bracket, and the bracket alone («پلی اورتان (PU)»). */
    private static function spellings(string $label): array
    {
        $whole = self::read($label);
        $bare = self::read(preg_replace('/\(.*?\)/u', ' ', $label) ?? $label);
        preg_match('/\((.*?)\)/u', $label, $inner);
        // «رابر - لاستیک», «جیر / سوییت»: two names for one thing, and a shoe's
        // copy says one of them — «زیره لاستیک عطری» never says «رابر».
        $halves = count($parts = preg_split('/\s+[-–\/]\s+/u', (string) (preg_replace('/\(.*?\)/u', ' ', $label) ?? $label))) > 1
            ? array_map(fn ($part) => self::read($part), $parts)
            : [];

        return array_values(array_unique(array_filter([$whole, $bare, isset($inner[1]) ? self::read($inner[1]) : null, ...$halves], fn ($s) => $s !== null && trim($s) !== '')));
    }

    /** «پاشنه پهن ۵ سانتی‌متری», «لژ ۵ سانتی‌متری», «پاشنه سوزنی ۱۰ سانتی‌متری». */
    private static function heelCentimetres(string $text): ?float
    {
        if (preg_match('/ (?:پاشنه|لژ)(?: [^ |]+){0,3}? (\d+(?:\.\d+)?) سانت/u', $text, $m)) {
            return (float) $m[1];
        }

        return null;
    }

    private static function heelHeight(array $attribute, string $text): mixed
    {
        $cm = self::heelCentimetres($text);
        $flat = $cm === null && (self::contains($text, 'بدون پاشنه') || self::contains($text, 'کفی تخت') || self::contains($text, 'زیره تخت'));
        $low = $cm === null && ! $flat && (self::contains($text, 'پاشنه کوتاه') || self::contains($text, 'پاشنه کم ارتفاع'));

        if ($attribute['type'] === 'text') {
            return $cm === null ? null : self::plain($cm);
        }

        if ($cm === null && ! $low && ! $flat) {
            return null;
        }

        $found = [];
        foreach ($attribute['values'] as $id => $label) {
            $words = self::read($label);
            preg_match_all('/\d+(?:\.\d+)?/', $words, $n);
            $numbers = array_map('floatval', $n[0]);

            $fits = match (true) {
                // «بدون پاشنه» is no heel; «پاشنه کوتاه» is a heel, and short.
                $flat => self::contains($words, 'بدون') || self::contains($words, 'تخت'),
                $cm === null => ! self::contains($words, 'بدون') && (self::contains($words, 'کوتاه')
                    || ($numbers !== [] && max($numbers) <= 3 && ! self::contains($words, 'بیشتر') && ! self::contains($words, 'بالای'))),
                count($numbers) >= 2 => $cm >= min($numbers) && $cm <= max($numbers),
                count($numbers) === 1 && (self::contains($words, 'کمتر') || self::contains($words, 'زیر')) => $cm < $numbers[0],
                count($numbers) === 1 && (self::contains($words, 'بیشتر') || self::contains($words, 'بالای') || self::contains($words, 'بیش')) => $cm > $numbers[0],
                count($numbers) === 1 => $cm == $numbers[0],
                default => false,
            };

            if ($fits) {
                $found[$id] = $words;
            }
        }

        return self::shape($attribute, array_slice($found, 0, 1, true));
    }

    private static function shaft(array $attribute, string $text): mixed
    {
        $tall = self::contains($text, 'ساق بلند') || self::contains($text, 'چکمه');
        $mid = self::contains($text, 'نیم ساق') || self::contains($text, 'نیمساق') || self::contains($text, 'نیم بوت') || self::contains($text, 'نیمبوت');
        $low = self::contains($text, 'ساق کوتاه');

        if ($attribute['type'] === 'text') {
            if (preg_match('/ ساق(?: [^ |]+){0,3}? (\d+(?:\.\d+)?) سانت/u', $text, $m)) {
                return self::plain((float) $m[1]);
            }

            return match (true) {
                $tall => 'ساق بلند',
                $mid => 'نیم ساق',
                $low => 'ساق کوتاه',
                default => null,
            };
        }

        $words = match (true) {
            $tall => ['ساق بلند', 'بلند'],
            $mid => ['نیم ساق', 'متوسط', 'نیم'],
            $low => ['ساق کوتاه', 'کوتاه'],
            default => [],
        };

        foreach ($words as $word) {
            $found = array_filter($attribute['values'], fn ($label) => self::contains(self::read($label), $word));
            if ($found !== []) {
                return self::shape($attribute, array_map(fn ($l) => self::read($l), array_slice($found, 0, 1, true)));
            }
        }

        return null;
    }

    private static function usage(array $attribute, string $text): mixed
    {
        $said = [
            'روزمره' => self::contains($text, 'روزمره') || self::contains($text, 'روزانه') || self::contains($text, 'کژوال'),
            'مجلس' => self::contains($text, 'مهمانی') || self::contains($text, 'مجلسی') || self::contains($text, 'مجالس'),
            'رسمی' => self::contains($text, 'رسمی') || self::contains($text, 'اداری'),
            'اسپرت' => self::contains($text, 'اسپرت'),
        ];

        return self::tagged($attribute, $said, [
            'روزمره' => ['روزمره'],
            'مجلس' => ['مجلسی', 'مهمانی'],
            'رسمی' => ['رسمی', 'اداری'],
            'اسپرت' => ['اسپرت'],
        ]);
    }

    private static function closure(array $attribute, string $text): mixed
    {
        $said = [
            'زیپ' => self::contains($text, 'زیپ'),
            'کش' => (bool) preg_match('/ (کشی|کش دار|کشدار|کش پهن|کش بافت|کش) /u', $text),
            // A lace, not a decorative strap or a buckle: «بند تزئینی دور ساق» and
            // «بند سگک‌دار» are both on live boots that close with a zip.
            'بند' => (bool) preg_match('/ (بندی|بنددار|بند دار|بندهای جلو|بند جلو) /u', $text),
        ];

        // A select takes one: a zip is what a buyer works, so it wins.
        if ($attribute['type'] === 'select') {
            foreach (['زیپ', 'کش', 'بند'] as $kind) {
                if ($said[$kind]) {
                    return self::tagged($attribute, [$kind => true], ['زیپ' => ['زیپ'], 'کش' => ['کش'], 'بند' => ['بند']]);
                }
            }

            return null;
        }

        return self::tagged($attribute, $said, ['زیپ' => ['زیپ'], 'کش' => ['کش'], 'بند' => ['بند']]);
    }

    private static function kind(array $attribute, string $text): mixed
    {
        $heel = self::heelCentimetres($text);
        $wedge = self::contains($text, 'لژ');
        $heeled = ! $wedge && ($heel !== null && $heel >= 3 || self::contains($text, 'سوزنی') || self::contains($text, 'پاشنه دار') || self::contains($text, 'پاشنهدار'));
        $flat = ! $wedge && ! $heeled && (self::contains($text, 'پاشنه کوتاه') || self::contains($text, 'تخت'));

        return self::tagged($attribute, [
            'لژ' => $wedge,
            'پاشنه' => $heeled,
            'تخت' => $flat,
            'برف' => self::contains($text, 'برفی'),
            // «با پالتو، بارانی … ست می‌شود» is a raincoat, not a rain boot.
            'باران' => self::contains($text, 'بوت بارانی'),
        ], ['لژ' => ['لژ'], 'پاشنه' => ['پاشنه'], 'تخت' => ['تخت'], 'برف' => ['برف'], 'باران' => ['باران']]);
    }

    private static function country(array $attribute, string $text): mixed
    {
        $iran = self::contains($text, 'تولید ایران') || self::contains($text, 'ساخت ایران') || self::contains($text, 'تولید داخل');

        return $iran ? self::tagged($attribute, ['ایران' => true], ['ایران' => ['ایران']]) : null;
    }

    private static function number(array $attribute, string $window): mixed
    {
        if ($attribute['type'] === 'text' && preg_match('/(\d+(?:\.\d+)?) سانت/u', $window, $m)) {
            return self::plain((float) $m[1]);
        }

        return null;
    }

    /**
     * The options holding one of each said tag's words.
     *
     * @param  array<string, bool>  $said
     * @param  array<string, list<string>>  $words
     */
    private static function tagged(array $attribute, array $said, array $words): mixed
    {
        $found = [];
        foreach ($said as $tag => $yes) {
            if (! $yes) {
                continue;
            }
            foreach ($attribute['values'] as $id => $label) {
                $read = self::read($label);
                foreach ($words[$tag] as $word) {
                    if (mb_strpos($read, $word) !== false) {
                        $found[$id] = $read;
                        break;
                    }
                }
            }
        }

        if ($attribute['type'] === 'select' && $found !== []) {
            // The plainest option that carries the word: «زیپ» before «زیپ و بند».
            uasort($found, fn ($a, $b) => mb_strlen($a) <=> mb_strlen($b));
            $found = array_slice($found, 0, 1, true);
        }

        return self::shape($attribute, $found);
    }

    /** Folded, lower-cased, punctuation as spaces, the shop's words as Digikala's, padded. */
    private static function read(string $value): string
    {
        $value = str_replace(["\u{200C}", "\r", "\n"], [' ', ' | ', ' | '], $value);
        $value = mb_strtolower(fold_persian($value));
        $value = preg_replace('/[«»"\'،,:;!؟?()\[\]\/\\\\\-–—]+/u', ' ', $value) ?? $value;
        $value = preg_replace('/(?<!\d)\.|\.(?!\d)/u', ' | ', $value) ?? $value;
        $value = ' '.trim(preg_replace('/\s+/u', ' ', $value) ?? $value).' ';
        $value = preg_replace('/ سانتی ?متر[^ ]* /u', ' سانت ', $value) ?? $value;
        $value = preg_replace('/ سانت[^ ]* /u', ' سانت ', $value) ?? $value;
        $value = preg_replace('/ (\d+(?:\.\d+)?)سانت /u', ' $1 سانت ', $value) ?? $value;

        foreach (self::SAME_THING as $theirs => $ours) {
            $value = str_replace(' '.$theirs.' ', ' '.$ours.' ', $value);
        }

        return $value;
    }

    private static function contains(string $text, string $words): bool
    {
        $words = trim($words);

        return $words !== '' && mb_strpos($text, ' '.$words.' ') !== false;
    }

    private static function plain(float $n): string
    {
        return rtrim(rtrim(number_format($n, 1, '.', ''), '0'), '.');
    }
}
