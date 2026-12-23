<?php

namespace App\Actions\Clients;

use App\Actions\Clients\Scan\ReadClientsSecurity;
use App\Models\Client;
use App\Support\Clients\ClientRow;
use App\Support\Clients\ClientServers;
use App\Support\Clients\ClientState;
use Illuminate\Support\Collection;

/**
 * One page of the clients list. The clients are their snapshots (ReadClients:
 * the database, never GitHub), matched with the recorded servers by address
 * (DEPLOY_HOST, or an IP address it resolved to, = Server.host), then
 * searched, sorted and paged here. The clients the suite-manager is
 * creating are there too, with their step, their repository read or not.
 */
final class ListClients
{
    public function __construct(
        private readonly ReadClients $readClients,
        private readonly ClientServers $servers,
        private readonly ReadClientsSecurity $readSecurity,
    ) {}

    /**
     * Each search word must be found in the client, its address, its server's
     * name or address, or its versions. Orderings use the fields of
     * ClientListRequest: name, deployed_at.
     *
     * @param  list<string>  $searchWords
     * @param  list<array{column: string, direction: 'asc'|'desc'}>  $orderings
     * @return array{total: int, filtered: int, clients: list<ClientRow>}
     */
    public function handle(array $searchWords, array $orderings, int $offset, int $limit): array
    {
        $rows = $this->withCreations($this->servers->rows($this->readClients->handle()));
        $total = $rows->count();

        foreach ($searchWords as $word) {
            $rows = $rows->filter(fn (ClientRow $row): bool => $this->matches($row, $word));
        }

        $sorted = $rows->sort(fn (ClientRow $a, ClientRow $b): int => $this->compare($a, $b, $orderings))->values();

        $shown = array_values($sorted->slice($offset, $limit)->all());
        $securities = $this->readSecurity->handle(array_map(fn (ClientRow $row): string => $row->client->repository, $shown));

        return [
            'total' => $total,
            'filtered' => $sorted->count(),
            'clients' => array_map(fn (ClientRow $row): ClientRow => $row->withSecurity($securities[$row->client->repository]), $shown),
        ];
    }

    /**
     * @param  Collection<int, ClientRow>  $rows
     * @return Collection<int, ClientRow>
     */
    private function withCreations(Collection $rows): Collection
    {
        $creations = Client::query()->inCreation()->with('productionServer')->get()->keyBy('repository');

        if ($creations->isEmpty()) {
            return $rows;
        }

        $rows = $rows->map(fn (ClientRow $row): ClientRow => $creations->has($row->client->repository)
            ? new ClientRow($row->client, $row->server ?? $creations[$row->client->repository]->productionServer, $creations[$row->client->repository], $row->recordedName, $row->stagingServer)
            : $row);
        $listed = $rows->map(fn (ClientRow $row): string => $row->client->repository)->all();
        $owner = config()->string('services.github.owner');

        foreach ($creations as $repository => $creation) {
            if (! in_array($repository, $listed, true)) {
                $rows->push(new ClientRow(
                    new ClientState((string) $repository, "https://github.com/{$owner}/{$repository}"),
                    $creation->productionServer,
                    $creation,
                ));
            }
        }

        return $rows;
    }

    private function matches(ClientRow $row, string $word): bool
    {
        $haystack = implode(' ', array_filter([
            $row->client->slug(),
            $row->name(),
            $row->client->appHost,
            $row->client->deployHost,
            $row->server?->name,
            $row->client->deployedVersion,
            $row->client->latestRelease,
        ]));

        return mb_stripos($haystack, $word) !== false;
    }

    /**
     * @param  list<array{column: string, direction: 'asc'|'desc'}>  $orderings
     */
    private function compare(ClientRow $a, ClientRow $b, array $orderings): int
    {
        foreach ($orderings as $ordering) {
            $result = $this->value($a, $ordering['column']) <=> $this->value($b, $ordering['column']);

            if ($result !== 0) {
                return $ordering['direction'] === 'desc' ? -$result : $result;
            }
        }

        return strcmp($a->client->repository, $b->client->repository);
    }

    /**
     * The value a column sorts on; null (never deployed) comes first.
     */
    private function value(ClientRow $row, string $column): ?string
    {
        return match ($column) {
            'deployed_at' => $row->client->deployedAt?->toIso8601String(),
            default => $row->name(),
        };
    }
}
