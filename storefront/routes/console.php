<?php

use App\Http\Middleware\ServeStoredPageToNewVisitors;
use App\Models\VariantMedia;
use App\Support\Media\SmallPhoto;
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

/*
 * Every phone-sized photograph copy at once, rather than a dozen a minute
 * after pages (`MakeSmallPhotosAfterResponse`). Safe to run twice: a copy
 * that exists is left alone.
 */
Artisan::command('photos:small', function (): void {
    if (! SmallPhoto::canMake()) {
        $this->error('GD is not available on this server; no copies can be made.');

        return;
    }

    $paths = VariantMedia::query()->where('path', 'like', 'storage/%')->pluck('path')->unique();
    $made = 0;

    foreach (SmallPhoto::wanted($paths, PHP_INT_MAX) as $path) {
        $made += SmallPhoto::attempt($path) ? 1 : 0;
    }

    ServeStoredPageToNewVisitors::forget();
    $this->info("{$made} small copies made, {$paths->count()} photographs checked.");
})->purpose('Make the phone-sized copy of every uploaded photograph');
