<?php

use App\Http\Middleware\ServeStoredPageToNewVisitors;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// An unpaid order gives its shoes back after fifteen minutes. The storefront
// also sweeps after a response (ExpireUnpaidOrdersAfterResponse), so this is
// the second of two, not the only one.
Schedule::command('orders:expire')->everyMinute()->withoutOverlapping();

/*
 * Throw away every stored guest page (ServeStoredPageToNewVisitors). Run by
 * liara_pre_start.sh on every deploy: the cache table outlives the container,
 * so without it the first ten minutes after a deploy would still hand guests
 * pages the previous code built.
 */
Artisan::command('page-cache:clear', function (): void {
    ServeStoredPageToNewVisitors::forget();
    $this->info('Stored guest pages cleared.');
})->purpose('Throw away every stored guest page');
