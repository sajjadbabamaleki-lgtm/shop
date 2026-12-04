<?php

namespace App\Support\Reviews;

use App\Console\Commands\MakeDemoOrders;
use App\Models\Order;
use App\Support\Sms\Messages;
use App\Support\Sms\Sender;

/**
 * «What did you think of the shoe?» — one text per delivered order.
 *
 * Google's own test of a live product page asked for exactly two things it
 * did not find: `review` and `aggregateRating`. Both come only from buyers'
 * published comments (PageFacts::rating), and nobody had ever been asked for
 * one. This asks, once, AFTER days of delivery, and never an order older than
 * WITHIN — so switching it on does not text every customer the shop has had.
 *
 * Off while `SMS_PATTERN_REVIEW` is unset, and it stamps nothing then: an
 * order delivered yesterday is still asked once the pattern is approved.
 * The stamp is written before the send, so two sweeps can never both send.
 */
final class AskForReviews
{
    public const AFTER = 3;

    public const WITHIN = 30;

    private const BATCH = 20;

    /** @return int how many were asked */
    public function run(): int
    {
        if (! Messages::isOn(Sender::REVIEW)) {
            return 0;
        }

        $due = Order::acrossAllBranches()
            ->where('status', Order::DELIVERED)
            ->whereNull('review_asked_at')
            ->whereNotNull('actual_delivered_at')
            ->where('actual_delivered_at', '<=', now()->subDays(self::AFTER))
            ->where('actual_delivered_at', '>=', now()->subDays(self::WITHIN))
            ->orderBy('id')
            ->limit(self::BATCH)
            ->get();

        $asked = 0;

        foreach ($due as $order) {
            $claimed = Order::acrossAllBranches()->whereKey($order->id)->whereNull('review_asked_at')
                ->update(['review_asked_at' => now()]);

            if ($claimed !== 1 || $this->pretend($order)) {
                continue;
            }

            Messages::send(Sender::REVIEW, $order->contact_phone, [
                $order->contact_name,
                ReviewLink::code($order),
            ]);
            $asked++;
        }

        return $asked;
    }

    private function pretend(Order $order): bool
    {
        return str_contains((string) $order->staff_note, MakeDemoOrders::NOTE)
            || str_starts_with((string) $order->contact_phone, MakeDemoOrders::PHONE_PREFIX);
    }
}
