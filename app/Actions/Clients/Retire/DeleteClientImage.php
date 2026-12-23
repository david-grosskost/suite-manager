<?php

namespace App\Actions\Clients\Retire;

use App\Http\Integrations\GitHub\GitHubConnector;
use App\Http\Integrations\GitHub\Requests\DeleteUserPackage;
use App\Http\Integrations\GitHub\Requests\GetUserPackage;
use App\Models\ClientRetirement;
use Saloon\Exceptions\Request\Statuses\ForbiddenException;
use Saloon\Exceptions\Request\Statuses\NotFoundException;
use Saloon\Exceptions\Request\Statuses\UnauthorizedException;

/**
 * The step « image » of a retirement: the client's image on GHCR
 * (ghcr.io/<owner>/suitecrm-client-<slug>) deleted with all its versions.
 * A client that never published one (never released) has nothing to delete:
 * the image is looked for first, as a refused deletion does not tell. GitHub
 * documents the deletion for personal access tokens (classic) only, and the
 * App has no Packages permission: when GitHub refuses (401, 403 or 404), the
 * image is left « à faire à la main », with the link to its settings. Never
 * blocks.
 */
final class DeleteClientImage
{
    public function __construct(private readonly GitHubConnector $github) {}

    public function handle(ClientRetirement $retirement): bool
    {
        if ($retirement->image_outcome !== null) {
            return true;
        }

        $retirement->update(['image_outcome' => $this->isAbsent($retirement) ? ClientRetirement::IMAGE_NOTHING : $this->delete($retirement)]);

        return true;
    }

    /**
     * Only when GitHub says so: a refusal to answer is not an absence.
     */
    private function isAbsent(ClientRetirement $retirement): bool
    {
        try {
            $this->github->send(new GetUserPackage(config()->string('services.github.owner'), $retirement->repository));
        } catch (NotFoundException) {
            return true;
        } catch (ForbiddenException|UnauthorizedException) {
            return false;
        }

        return false;
    }

    /**
     * @return string the outcome: deleted, or manual when GitHub refuses
     */
    private function delete(ClientRetirement $retirement): string
    {
        try {
            $this->github->send(new DeleteUserPackage(config()->string('services.github.owner'), $retirement->repository));
        } catch (ForbiddenException|NotFoundException|UnauthorizedException) {
            return ClientRetirement::IMAGE_MANUAL;
        }

        return ClientRetirement::IMAGE_DELETED;
    }
}
