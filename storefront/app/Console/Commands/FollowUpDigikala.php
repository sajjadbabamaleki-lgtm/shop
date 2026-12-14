<?php

namespace App\Console\Commands;

use App\Support\Digikala\Client;
use App\Support\Digikala\FollowUp;
use Illuminate\Console\Command;

/**
 * The after-response follow-up, by hand: approvals checked, sizes created,
 * changed prices and stock sent.
 */
class FollowUpDigikala extends Command
{
    protected $signature = 'digikala:sync';

    protected $description = 'Ask Digikala about sent products and send price and stock changes';

    public function handle(Client $client, FollowUp $followUp): int
    {
        if (! $client->configured()) {
            $this->error('DIGIKALA_TOKEN is not set.');

            return self::FAILURE;
        }

        $done = $followUp->run();
        $this->info("approved {$done['approved']}, synced {$done['synced']}, failed {$done['failed']}");

        return self::SUCCESS;
    }
}
