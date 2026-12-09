<?php

namespace App\Console\Commands;

use App\Support\Reviews\BasalamReviews;
use Illuminate\Console\Command;

class FetchBasalamReviews extends Command
{
    protected $signature = 'basalam:reviews';

    protected $description = "Copy the Basalam stall's public reviews for the product pages";

    public function handle(BasalamReviews $reviews): int
    {
        $result = $reviews->run();
        $this->info("{$result['seen']} reviews copied, {$result['removed']} removed.");

        return self::SUCCESS;
    }
}
