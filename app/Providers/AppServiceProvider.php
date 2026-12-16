<?php

namespace App\Providers;

use App\Http\Integrations\GitHub\Auth\GitHubAppInstallation;
use App\Http\Integrations\GitHub\Auth\GitHubAppJwt;
use App\Http\Integrations\GitHub\Auth\GitHubCredentials;
use App\Http\Integrations\GitHub\Auth\PersonalAccessToken;
use App\Http\Integrations\GitHub\GitHubConnector;
use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Contracts\Encryption\Encrypter;
use Illuminate\Contracts\Foundation\Application;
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
        // The GitHub App when its id is set, the personal token otherwise.
        $this->app->bind(GitHubCredentials::class, function (Application $app): GitHubCredentials {
            $appId = self::integerConfig('services.github.app.id');

            if ($appId === null) {
                $token = config('services.github.token');

                return new PersonalAccessToken(is_string($token) ? $token : null);
            }

            $keyPath = config('services.github.app.private_key_path');
            $keyPath = is_string($keyPath) ? $keyPath : '';

            return new GitHubAppInstallation(
                app: new GitHubConnector(new GitHubAppJwt(
                    $appId,
                    str_starts_with($keyPath, '/') ? $keyPath : base_path($keyPath),
                )),
                installationId: self::integerConfig('services.github.app.installation_id') ?? 0,
                cache: $app->make(Cache::class),
                encrypter: $app->make(Encrypter::class),
            );
        });
    }

    /**
     * A number read from the .env, or null when it is empty.
     */
    private static function integerConfig(string $key): ?int
    {
        $value = config($key);

        return is_numeric($value) ? (int) $value : null;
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
