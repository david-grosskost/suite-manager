<?php

namespace App\Support\Clients;

use App\Enums\ClientScanStatus;
use App\Models\ClientScan;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * A client's scans, the latest first, and the result its page shows.
 */
final readonly class ClientScanHistory
{
    /**
     * Days after which a result is called old: a weekly scan was missed.
     */
    public const int FRESH_DAYS = 10;

    /**
     * @param  Collection<int, ClientScan>  $scans
     * @param  string|null  $refusal  why the client cannot be scanned (StartClientScan)
     */
    public function __construct(
        public ClientState $client,
        public Collection $scans,
        public ?string $refusal,
    ) {}

    public function isScanning(): bool
    {
        return $this->scans->contains(fn (ClientScan $scan): bool => $scan->isRunning());
    }

    /**
     * The last valid result.
     */
    public function result(): ?ClientScan
    {
        return $this->scans->first(fn (ClientScan $scan): bool => $scan->report !== null);
    }

    /**
     * The latest scan that ended, when it gave no result.
     */
    public function failure(): ?ClientScan
    {
        $latest = $this->scans->first(fn (ClientScan $scan): bool => ! $scan->isRunning());

        return in_array($latest?->status, [ClientScanStatus::Failed, ClientScanStatus::Lost], true) ? $latest : null;
    }

    /**
     * Whether the production no longer runs the version of this result.
     */
    public function isOutdated(ClientScan $result): bool
    {
        return $this->client->deployedVersion !== null && ltrim($result->version, 'v') !== ltrim($this->client->deployedVersion, 'v');
    }

    public function isOld(ClientScan $result): bool
    {
        $scannedAt = $result->report['scanned_at'] ?? null;

        return $scannedAt !== null && CarbonImmutable::parse($scannedAt)->lessThan(now()->subDays(self::FRESH_DAYS));
    }
}
