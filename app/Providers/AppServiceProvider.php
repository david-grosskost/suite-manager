<?php

namespace App\Providers;

use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Every password chosen in the suite-manager (invitation, reset).
        Password::defaults(fn (): Password => Password::min(12)->letters()->numbers());

        // A resource reaches the page as is (props.user.name, not props.user.data.name);
        // paginated collections keep their data, links and meta.
        JsonResource::withoutWrapping();
    }
}
