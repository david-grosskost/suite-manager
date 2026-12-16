<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Every SuiteCRM repository, a new client's included, gets the GitHub App's
// settings for its release workflow. In production only: the local
// suite-manager never writes into the real repositories by itself.
Schedule::command('github:sync-repository-settings')
    ->dailyAt('05:17')
    ->environments(['production'])
    ->withoutOverlapping();

// Dependabot's fixes of the devkit and the extensions are merged as soon as
// their checks pass. In production only, like the settings above.
Schedule::command('github:merge-fixes')
    ->everyFifteenMinutes()
    ->environments(['production'])
    ->withoutOverlapping();
