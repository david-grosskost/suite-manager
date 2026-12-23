<?php

use App\Http\Controllers\GrafanaWebhookController;
use App\Http\Middleware\VerifyGrafanaSecret;
use Illuminate\Support\Facades\Route;

// Calls from other programs: no session, no signed-in user. Each one proves who
// it is with its own secret (bootstrap/app.php loads this file).

Route::post('/webhooks/grafana', GrafanaWebhookController::class)
    ->middleware(['throttle:60,1', VerifyGrafanaSecret::class])
    ->name('webhooks.grafana');
