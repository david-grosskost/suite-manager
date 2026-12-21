<?php

namespace App\Actions\Clients\Retire;

use App\Http\Integrations\GitHub\GitHubConnector;
use App\Http\Integrations\GitHub\Requests\DeleteUserPackage;
use App\Models\ClientRetirement;
use Saloon\Exceptions\Request\Statuses\ForbiddenException;
use Saloon\Exceptions\Request\Statuses\NotFoundException;
use Saloon\Exceptions\Request\Statuses\UnauthorizedException;

/**
 * The step « image » of a retirement: the client's image on GHCR
 * (ghcr.io/<owner>/suitecrm-client-<slug>) deleted with all its versions.
 * GitHub documents the packages API for personal access tokens (classic)
 * only, and the App has no Packages permission: when GitHub refuses (401,
 * 403, or 404 for a package it does not show to the App), the image is left
 * « à faire à la main », with the link to its settings. Never blocks.
 */
final class DeleteClientImage
{
    public function __construct(private readonly GitHubConnector $github) {}

    public function handle(ClientRetirement $retirement): bool
    {
        if ($retirement->image_outcome !== null) {
            return true;
        }

        try {
            $this->github->send(new DeleteUserPackage(config()->string('services.github.owner'), $retirement->repository));
            $outcome = ClientRetirement::IMAGE_DELETED;
        } catch (ForbiddenException|NotFoundException|UnauthorizedException) {
            $outcome = ClientRetirement::IMAGE_MANUAL;
        }

        $retirement->update(['image_outcome' => $outcome]);

        return true;
    }
}
