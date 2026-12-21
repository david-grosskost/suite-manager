<?php

namespace App\Actions\Clients\Retire;

use App\Exceptions\ClientRetirementFailed;
use App\Http\Integrations\GitHub\GitHubConnector;
use App\Http\Integrations\GitHub\Requests\DeleteRepository;
use App\Http\Integrations\GitHub\Requests\UpdateRepository;
use App\Models\ClientRetirement;
use Saloon\Exceptions\Request\Statuses\ForbiddenException;
use Saloon\Exceptions\Request\Statuses\NotFoundException;

/**
 * The step « repository » of a retirement: the client's repository deleted,
 * or archived (read-only, code and history kept) when the box was unchecked.
 * The App has Administration in write, which both need. A repository already
 * gone is not an error.
 */
final class RemoveClientRepository
{
    public function __construct(private readonly GitHubConnector $github) {}

    public function handle(ClientRetirement $retirement): bool
    {
        if ($retirement->repository_outcome !== null) {
            return true;
        }

        try {
            if ($retirement->delete_repository) {
                $this->github->send(new DeleteRepository($retirement->gitHubRepository()));
                $outcome = ClientRetirement::REPOSITORY_DELETED;
            } else {
                $this->github->send(new UpdateRepository($retirement->gitHubRepository(), ['archived' => true]));
                $outcome = ClientRetirement::REPOSITORY_ARCHIVED;
            }
        } catch (NotFoundException) {
            $outcome = ClientRetirement::REPOSITORY_GONE;
        } catch (ForbiddenException) {
            throw new ClientRetirementFailed(__('clients.retire.errors.repository_forbidden'));
        }

        $retirement->update(['repository_outcome' => $outcome]);

        return true;
    }
}
