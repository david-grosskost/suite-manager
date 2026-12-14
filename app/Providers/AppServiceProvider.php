<?php

namespace App\Providers;

use App\Http\Integrations\GitHub\Auth\GitHubCredentials;
use App\Http\Integrations\GitHub\Auth\PersonalAccessToken;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(GitHubCredentials::class, function (): PersonalAccessToken {
            $token = config('services.github.token');

            return new PersonalAccessToken(is_string($token) ? $token : null);
        });
    }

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
