<?php

namespace App\Actions\Clients;

use App\Actions\GitHub\ListPlatformRepositories;
use App\Http\Integrations\GitHub\Data\InstallationRepository;
use App\Http\Integrations\GitHub\Data\Repository;
use App\Models\ClientSnapshot;
use App\Support\Clients\ClientRefresh;
use App\Support\Clients\ClientState;
use App\Support\GitHub\GitHubFailure;
use Throwable;

/**
 * Reads the clients' productions in GitHub and records them as snapshots
 * (client_snapshots), which the pages read. Every suitecrm-client-*
 * repository of the installation but the template, or only one of them
 * (after an action on that client). A client that cannot be read keeps its
 * former values with the reason; the others are still read. The snapshots of
 * repositories gone from GitHub are removed. Not finding the repositories at
 * all throws: the snapshots stay as they were.
 */
final class RefreshClientSnapshots
{
    public function __construct(
        private readonly ListPlatformRepositories $listRepositories,
        private readonly ReadClientRepository $readRepository,
        private readonly ClientRefresh $refresh,
    ) {}

    /**
     * @param  string|null  $repository  one client's repository, else all of them
     * @return list<ClientState> the snapshots written
     */
    public function handle(?string $repository = null): array
    {
        if ($repository !== null) {
            return [$this->record($this->installed($repository))];
        }

        $repositories = $this->clientRepositories();
        $states = array_map($this->record(...), $repositories);

        ClientSnapshot::query()
            ->whereNotIn('repository', array_map(fn (InstallationRepository $installed): string => $installed->repository->name, $repositories))
            ->delete();

        $this->refresh->finished();

        return $states;
    }

    /**
     * @return list<InstallationRepository>
     */
    private function clientRepositories(): array
    {
        return array_values(array_filter(
            $this->listRepositories->handle(),
            fn (InstallationRepository $installed): bool => str_starts_with($installed->repository->name, ClientState::REPOSITORY_PREFIX)
                && $installed->repository->name !== ReadClients::TEMPLATE,
        ));
    }

    /**
     * One repository, known from its snapshot (or its name, for a new client).
     */
    private function installed(string $repository): InstallationRepository
    {
        $htmlUrl = ClientSnapshot::query()->where('repository', $repository)->value('html_url');
        $platform = Repository::ofPlatform($repository);

        return new InstallationRepository(
            $platform,
            false,
            is_string($htmlUrl) ? $htmlUrl : "https://github.com/{$platform->owner}/{$repository}",
        );
    }

    private function record(InstallationRepository $installed): ClientState
    {
        $snapshot = ClientSnapshot::query()->firstOrNew(['repository' => $installed->repository->name]);

        try {
            $state = $this->readRepository->handle($installed);
            $snapshot->fill($state->toArray());
        } catch (Throwable $exception) {
            $snapshot->fill([
                'html_url' => $installed->htmlUrl,
                'deploy_addresses' => $snapshot->exists ? $snapshot->deploy_addresses : [],
                'error' => GitHubFailure::reason($exception),
            ]);
        }

        // Saved even unchanged: updated_at says when it was last read.
        $snapshot->updated_at = now();
        $snapshot->save();

        return $snapshot->toState();
    }
}
