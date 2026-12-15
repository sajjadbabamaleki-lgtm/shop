<?php

namespace App\Support\Digikala;

/**
 * What kinds of product a Digikala leaf category has, and its divisions —
 * read from `category/{id}/validation`, whose `bind` carries
 * `category_product_types` ({value, text}) and `divisions`.
 */
class Kinds
{
    /** @return array{types: array<int, string>, divisions: array<int, string>} */
    public static function of(Client $client, int $category): array
    {
        $answer = $client->get("/open-api/v1/product-creation/category/{$category}/validation");
        $bind = (array) (data_get($answer, 'data.bind') ?? data_get($answer, 'bind', []));

        return [
            'types' => self::list((array) data_get($bind, 'category_product_types', [])),
            'divisions' => self::list((array) data_get($bind, 'divisions', [])),
        ];
    }

    /** @return array<int, string> */
    private static function list(array $items): array
    {
        $out = [];
        $keyed = ! array_is_list($items);
        foreach ($items as $key => $item) {
            // A bare title in a plain list carries no id, and an id is what
            // Digikala wants; only {value, text} or {id: title} can be sent.
            $id = is_array($item) ? (int) (data_get($item, 'value') ?? data_get($item, 'id') ?? 0) : ($keyed ? (int) $key : 0);
            $text = is_array($item) ? (string) (data_get($item, 'text') ?? data_get($item, 'title') ?? $id) : (string) $item;
            if ($id > 0) {
                $out[$id] = $text;
            }
        }

        return $out;
    }
}
