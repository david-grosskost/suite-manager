<?php

namespace App\Actions\GitHub;

use App\Enums\SettingChange;
use App\Http\Integrations\GitHub\Auth\GitHubAppPrivateKey;
use App\Http\Integrations\GitHub\Data\InstallationRepository;
use App\Http\Integrations\GitHub\Data\Repository;
use App\Http\Integrations\GitHub\Data\RepositoryPublicKey;
use App\Http\Integrations\GitHub\GitHubConnector;
use App\Http\Integrations\GitHub\Requests\CreateRepositoryVariable;
use App\Http\Integrations\GitHub\Requests\GetRepositoryPublicKey;
use App\Http\Integrations\GitHub\Requests\GetRepositoryVariable;
use App\Http\Integrations\GitHub\Requests\PutRepositorySecret;
use App\Http\Integrations\GitHub\Requests\UpdateRepositoryVariable;
use App\Models\SigningKey;
use App\Support\GitHub\GitHubFailure;
use App\Support\GitHub\RepositorySyncResult;
use Illuminate\Container\Attributes\Config;
use RuntimeException;
use Saloon\Exceptions\Request\Statuses\NotFoundException;
use Throwable;

/**
 * Gives every SuiteCRM repository, and the suite-manager's own, what its
 * release workflow (devkit 0.39, .github/workflows/release.yml here) needs to
 * act as the GitHub App: the App's Client ID as an Actions variable,
 * the App's private key as an Actions secret, encrypted with the repository's
 * public key. GitHub cannot give a secret back, so it is written again each
 * time.
 *
 * It also publishes the public key of the links that open a demo's phpMyAdmin
 * (variable SUITE_MANAGER_PUBLIC_KEY, written into each instance by deploy.yml),
 * once the pair exists (signon:generate-key); without it, nothing is posted and
 * each result says so.
 *
 * A repository that fails does not stop the others: each one gets its result.
 * A dry run reads but writes nothing.
 */
final class SyncRepositorySettings
{
    public const string VARIABLE = 'SUITE_MANAGER_APP_CLIENT_ID';

    public const string SECRET = 'SUITE_MANAGER_APP_PRIVATE_KEY';

    public const string SIGNON_VARIABLE = 'SUITE_MANAGER_PUBLIC_KEY';

    public function __construct(
        private readonly GitHubConnector $github,
        private readonly ListPlatformRepositories $listRepositories,
        private readonly GitHubAppPrivateKey $privateKey,
        #[Config('services.github.app.client_id')] private readonly ?string $clientId,
    ) {}

    /**
     * @return list<RepositorySyncResult>
     */
    public function handle(bool $dryRun = false): array
    {
        $clientId = $this->clientId;

        if ($clientId === null || $clientId === '') {
            throw new RuntimeException('GITHUB_APP_CLIENT_ID is not set in the .env file.');
        }

        // Read before any repository, a dry run included: a missing or
        // unreadable key stops everything with a clear message.
        $privateKey = $this->privateKey->contents();
        $signOnKey = SigningKey::signOn()?->public_key;

        return array_map(
            fn (InstallationRepository $repository): RepositorySyncResult => $this->sync($repository->repository, $clientId, $privateKey, $signOnKey, $dryRun),
            $this->listRepositories->handle(withSuiteManager: true),
        );
    }

    private function sync(Repository $repository, string $clientId, #[\SensitiveParameter] string $privateKey, ?string $signOnKey, bool $dryRun): RepositorySyncResult
    {
        $variable = null;
        $secret = null;

        try {
            $variable = $this->syncVariable($repository, self::VARIABLE, $clientId, $dryRun);

            if (! $dryRun) {
                $this->writeSecret($repository, $privateKey);
            }
            $secret = SettingChange::Written;

            $publicKey = $signOnKey === null ? null : $this->syncVariable($repository, self::SIGNON_VARIABLE, $signOnKey, $dryRun);

            return new RepositorySyncResult($repository->name, $dryRun, $variable, $secret, signOnKey: $publicKey, signOnKeyMissing: $signOnKey === null);
        } catch (Throwable $exception) {
            return new RepositorySyncResult($repository->name, $dryRun, $variable, $secret, GitHubFailure::reason($exception), signOnKeyMissing: $signOnKey === null);
        }
    }

    /**
     * Creates the variable, or updates it when it differs.
     */
    private function syncVariable(Repository $repository, string $name, string $value, bool $dryRun): SettingChange
    {
        try {
            /** @var string $current */
            $current = $this->github->send(new GetRepositoryVariable($repository, $name))->dto();
        } catch (NotFoundException) {
            if (! $dryRun) {
                $this->github->send(new CreateRepositoryVariable($repository, $name, $value));
            }

            return SettingChange::Created;
        }

        if ($current === $value) {
            return SettingChange::Unchanged;
        }

        if (! $dryRun) {
            $this->github->send(new UpdateRepositoryVariable($repository, $name, $value));
        }

        return SettingChange::Updated;
    }

    private function writeSecret(Repository $repository, #[\SensitiveParameter] string $privateKey): void
    {
        /** @var RepositoryPublicKey $publicKey */
        $publicKey = $this->github->send(new GetRepositoryPublicKey($repository))->dto();

        $key = base64_decode($publicKey->key, true);

        if ($key === false || strlen($key) !== SODIUM_CRYPTO_BOX_PUBLICKEYBYTES) {
            throw new RuntimeException("GitHub gave {$repository->name} a public key that is not a libsodium key.");
        }

        $this->github->send(new PutRepositorySecret(
            $repository,
            self::SECRET,
            base64_encode(sodium_crypto_box_seal($privateKey, $key)),
            $publicKey->keyId,
        ));
    }
}
