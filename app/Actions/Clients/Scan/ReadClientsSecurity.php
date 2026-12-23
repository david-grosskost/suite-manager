<?php

namespace App\Actions\Clients\Scan;

use App\Models\ClientScan;
use App\Support\Clients\ClientSecurity;

/**
 * The security light of several clients at once, for their list: from the
 * database, in as many queries for one client as for a hundred, without the
 * reports themselves.
 */
final class ReadClientsSecurity
{
    /**
     * @param  list<string>  $repositories
     * @return array<string, ClientSecurity> by repository, every one asked for
     */
    public function handle(array $repositories): array
    {
        $scans = ClientScan::query()->whereIn('repository', $repositories);
        $latest = $scans->clone()->groupBy('repository')->selectRaw('max(id) as id')->toBase()->pluck('id');
        $results = $scans->clone()->valid()->groupBy('repository')->selectRaw('max(id) as id')->toBase()->pluck('id');

        $read = ClientScan::query()
            ->whereIn('id', $latest->merge($results)->unique())
            ->get(['id', 'repository', 'status', 'critical_count', 'created_at']);

        $securities = [];

        foreach ($repositories as $repository) {
            $securities[$repository] = new ClientSecurity(
                $read->first(fn (ClientScan $scan): bool => $scan->repository === $repository && $latest->contains($scan->id)),
                $read->first(fn (ClientScan $scan): bool => $scan->repository === $repository && $results->contains($scan->id)),
            );
        }

        return $securities;
    }
}
