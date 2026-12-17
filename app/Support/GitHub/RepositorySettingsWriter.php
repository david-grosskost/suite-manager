<?php

namespace App\Support\GitHub;

use App\Enums\SettingChange;
use App\Http\Integrations\GitHub\Data\Repository;
use App\Http\Integrations\GitHub\Data\RepositoryPublicKey;
use App\Http\Integrations\GitHub\GitHubConnector;
use App\Http\Integrations\GitHub\Requests\CreateRepositoryVariable;
use App\Http\Integrations\GitHub\Requests\DeleteEnvironmentVariable;
use App\Http\Integrations\GitHub\Requests\GetEnvironmentPublicKey;
use App\Http\Integrations\GitHub\Requests\GetEnvironmentVariable;
use App\Http\Integrations\GitHub\Requests\GetRepositoryPublicKey;
use App\Http\Integrations\GitHub\Requests\GetRepositoryVariable;
use App\Http\Integrations\GitHub\Requests\PutEnvironmentSecret;
use App\Http\Integrations\GitHub\Requests\PutRepositorySecret;
use App\Http\Integrations\GitHub\Requests\SaveEnvironmentVariable;
use App\Http\Integrations\GitHub\Requests\UpdateRepositoryVariable;
use RuntimeException;
use Saloon\Exceptions\Request\Statuses\NotFoundException;

/**
 * Writes the Actions variables and secrets of a repository, each time to the
 * same end: a variable is created, changed or left as it is; a secret, which
 * GitHub never gives back, is written again.
 */
final class RepositorySettingsWriter
{
    public function __construct(private readonly GitHubConnector $github) {}

    /**
     * A variable of the repository. A dry run reads but writes nothing.
     */
    public function variable(Repository $repository, string $name, string $value, bool $dryRun = false): SettingChange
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

    /**
     * A variable of one environment, which must exist.
     */
    public function environmentVariable(Repository $repository, string $environment, string $name, string $value): SettingChange
    {
        try {
            /** @var string $current */
            $current = $this->github->send(new GetEnvironmentVariable($repository, $environment, $name))->dto();
        } catch (NotFoundException) {
            $this->github->send(new SaveEnvironmentVariable($repository, $environment, $name, $value, exists: false));

            return SettingChange::Created;
        }

        if ($current === $value) {
            return SettingChange::Unchanged;
        }

        $this->github->send(new SaveEnvironmentVariable($repository, $environment, $name, $value, exists: true));

        return SettingChange::Updated;
    }

    /**
     * Removes a variable of one environment, if it is there.
     */
    public function deleteEnvironmentVariable(Repository $repository, string $environment, string $name): SettingChange
    {
        try {
            $this->github->send(new DeleteEnvironmentVariable($repository, $environment, $name));
        } catch (NotFoundException) {
            return SettingChange::Unchanged;
        }

        return SettingChange::Updated;
    }

    /**
     * A secret of one environment, encrypted with that environment's public key.
     */
    public function environmentSecret(Repository $repository, string $environment, string $name, #[\SensitiveParameter] string $value): SettingChange
    {
        /** @var RepositoryPublicKey $publicKey */
        $publicKey = $this->github->send(new GetEnvironmentPublicKey($repository, $environment))->dto();

        $this->github->send(new PutEnvironmentSecret(
            $repository,
            $environment,
            $name,
            self::seal($repository, $publicKey, $value),
            $publicKey->keyId,
        ));

        return SettingChange::Written;
    }

    /**
     * A secret of the repository, encrypted with its public key: only GitHub
     * can open it.
     */
    public function secret(Repository $repository, string $name, #[\SensitiveParameter] string $value): SettingChange
    {
        /** @var RepositoryPublicKey $publicKey */
        $publicKey = $this->github->send(new GetRepositoryPublicKey($repository))->dto();

        $this->github->send(new PutRepositorySecret(
            $repository,
            $name,
            self::seal($repository, $publicKey, $value),
            $publicKey->keyId,
        ));

        return SettingChange::Written;
    }

    /**
     * Encrypted for GitHub alone (libsodium sealed box), base64.
     */
    private static function seal(Repository $repository, RepositoryPublicKey $publicKey, #[\SensitiveParameter] string $value): string
    {
        $key = base64_decode($publicKey->key, true);

        if ($key === false || strlen($key) !== SODIUM_CRYPTO_BOX_PUBLICKEYBYTES) {
            throw new RuntimeException("GitHub gave {$repository->name} a public key that is not a libsodium key.");
        }

        return base64_encode(sodium_crypto_box_seal($value, $key));
    }
}
