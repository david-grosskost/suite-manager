<?php

namespace App\Actions\Configuration;

use App\Http\Integrations\GitHub\Data\Repository;
use App\Http\Integrations\GitHub\GitHubConnector;
use App\Http\Integrations\GitHub\Requests\GetRepositorySecret;
use App\Http\Integrations\GitHub\Requests\GetRepositoryVariable;
use App\Support\Configuration\SalesAccount;
use Saloon\Exceptions\Request\Statuses\NotFoundException;

/**
 * The salesperson's account of the demos, as set in GitHub (repository of
 * the demos, config demos.repository): its variables, and whether the
 * password hash is set. Reads only.
 */
final class ReadSalesAccount
{
    public function __construct(private readonly GitHubConnector $github) {}

    public function handle(): SalesAccount
    {
        $repository = Repository::ofPlatform(config()->string('demos.repository'));

        return new SalesAccount(
            firstName: $this->variable($repository, SalesAccount::FIRST_NAME),
            lastName: $this->variable($repository, SalesAccount::LAST_NAME),
            email: $this->variable($repository, SalesAccount::EMAIL),
            passwordSet: $this->secretExists($repository, SalesAccount::PASSWORD_HASH),
        );
    }

    private function variable(Repository $repository, string $name): ?string
    {
        try {
            /** @var string $value */
            $value = $this->github->send(new GetRepositoryVariable($repository, $name))->dto();

            return $value === '' ? null : $value;
        } catch (NotFoundException) {
            return null;
        }
    }

    private function secretExists(Repository $repository, string $name): bool
    {
        try {
            $this->github->send(new GetRepositorySecret($repository, $name));
        } catch (NotFoundException) {
            return false;
        }

        return true;
    }
}
