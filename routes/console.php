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

// A demo deleted elsewhere than in the suite-manager is shown as missing
// after three checks in a row with no answer. In production only: the local
// suite-manager does not check the real demos by itself.
Schedule::command('demos:check-presence')
    ->hourly()
    ->environments(['production'])
    ->withoutOverlapping();

// The latest version of the core, offered to the demos that run an older one,
// and the version of the demos just created. In production only, like the
// other readings of GitHub.
Schedule::command('demos:read-versions')
    ->everyTenMinutes()
    ->environments(['production'])
    ->withoutOverlapping();

// Dependabot's fixes of the devkit and the extensions are merged as soon as
// their checks pass. In production only, like the settings above.
Schedule::command('github:merge-fixes')
    ->everyFifteenMinutes()
    ->environments(['production'])
    ->withoutOverlapping();

// A server off, asleep or cut from the network is no longer offered for a new
// demo. In production only: the local suite-manager does not knock on the
// real servers by itself.
Schedule::command('servers:check-reachability')
    ->everyFiveMinutes()
    ->environments(['production'])
    ->withoutOverlapping();

// The extensions offered in the forms, read in their suitecrm-ext-*
// repositories: a new one shows the next morning. In production only, like
// the other synchronisations (« Synchroniser maintenant » in the page).
Schedule::command('extensions:sync')
    ->dailyAt('04:47')
    ->environments(['production'])
    ->withoutOverlapping();

// The clients' productions, read in GitHub and recorded for the pages (which
// never read GitHub themselves). Also after each action on a client, and with
// « Actualiser ». In production only, like the other readings.
Schedule::command('clients:refresh')
    ->everyTenMinutes()
    ->environments(['production'])
    ->withoutOverlapping();

// The private keys left waiting by a creation or a move never taken up again.
// In production only: one the servers already accept is first written in the
// client's real repository.
Schedule::command('clients:erase-pending-keys')
    ->dailyAt('03:37')
    ->environments(['production'])
    ->withoutOverlapping();

// Each client's image in production, scanned for known vulnerabilities once a
// week, at its own hour (ScanSlot). In production only: the local
// suite-manager launches nothing in the real repositories by itself.
Schedule::command('clients:scan')
    ->hourlyAt(7)
    ->environments(['production'])
    ->withoutOverlapping();

// The state of the servers and the sites and the alerts, read in Grafana and
// recorded for the pages. In production only, like the other readings: in
// local, « Actualiser » in the page.
Schedule::command('monitoring:refresh')
    ->everyMinute()
    ->environments(['production'])
    ->withoutOverlapping();
