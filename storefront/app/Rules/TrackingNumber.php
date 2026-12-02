<?php

namespace App\Rules;

/**
 * A parcel's tracking code: Latin letters and digits, at most 24.
 *
 * «در قسمت وارد کردن رقم‌های کد پیگیری این رعایت بشه که ۲۴ رقمه، برای
 * جلوگیری از خطا … بیشتر از ۲۴ تا نشه زد» (2026-12-02). The post's codes are
 * 24 digits, and a pasted code with a stray character or a doubled digit was
 * accepted whole. Letters too, since 2026-12-02 — «تیپاکس حروف انگلیسی داره،
 * همش رقم نیست» — upper-cased so one code has one spelling. The box itself
 * refuses the 25th character (`maxlength`);
 * this is the server's half, because a box can be bypassed and a paste does
 * not always respect it. Persian digits are typed on this panel as often as
 * Latin ones, so the value is folded to Latin digits before it is checked and
 * stored — one spelling, which is also what the search folds to.
 */
final class TrackingNumber
{
    public const MAX = 24;

    /** @return list<string> */
    public static function rules(): array
    {
        return ['nullable', 'string', 'regex:/^[A-Z0-9]{1,'.self::MAX.'}$/'];
    }

    /** Persian or Arabic digits to Latin, spaces and dashes out, letters upper-cased. */
    public static function normalise(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $value = strtoupper(preg_replace('/[\s\-]+/u', '', latin_digits($value)));

        return $value === '' ? null : $value;
    }

    public static function message(): string
    {
        return 'کد رهگیری فقط عدد و حروف انگلیسی است و حداکثر '.fa_number(self::MAX).' کاراکتر دارد.';
    }
}
