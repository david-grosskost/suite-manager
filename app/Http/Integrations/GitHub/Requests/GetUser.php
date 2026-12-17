<?php

namespace App\Http\Integrations\GitHub\Requests;

use Saloon\Enums\Method;
use Saloon\Http\Request;
use Saloon\Http\Response;

/**
 * A GitHub account, read for its id (an environment's reviewers are given by
 * id).
 */
final class GetUser extends Request
{
    protected Method $method = Method::GET;

    public function __construct(private readonly string $login) {}

    public function resolveEndpoint(): string
    {
        return '/users/'.rawurlencode($this->login);
    }

    public function createDtoFromResponse(Response $response): int
    {
        $id = $response->json('id');

        return is_int($id) ? $id : 0;
    }
}
