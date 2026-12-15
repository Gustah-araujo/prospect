<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Lead enrichment: one global run at a time, claimed every five minutes.
Schedule::command('lead-enrichment:schedule')
    ->everyFiveMinutes()
    ->withoutOverlapping()
    ->onOneServer();
