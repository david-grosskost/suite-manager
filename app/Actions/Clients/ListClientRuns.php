<?php

namespace App\Actions\Clients;

use App\Enums\ClientAction;
use App\Http\Integrations\GitHub\Data\Repository;
use App\Http\Integrations\GitHub\Data\RepositoryRun;
use App\Http\Integrations\GitHub\GitHubConnector;
use App\Http\Integrations\GitHub\Requests\ListRepositoryRuns;
use App\Models\ClientRun;
use App\Support\Clients\ClientRunLine;
use App\Support\Clients\ClientState;

/**
 * A client's latest runs of the deploy, staging and extensions workflows, as
 * GitHub tells them, with their launch from the suite-manager when there is
 * one (launched in GitHub or by a release otherwise).
 */
final class ListClientRuns
{
    public const int LIMIT = 10;

    public function __construct(private readonly GitHubConnector $github) {}

    /**
     * @return list<ClientRunLine>
     */
    public function handle(ClientState $client): array
    {
        /** @var list<RepositoryRun> $runs */
        $runs = $this->github->send(new ListRepositoryRuns(Repository::ofPlatform($client->repository)))->dto();

        $lines = [];
        foreach ($runs as $run) {
            $action = ClientAction::fromWorkflowPath($run->path);

            if ($action !== null) {
                $lines[] = ['action' => $action, 'run' => $run];
            }
        }

        $lines = array_slice($lines, 0, self::LIMIT);

        $launches = ClientRun::query()
            ->where('repository', $client->repository)
            ->whereIn('run_id', array_map(fn (array $line): int => $line['run']->id, $lines))
            ->with('launcher')
            ->get()
            ->keyBy('run_id');

        return array_map(
            fn (array $line): ClientRunLine => new ClientRunLine($line['action'], $line['run'], $launches->get($line['run']->id)),
            $lines,
        );
    }
}
