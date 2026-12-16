<?php

namespace App\Actions\GitHub;

use App\Http\Integrations\GitHub\Data\InstallationRepository;
use App\Http\Integrations\GitHub\Data\InstallationRepositoryPage;
use App\Http\Integrations\GitHub\GitHubConnector;
use App\Http\Integrations\GitHub\Requests\ListInstallationRepositories;

/**
 * The SuiteCRM repositories the GitHub App's installation reaches (core,
 * clients, extensions, templates): every page, those named suitecrm-*, not
 * archived (an archived repository is read-only), sorted by name. On demand,
 * the suite-manager's own repository too: its release workflow acts as the
 * App like theirs.
 */
final class ListPlatformRepositories
{
    public const string PREFIX = 'suitecrm-';

    /**
     * The suite-manager's repository, given the App's settings like the SuiteCRM ones.
     */
    public const string SUITE_MANAGER = 'suite-manager';

    /**
     * Stops a broken pagination from looping: 50 pages of 100 repositories.
     */
    private const int MAX_PAGES = 50;

    public function __construct(private readonly GitHubConnector $github) {}

    /**
     * @param  bool  $withSuiteManager  add the suite-manager's repository (the settings sync)
     * @return list<InstallationRepository>
     */
    public function handle(bool $withSuiteManager = false): array
    {
        $repositories = [];
        $page = 1;

        do {
            /** @var InstallationRepositoryPage $result */
            $result = $this->github->send(new ListInstallationRepositories($page))->dto();
            array_push($repositories, ...$result->repositories);
            $page++;
        } while ($result->repositories !== [] && count($repositories) < $result->total && $page <= self::MAX_PAGES);

        $platform = array_filter(
            $repositories,
            fn (InstallationRepository $repository): bool => ! $repository->archived
                && (str_starts_with($repository->repository->name, self::PREFIX)
                    || ($withSuiteManager && $repository->repository->name === self::SUITE_MANAGER)),
        );

        usort($platform, fn (InstallationRepository $a, InstallationRepository $b): int => strcmp($a->repository->name, $b->repository->name));

        return $platform;
    }
}
