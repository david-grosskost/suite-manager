<?php

namespace App\Http\Integrations\GitHub\Requests;

use App\Http\Integrations\GitHub\Data\InstallationRepository;
use App\Http\Integrations\GitHub\Data\InstallationRepositoryPage;
use App\Http\Integrations\GitHub\Data\Repository;
use Illuminate\Support\Fluent;
use Saloon\Enums\Method;
use Saloon\Http\Request;
use Saloon\Http\Response;

/**
 * One page of the repositories the App's installation can reach. Sent with
 * the installation token.
 */
final class ListInstallationRepositories extends Request
{
    /**
     * The most GitHub gives in one page.
     */
    public const int PER_PAGE = 100;

    protected Method $method = Method::GET;

    public function __construct(private readonly int $page = 1) {}

    public function resolveEndpoint(): string
    {
        return '/installation/repositories';
    }

    /**
     * @return array{per_page: int, page: int}
     */
    protected function defaultQuery(): array
    {
        return ['per_page' => self::PER_PAGE, 'page' => $this->page];
    }

    public function createDtoFromResponse(Response $response): InstallationRepositoryPage
    {
        $page = new Fluent($response->array());

        return new InstallationRepositoryPage(
            total: $page->integer('total_count'),
            repositories: array_values(array_map(
                function (mixed $item): InstallationRepository {
                    $repository = new Fluent(is_array($item) ? $item : []);

                    return new InstallationRepository(
                        repository: new Repository(
                            $repository->string('owner.login')->toString(),
                            $repository->string('name')->toString(),
                        ),
                        archived: $repository->boolean('archived'),
                        htmlUrl: $repository->string('html_url')->toString(),
                    );
                },
                $page->array('repositories'),
            )),
        );
    }
}
