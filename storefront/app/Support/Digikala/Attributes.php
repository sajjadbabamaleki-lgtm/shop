<?php

namespace App\Support\Digikala;

use App\Models\DigikalaCategoryMap;
use App\Models\DigikalaListing;
use App\Models\Product;
use Illuminate\Http\Request;

/**
 * What one shoe tells Digikala about itself, and where each answer came from.
 *
 * A section is matched once and its attributes answered once, and for a
 * section like «بوت و نیم‌بوت» one answer is false for half the shoes in it —
 * a tall boot and an ankle boot, a flat sole and a 10cm stiletto. So each
 * attribute is answered, in this order, by:
 *
 *   1. the shoe's own answer, once somebody has looked at it and saved it
 *      («shoe»);
 *   2. the shoe's own words — its name and description read by
 *      `ReadFromProduct` («text»), which is most of what this shop already
 *      wrote about every shoe;
 *   3. the section's answer, typed once for all of them («section»).
 *
 * The first that says anything wins. Nothing is invented: an attribute none
 * of the three answers stays empty, and a required one that stays empty stops
 * the send with its name rather than letting Digikala refuse it days later.
 */
class Attributes
{
    public const FROM = [
        'shoe' => 'تأییدشده برای همین کفش',
        'text' => 'از اسم و توضیحات همین کفش',
        'section' => 'از ویژگی‌های دسته',
    ];

    /**
     * Digikala's attribute tree flattened to what a form needs.
     *
     * @return list<array{id: int, title: string, type: string, required: bool, values: array<int, string>}>
     */
    public static function flatten(array $answer): array
    {
        $out = [];
        foreach ((array) data_get($answer, 'data.category_group_attributes', []) as $group) {
            foreach ((array) data_get($group, 'attributes', []) as $id => $attribute) {
                $values = [];
                foreach ((array) data_get($attribute, 'values', []) as $valueId => $value) {
                    $values[(int) $valueId] = (string) (is_array($value) ? ($value['text'] ?? $valueId) : $value);
                }
                // Digikala names its free-text fields more than one way; the
                // reader and the form only know select, ticks and text, and a
                // field with no options to choose from is text whatever its name.
                $type = (string) data_get($attribute, 'type', 'text');
                $type = in_array($type, ['select', 'checkbox'], true) && $values !== [] ? $type : 'text';
                $out[] = [
                    'id' => (int) (data_get($attribute, 'id') ?: $id),
                    'title' => (string) data_get($attribute, 'title', ''),
                    'type' => $type,
                    'required' => (bool) data_get($attribute, 'required', false),
                    'values' => $values,
                ];
            }
        }

        usort($out, fn ($a, $b) => [$b['required'], $a['title']] <=> [$a['required'], $b['title']]);

        return $out;
    }

    /**
     * Every attribute's answer for this shoe, with where it came from.
     *
     * @param  list<array{id: int, title: string, type: string, required: bool, values: array<int, string>}>  $definitions
     * @return array<int, array{value: mixed, from: ?string}>
     */
    public static function for(Product $product, ?DigikalaCategoryMap $section, array $definitions, ?DigikalaListing $listing = null): array
    {
        $own = (array) ($listing?->answers ?? []);
        $read = ReadFromProduct::answers($product, $definitions);
        $shared = (array) ($section?->attributes ?? []);
        $out = [];

        foreach ($definitions as $attribute) {
            $key = (string) $attribute['id'];
            $out[$attribute['id']] = match (true) {
                array_key_exists($key, $own) && self::said($own[$key]) => ['value' => $own[$key], 'from' => 'shoe'],
                self::said($read[$attribute['id']] ?? null) => ['value' => $read[$attribute['id']], 'from' => 'text'],
                self::said($shared[$key] ?? null) => ['value' => $shared[$key], 'from' => 'section'],
                default => ['value' => null, 'from' => null],
            };
        }

        return $out;
    }

    /**
     * The titles of the required attributes nobody answered.
     *
     * @return list<string>
     */
    public static function missing(array $definitions, array $answers): array
    {
        return array_values(array_map(
            fn ($a) => $a['title'],
            array_filter($definitions, fn ($a) => $a['required'] && ! self::said($answers[$a['id']]['value'] ?? null)),
        ));
    }

    /**
     * A posted attribute form, as Digikala takes it: a select is its value's
     * id, a set of ticks is a list of ids, anything else is the words typed.
     *
     * @return array<string, mixed>
     */
    public static function fromRequest(Request $request): array
    {
        $attributes = [];
        foreach ((array) $request->input('attr', []) as $id => $value) {
            if (is_array($value)) {
                $value = array_values(array_filter(array_map('intval', $value)));
            } elseif (is_string($value) && ctype_digit(latin_digits($value)) && $request->input("attr_kind.$id") === 'select') {
                $value = (int) latin_digits($value);
            } else {
                // Their numbers are Latin digits; the panel's keyboard is Persian.
                $value = trim(latin_digits((string) $value));
            }
            $attributes[(string) (int) $id] = $value;
        }

        return $attributes;
    }

    public static function said(mixed $value): bool
    {
        return $value !== null && $value !== '' && $value !== [] && $value !== 0;
    }
}
