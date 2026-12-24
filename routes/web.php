<?php

use App\Enums\PermissionName;
use App\Http\Controllers\Auth\InvitationController;
use App\Http\Controllers\AutoMergeController;
use App\Http\Controllers\ClientActionController;
use App\Http\Controllers\ClientController;
use App\Http\Controllers\ClientCreationController;
use App\Http\Controllers\ClientMailController;
use App\Http\Controllers\ClientMoveController;
use App\Http\Controllers\ClientRetirementController;
use App\Http\Controllers\ClientScanController;
use App\Http\Controllers\ClientStandbyController;
use App\Http\Controllers\DemoController;
use App\Http\Controllers\DemoExtensionController;
use App\Http\Controllers\DemoUpdateController;
use App\Http\Controllers\ExtensionController;
use App\Http\Controllers\HostingConfigurationController;
use App\Http\Controllers\HostingProviderController;
use App\Http\Controllers\MonitoringController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\PushSubscriptionController;
use App\Http\Controllers\RepositorySettingsController;
use App\Http\Controllers\SalesAccountController;
use App\Http\Controllers\ServerController;
use App\Http\Controllers\UserController;
use App\Support\Clients\ClientState;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

// Sign-in, sign-out and forgotten passwords: Fortify (FortifyServiceProvider).

Route::middleware('guest')->group(function () {
    Route::get('/invitation/{user}', [InvitationController::class, 'show'])->name('invitation.show');
    Route::post('/invitation/{user}', [InvitationController::class, 'store'])
        ->middleware('throttle:6,1')
        ->name('invitation.store');
});

