<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Queue sweep: expire stale queued transfers and promote the next
// queued transfer behind each free agent.
Schedule::command('transfers:process-queue')->everyMinute()->withoutOverlapping();
