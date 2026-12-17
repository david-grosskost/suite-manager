<?php

namespace App\Providers;

use App\Http\Integrations\GitHub\Auth\GitHubAppInstallation;
use App\Http\Integrations\GitHub\Auth\GitHubAppJwt;
use App\Http\Integrations\GitHub\Auth\GitHubAppPrivateKey;
use App\Http\Integrations\GitHub\Auth\GitHubCredentials;
use App\Http\Integrations\GitHub\GitHubConnector;
use App\Support\Network\PortProbe;
use App\Support\Network\TcpPortProbe;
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
        // The App's private key file, relative to the project's root or absolute.
        $this->app->bind(GitHubAppPrivateKey::class, function (): GitHubAppPrivateKey {
            $keyPath = config('services.github.app.private_key_path');
            $keyPath = is_string($keyPath) ? $keyPath : '';

            return new GitHubAppPrivateKey(str_starts_with($keyPath, '/') ? $keyPath : base_path($keyPath));
        });

        // The suite-manager acts on GitHub as its GitHub App. A missing setting
        // is reported when a token is first needed, not when the app boots.
        $this->app->bind(GitHubCredentials::class, function (Application $app): GitHubCredentials {
            return new GitHubAppInstallation(
                app: new GitHubConnector(new GitHubAppJwt(
                    self::integerConfig('services.github.app.id') ?? 0,
                    $app->make(GitHubAppPrivateKey::class),
                )),
                installationId: self::integerConfig('services.github.app.installation_id') ?? 0,
                cache: $app->make(Cache::class),
                encrypter: $app->make(Encrypter::class),
            );
        });

        $this->app->bind(PortProbe::class, TcpPortProbe::class);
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
