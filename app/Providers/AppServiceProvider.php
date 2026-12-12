<?php

namespace App\Providers;

use App\Actions\Demos\PublishLogo;
use App\Http\Integrations\GitHub\Auth\GitHubCredentials;
use App\Http\Integrations\GitHub\Auth\PersonalAccessToken;
use App\Http\Integrations\GitHub\GitHubConnector;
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

        // The logos have their own token, limited to the public assets
        // repository: the main one cannot write files anywhere.
        $this->app->when(PublishLogo::class)->needs(GitHubConnector::class)->give(function (): GitHubConnector {
            $token = config('services.github.assets_token');

            return new GitHubConnector(new PersonalAccessToken(is_string($token) ? $token : null, 'GITHUB_ASSETS_TOKEN'));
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
