<?php

namespace App\Http\Integrations\GitHub\Requests;

use App\Http\Integrations\GitHub\Data\Repository;
use Saloon\Contracts\Body\HasBody;
use Saloon\Enums\Method;
use Saloon\Http\Request;
use Saloon\Traits\Body\HasJsonBody;

/**
 * Creates a repository from a template repository (Use this template): its
 * files only, one commit, never its settings, variables or secrets. GitHub
 * fills it in the background: its files may come a few seconds later.
 *
 * Public, as the template and the existing clients: on a free personal
 * account, the rules of a private repository (rulesets) are refused.
 */
final class CreateRepositoryFromTemplate extends Request implements HasBody
{
    use HasJsonBody;

    protected Method $method = Method::POST;

    public function __construct(
        private readonly Repository $template,
        private readonly Repository $repository,
        private readonly string $description = '',
    ) {}

    public function resolveEndpoint(): string
    {
        return "{$this->template->path()}/generate";
    }

    /**
     * @return array{owner: string, name: string, description: string, private: false, include_all_branches: false}
     */
    protected function defaultBody(): array
    {
        return [
            'owner' => $this->repository->owner,
            'name' => $this->repository->name,
            'description' => $this->description,
            'private' => false,
            'include_all_branches' => false,
        ];
    }
}
