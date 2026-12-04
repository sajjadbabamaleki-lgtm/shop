<?php

namespace App\Support\Reviews;

use App\Models\Order;

/**
 * The short code in the review text: `vikyplus.ir/r/{code}`.
 *
 * Short because an SMS value is cut at forty characters and a product's own
 * address, Persian and percent-encoded, is three times that. Signed because an
 * order id is a counter, and a link anybody could walk would say what
 * everybody else bought. It only ever opens a product page — the order itself
 * stays behind its own proof.
 */
final class ReviewLink
{
    public static function code(Order $order): string
    {
        $id = base_convert((string) $order->id, 10, 36);

        return $id.'-'.self::mac($id);
    }

    /** The order the code was made for, or null for anything else. */
    public static function order(string $code): ?Order
    {
        if (! preg_match('/^([0-9a-z]{1,10})-([0-9a-z]{6})$/', $code, $m)) {
            return null;
        }

        if (! hash_equals(self::mac($m[1]), $m[2])) {
            return null;
        }

        return Order::acrossAllBranches()->find((int) base_convert($m[1], 36, 10));
    }

    private static function mac(string $id): string
    {
        return substr(base_convert(substr(hash_hmac('sha256', 'review:'.$id, (string) config('app.key')), 0, 12), 16, 36), 0, 6);
    }
}