Route::middleware('auth')->group(function () {
    Route::inertia('/', 'Home')->name('home');

    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::put('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::put('/profile/password', [ProfileController::class, 'updatePassword'])
        ->middleware('throttle:6,1')
        ->name('profile.password.update');
    Route::post('/profile/push-subscriptions', [PushSubscriptionController::class, 'store'])->name('profile.push.store');
    Route::delete('/profile/push-subscriptions', [PushSubscriptionController::class, 'destroy'])->name('profile.push.destroy');

    Route::prefix('demos')->name('demos.')->group(function () {
        Route::middleware('permission:demos.create')->group(function () {
            Route::get('/create', [DemoController::class, 'create'])->name('create');
            Route::post('/', [DemoController::class, 'store'])->name('store');
            Route::post('/{demo}/retry', [DemoController::class, 'retry'])->name('retry');
            Route::post('/{demo}/prospect-password', [DemoController::class, 'renewProspectPassword'])->name('prospect-password');
        });

        Route::middleware('permission:demos.extensions')->group(function () {
            Route::post('/{demo}/extensions', [DemoExtensionController::class, 'store'])->name('extensions.store');
            Route::post('/{demo}/extensions/retry', [DemoExtensionController::class, 'retry'])->name('extensions.retry');
        });

        Route::post('/{demo}/update', [DemoUpdateController::class, 'store'])
            ->middleware('permission:demos.update')
            ->name('update');

        Route::get('/{demo}/database', [DemoController::class, 'openDatabase'])
            ->middleware('permission:demos.open-database')
            ->name('database');

        Route::get('/{demo}/mailbox-password', [DemoController::class, 'mailboxPassword'])
            ->middleware('permission:demos.mailbox')
            ->name('mailbox-password');

        Route::middleware('permission:demos.delete')->group(function () {
            Route::delete('/{demo}', [DemoController::class, 'destroy'])->name('destroy');
            Route::delete('/{demo}/listing', [DemoController::class, 'forget'])->name('forget');
        });

        Route::middleware('permission:demos.view-own|demos.view-all')->group(function () {
            Route::get('/', [DemoController::class, 'index'])->name('index');
            Route::get('/data', [DemoController::class, 'data'])->name('data');
            Route::get('/{demo}', [DemoController::class, 'show'])->name('show');
        });
    });

    Route::middleware('permission:clients.view')->prefix('clients')->name('clients.')->group(function () {
        // « Passer en prod » from a ready demo, then « Relancer » a failed step.
        Route::middleware('permission:clients.create')->group(function () {
            Route::get('/new/{demo}', [ClientCreationController::class, 'create'])->name('create');
            Route::post('/new/{demo}', [ClientCreationController::class, 'store'])->name('store');
            Route::post('/creation/{client}/retry', [ClientCreationController::class, 'retry'])->name('retry');
        });

        Route::get('/', [ClientController::class, 'index'])->name('index');
        Route::get('/data', [ClientController::class, 'data'])->name('data');
        Route::post('/refresh', [ClientController::class, 'refresh'])->name('refresh');
        Route::get('/{slug}', [ClientController::class, 'show'])->name('show')->where('slug', ClientState::SLUG_PATTERN);

        Route::middleware('permission:clients.deploy')->group(function () {
            Route::get('/{slug}/deploy', [ClientActionController::class, 'createDeploy'])->name('deploy.create')->where('slug', ClientState::SLUG_PATTERN);
            Route::post('/{slug}/deploy', [ClientActionController::class, 'deploy'])->name('deploy.store')->where('slug', ClientState::SLUG_PATTERN);
        });

        Route::middleware('permission:clients.staging-refresh')->group(function () {
            Route::get('/{slug}/staging', [ClientActionController::class, 'createStaging'])->name('staging.create')->where('slug', ClientState::SLUG_PATTERN);
            Route::post('/{slug}/staging', [ClientActionController::class, 'staging'])->name('staging.store')->where('slug', ClientState::SLUG_PATTERN);
        });

        Route::middleware('permission:clients.mail')->group(function () {
            Route::get('/{slug}/mail', [ClientMailController::class, 'edit'])->name('mail.edit')->where('slug', ClientState::SLUG_PATTERN);
            Route::put('/{slug}/mail', [ClientMailController::class, 'update'])->name('mail.update')->where('slug', ClientState::SLUG_PATTERN);
        });

        Route::middleware('permission:clients.standby')->group(function () {
            Route::get('/{slug}/standby', [ClientStandbyController::class, 'edit'])->name('standby.edit')->where('slug', ClientState::SLUG_PATTERN);
            Route::put('/{slug}/standby', [ClientStandbyController::class, 'update'])->name('standby.update')->where('slug', ClientState::SLUG_PATTERN);
        });

        Route::middleware('permission:clients.move')->group(function () {
            Route::post('/{slug}/move', [ClientMoveController::class, 'store'])->name('move.store')->where('slug', ClientState::SLUG_PATTERN);
            Route::post('/moves/{move}/retry', [ClientMoveController::class, 'retry'])->name('move.retry');
            Route::post('/moves/{move}/cleaned', [ClientMoveController::class, 'cleaned'])->name('move.cleaned');
        });

        // « Abandonner » a move or a retirement that stopped: administrators only.
        Route::middleware('permission:clients.abandon')->group(function () {
            Route::post('/moves/{move}/abandon', [ClientMoveController::class, 'abandon'])->name('move.abandon');
            Route::post('/retirements/{retirement}/abandon', [ClientRetirementController::class, 'abandon'])->name('retirements.abandon');
        });

        // « Retirer le client »: administrators only.
        Route::middleware('permission:clients.retire')->group(function () {
            Route::post('/{slug}/retire', [ClientRetirementController::class, 'store'])->name('retire.store')->where('slug', ClientState::SLUG_PATTERN);
            Route::get('/retirements/{retirement}', [ClientRetirementController::class, 'show'])->name('retirements.show');
            Route::post('/retirements/{retirement}/retry', [ClientRetirementController::class, 'retry'])->name('retirements.retry');
        });

        Route::post('/{slug}/scan', [ClientScanController::class, 'store'])->name('scan.store')->where('slug', ClientState::SLUG_PATTERN)->middleware('permission:clients.scan');

        Route::middleware('permission:clients.extensions')->group(function () {
            Route::get('/{slug}/extensions', [ClientActionController::class, 'createExtensions'])->name('extensions.create')->where('slug', ClientState::SLUG_PATTERN);
            Route::post('/{slug}/extensions', [ClientActionController::class, 'extensions'])->name('extensions.store')->where('slug', ClientState::SLUG_PATTERN);
        });
    });

    Route::middleware('permission:extensions.manage')->prefix('extensions')->name('extensions.')->group(function () {
        Route::get('/', [ExtensionController::class, 'index'])->name('index');
        Route::get('/data', [ExtensionController::class, 'data'])->name('data');
        Route::post('/sync', [ExtensionController::class, 'sync'])->name('sync');
        Route::patch('/{extension}', [ExtensionController::class, 'update'])->name('update');
    });

    Route::middleware('permission:users.manage')->prefix('users')->name('users.')->group(function () {
        Route::get('/', [UserController::class, 'index'])->name('index');
        Route::get('/data', [UserController::class, 'data'])->name('data');
        Route::get('/create', [UserController::class, 'create'])->name('create');
        Route::post('/', [UserController::class, 'store'])->name('store');
        Route::get('/{user}/edit', [UserController::class, 'edit'])->name('edit');
        Route::put('/{user}', [UserController::class, 'update'])->name('update');
        Route::post('/{user}/deactivate', [UserController::class, 'deactivate'])->name('deactivate');
        Route::post('/{user}/reactivate', [UserController::class, 'reactivate'])->name('reactivate');
        Route::post('/{user}/invitation', [UserController::class, 'resendInvitation'])->name('invitation.resend');
    });

    Route::middleware('permission:servers.manage')->prefix('servers')->name('servers.')->group(function () {
        Route::get('/', [ServerController::class, 'index'])->name('index');
        Route::get('/data', [ServerController::class, 'data'])->name('data');
        Route::get('/create', [ServerController::class, 'create'])->name('create');
        Route::post('/', [ServerController::class, 'store'])->name('store');
        Route::get('/{server}/edit', [ServerController::class, 'edit'])->name('edit');
        Route::put('/{server}', [ServerController::class, 'update'])->name('update');
        Route::delete('/{server}', [ServerController::class, 'destroy'])->name('destroy');
        Route::post('/{server}/reachability', [ServerController::class, 'checkReachability'])->name('reachability');
    });

    Route::middleware('permission:servers.manage')->prefix('hosting-providers')->name('hosting-providers.')->group(function () {
        Route::get('/', [HostingProviderController::class, 'index'])->name('index');
        Route::get('/data', [HostingProviderController::class, 'data'])->name('data');
        Route::get('/create', [HostingProviderController::class, 'create'])->name('create');
        Route::post('/', [HostingProviderController::class, 'store'])->name('store');
        Route::get('/{hosting_provider}/edit', [HostingProviderController::class, 'edit'])->name('edit');
        Route::put('/{hosting_provider}', [HostingProviderController::class, 'update'])->name('update');
    });

    // Hébergement › Configuration: which server is the standby of which one.
    Route::middleware('permission:servers.manage')->prefix('hosting/configuration')->name('hosting.')->group(function () {
        Route::get('/', [HostingConfigurationController::class, 'index'])->name('configuration');
        Route::put('/{server}/standby', [HostingConfigurationController::class, 'chooseStandby'])->name('standby');
    });

    Route::middleware('permission:monitoring.view')->prefix('monitoring')->name('monitoring.')->group(function () {
        Route::get('/', [MonitoringController::class, 'index'])->name('index');
        Route::post('/refresh', [MonitoringController::class, 'refresh'])->middleware('throttle:10,1')->name('refresh');
    });

    // Projets › Configuration: one page, one tab per screen (GitHub repositories,
    // automatic merges, the salesperson's account of the demos), each with its
    // own permission. Its address opens the first tab the person may see; the
    // former addresses redirect to their tab.
    Route::get('/configuration', fn (Request $request): RedirectResponse => redirect(
        $request->user()?->hasPermission(PermissionName::ManageRepositories->value) === true
            ? '/configuration/repositories'
            : '/configuration/sales-account',
    ))->middleware('permission:repositories.manage|configuration.sales-account')->name('configuration');

    Route::middleware('permission:configuration.sales-account')->prefix('configuration/sales-account')->name('sales-account.')->group(function () {
        Route::get('/', [SalesAccountController::class, 'edit'])->name('edit');
        Route::put('/', [SalesAccountController::class, 'update'])->name('update');
    });

    Route::middleware('permission:repositories.manage')->prefix('configuration')->group(function () {
        Route::prefix('repositories')->name('repositories.')->group(function () {
            Route::get('/', [RepositorySettingsController::class, 'index'])->name('index');
            Route::post('/sync', [RepositorySettingsController::class, 'sync'])->name('sync');
        });

        Route::prefix('auto-merge')->name('auto-merge.')->group(function () {
            Route::get('/', [AutoMergeController::class, 'index'])->name('index');
            Route::post('/check', [AutoMergeController::class, 'check'])->name('check');
        });
    });

    Route::redirect('/repositories', '/configuration/repositories', 301);
    Route::redirect('/auto-merge', '/configuration/auto-merge', 301);
});
