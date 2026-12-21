<?php

namespace App\Actions\Configuration;

use App\Exceptions\SalesAccountNotSaved;
use App\Http\Integrations\GitHub\Data\Repository;
use App\Http\Integrations\GitHub\GitHubConnector;
use App\Http\Integrations\GitHub\Requests\GetRepositorySecret;
use App\Support\Configuration\SalesAccount;
use App\Support\GitHub\RepositorySettingsWriter;
use App\Support\SuiteCrmPassword;
use Illuminate\Validation\ValidationException;
use Saloon\Exceptions\Request\Statuses\NotFoundException;
use Throwable;

/**
 * Sets the salesperson's account of the demos in GitHub (repository of the
 * demos): each variable created the first time, then updated; the password,
 * when given, turned into the hash SuiteCRM stores (SuiteCrmPassword) and
 * written as the secret SALES_PASSWORD_HASH. The password is never kept.
 *
 * GitHub writes one setting at a time: the hash goes first (the setting most
 * likely to be refused), and a refusal says which settings were written.
 */
final class SaveSalesAccount
{
    public function __construct(
        private readonly GitHubConnector $github,
        private readonly RepositorySettingsWriter $writer,
    ) {}

    /**
     * @param  string|null  $password  null: the one already set stays (there must be one)
     *
     * @throws ValidationException no password given, none set yet
     * @throws SalesAccountNotSaved GitHub refused a setting
     */
    public function handle(SalesAccount $account, #[\SensitiveParameter] ?string $password): void
    {
        $repository = Repository::ofPlatform(config()->string('demos.repository'));

        if ($password === null && ! $this->passwordSet($repository)) {
            throw ValidationException::withMessages(['password' => __('sales_account.errors.password_required')]);
        }

        /** @var array<string, callable(): mixed> $writes */
        $writes = [];

        if ($password !== null) {
            $hash = SuiteCrmPassword::hash($password);
            $writes[SalesAccount::PASSWORD_HASH] = fn (): mixed => $this->writer->secret($repository, SalesAccount::PASSWORD_HASH, $hash);
        }

        foreach ($account->variables() as $name => $value) {
            $writes[$name] = fn (): mixed => $this->writer->variable($repository, $name, (string) $value);
        }

        $saved = [];

        foreach ($writes as $name => $write) {
            try {
                $write();
            } catch (Throwable $exception) {
                throw new SalesAccountNotSaved($saved, array_values(array_diff(array_keys($writes), $saved)), $exception);
            }

            $saved[] = $name;
        }
    }

    private function passwordSet(Repository $repository): bool
    {
        try {
            $this->github->send(new GetRepositorySecret($repository, SalesAccount::PASSWORD_HASH));
        } catch (NotFoundException) {
            return false;
        }

        return true;
    }
}
