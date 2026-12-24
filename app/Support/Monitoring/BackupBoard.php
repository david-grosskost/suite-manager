<?php

namespace App\Support\Monitoring;

use App\Enums\BackupKind;
use App\Enums\BackupState;
use App\Models\BackupAttempt;
use App\Models\BackupRepository;
use App\Models\BackupSnapshot;
use App\Models\ClientMove;
use App\Models\StandbyPlan;
use App\Support\Clients\ClientRow;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * What the pages show of the backups and the standby copies, from what was
 * recorded. Nothing recent (Grafana silent, not configured, a server that no
 * longer publishes, a list read too long ago): « inconnu », whatever was
 * recorded.
 */
final readonly class BackupBoard
{
    public const string NIGHTLY = 'nightly';

    /** A nightly backup older than this is late. */
    public const int NIGHTLY_HOURS = 26;

    /** A server reads its lists again at least twice a day. */
    public const int LIST_HOURS = 26;

    /** A copy is late beyond twice its interval, and this. */
    public const int STANDBY_MARGIN_MINUTES = 30;

    /**
     * @param  Collection<int, BackupRepository>  $repositories
     * @param  Collection<int, BackupSnapshot>  $snapshots  the latest first
     * @param  Collection<int, BackupAttempt>  $attempts
     * @param  Collection<int, StandbyPlan>  $plans
     * @param  Collection<string, string>  $serverNames  by address, in lower case
     * @param  Collection<string, Carbon>  $promotions  first deployment by the suite-manager, by repository
     * @param  Collection<int, ClientMove>  $moves  productions moved, the latest first, with their new server
     */
    public function __construct(
        public bool $configured,
        public bool $current,
        public ?CarbonImmutable $readAt,
        public Collection $repositories,
        public Collection $snapshots,
        public Collection $attempts,
        public Collection $plans,
        private Collection $serverNames,
        private Collection $promotions,
        private Collection $moves,
    ) {}

    /**
     * A client the suite-manager knows.
     */
    public function client(ClientRow $row): ClientBackups
    {
        $slug = $row->client->slug();
        $server = $this->serverOf($row);

        return $this->lights($slug, $server, $server === null ? null : $this->arrival($row, $slug, $server, self::hostsOf($row)));
    }

    /**
     * A production seen from a server: one the suite-manager knows, or not.
     */
    public function production(string $slug, string $server, ?ClientRow $row): ClientBackups
    {
        return $this->lights($slug, $server, $row === null ? null : $this->arrival($row, $slug, $server, [mb_strtolower($server)]));
    }

    /**
     * A client only Grafana knows, on the server that tests its site.
     */
    public function unknownClient(string $slug, ?string $server): ClientBackups
    {
        return $this->lights($slug, $this->serverAmong(self::hosts([$server])), null);
    }

    /**
     * The backups and the copies of a client still kept, the latest first,
     * wherever they are.
     *
     * @return Collection<int, BackupSnapshot>
     */
    public function datesOf(string $slug, BackupKind $kind): Collection
    {
        return $this->snapshots->filter(fn (BackupSnapshot $snapshot): bool => $snapshot->kind === $kind && $snapshot->client === $slug)->values();
    }

    /**
     * A server's name in the suite-manager, else its address.
     */
    public function serverName(string $host): string
    {
        return $this->serverNames->get(mb_strtolower($host)) ?? $host;
    }

    /**
     * The repository of a server's backups, or of its copies on another one.
     */
    public function repository(BackupKind $kind, string $server, ?string $keptOn = null): ?BackupRepository
    {
        return $this->repositories->first(fn (BackupRepository $repository): bool => $repository->kind === $kind
            && self::same($repository->server, $server)
            && ($keptOn === null ? $repository->kept_on === null : self::same($repository->kept_on, $keptOn)));
    }

    /**
     * Whether what is known of a repository still holds.
     */
    public function isKnown(?BackupRepository $repository): bool
    {
        return $this->configured && $this->current && $repository !== null && $repository->current
            && $repository->read_at !== null && $repository->read_at->greaterThanOrEqualTo(now()->subHours(self::LIST_HOURS));
    }

    /**
     * The latest backup of a server's night, for one of its productions.
     */
    public function nightly(string $slug, string $server, ?CarbonInterface $arrivedAt = null): BackupLight
    {
        $repository = $this->repository(BackupKind::Backup, $server);
        $latest = $this->datesOf($slug, BackupKind::Backup)
            ->first(fn (BackupSnapshot $snapshot): bool => $snapshot->type === self::NIGHTLY && self::same($snapshot->server, $server));

        return $this->light(
            $repository,
            $latest,
            self::NIGHTLY_HOURS * 60,
            $this->attempts->first(fn (BackupAttempt $attempt): bool => $attempt->kind === BackupKind::Backup && $attempt->type === self::NIGHTLY && self::same($attempt->server, $server)),
            $arrivedAt,
            $this->serverName($server),
            __('monitoring.backups.first_nightly'),
        );
    }

    /**
     * The latest standby copy of a production made by the server it runs on.
     */
    public function standby(string $slug, string $server, ?CarbonInterface $arrivedAt = null): BackupLight
    {
        $plan = $this->planOf($slug, $server);
        $latest = fn (?string $keptOn): ?BackupSnapshot => $this->datesOf($slug, BackupKind::Standby)
            ->first(fn (BackupSnapshot $snapshot): bool => self::same($snapshot->server, $server) && ($keptOn === null || self::same($snapshot->kept_on, $keptOn)));

        if (! $this->publishes($server) || $plan === null) {
            $last = $latest($plan?->kept_on);

            return new BackupLight(BackupState::Unknown, $last?->taken_at, $last?->kept_on === null ? null : $this->serverName($last->kept_on));
        }

        if ($plan->interval_seconds === null || $plan->kept_on === null) {
            $last = $latest(null);
            // Off, or stopped (nothing changes any more): on purpose. The rest is to be put right.
            $state = in_array($plan->disabled_reason, ['off', 'stopped'], true) ? BackupState::Disabled : BackupState::Missing;

            return new BackupLight($state, $last?->taken_at, $last?->kept_on === null ? null : $this->serverName($last->kept_on), self::reason($plan->disabled_reason));
        }

        return $this->light(
            $this->repository(BackupKind::Standby, $server, $plan->kept_on),
            $latest($plan->kept_on),
            2 * intdiv($plan->interval_seconds, 60) + self::STANDBY_MARGIN_MINUTES,
            $this->attempts->first(fn (BackupAttempt $attempt): bool => $attempt->kind === BackupKind::Standby && $attempt->client === $slug && self::same($attempt->server, $server)),
            $arrivedAt,
            $this->serverName($plan->kept_on),
            __('monitoring.backups.first_standby'),
        );
    }

    /**
     * What the server of a client says of its standby copy; null: unknown.
     */
    public function plan(ClientRow $row): ?StandbyPlan
    {
        $server = $this->serverOf($row);

        return $server !== null && $this->publishes($server) ? $this->planOf($row->client->slug(), $server) : null;
    }

    /**
     * Where a server copies its productions; null: unknown, it publishes
     * nothing. Each production names its standby server, the server itself
     * does not: its own is the one chosen for it when a production goes there,
     * else the most used. The productions copied elsewhere are the exceptions.
     */
    public function standbyUse(string $server, ?string $chosen): ?StandbyUse
    {
        if (! $this->publishes($server)) {
            return null;
        }

        $plans = $this->plans->filter(fn (StandbyPlan $plan): bool => self::same($plan->server, $server));
        $hosts = $plans->map(fn (StandbyPlan $plan): ?string => $plan->kept_on === null ? null : mb_strtolower($plan->kept_on))->filter();
        $host = $chosen !== null && $hosts->contains(mb_strtolower($chosen))
            ? mb_strtolower($chosen)
            : $hosts->countBy()->sortDesc()->keys()->first();
        $host = $host === null ? null : (string) $host;

        return new StandbyUse(
            host: $host,
            name: $host === null ? null : $this->serverName($host),
            copies: $host !== null && $this->hasCopies($server, $host),
            reason: $host === null ? $plans->first()?->disabled_reason : null,
            elsewhere: $host === null ? [] : array_values($plans
                ->filter(fn (StandbyPlan $plan): bool => $plan->kept_on !== null && ! self::same($plan->kept_on, $host))
                ->map(fn (StandbyPlan $plan): array => ['client' => $plan->client, 'kept_on' => $this->serverName((string) $plan->kept_on)])
                ->all()),
        );
    }

    private function hasCopies(string $server, string $keptOn): bool
    {
        return $this->snapshots->contains(fn (BackupSnapshot $snapshot): bool => $snapshot->kind === BackupKind::Standby
            && self::same($snapshot->server, $server) && self::same($snapshot->kept_on, $keptOn));
    }

    private function planOf(string $slug, string $server): ?StandbyPlan
    {
        return $this->plans->first(fn (StandbyPlan $plan): bool => $plan->client === $slug && self::same($plan->server, $server));
    }

    /**
     * Whether a server still publishes. Its settings are, every minute: they
     * hold while it does.
     */
    private function publishes(string $server): bool
    {
        return $this->configured && $this->current
            && $this->repositories->contains(fn (BackupRepository $repository): bool => $repository->current && self::same($repository->server, $server));
    }

    /**
     * The addresses a client's production may be known by.
     *
     * @return list<string>
     */
    private static function hostsOf(ClientRow $row): array
    {
        return self::hosts([$row->server?->host, $row->client->deployHost, ...$row->client->deployAddresses]);
    }

    private function serverOf(ClientRow $row): ?string
    {
        return $this->serverAmong(self::hostsOf($row));
    }

    private function lights(string $slug, ?string $server, ?CarbonInterface $arrivedAt): ClientBackups
    {
        return $server === null
            ? new ClientBackups($slug, new BackupLight(BackupState::Unknown), new BackupLight(BackupState::Unknown))
            : new ClientBackups($slug, $this->nightly($slug, $server, $arrivedAt), $this->standby($slug, $server, $arrivedAt));
    }

    private function light(?BackupRepository $repository, ?BackupSnapshot $latest, int $minutes, ?BackupAttempt $attempt, ?CarbonInterface $arrivedAt, string $keeper, string $first): BackupLight
    {
        $limit = now()->subMinutes($minutes);
        // Made since the list was read: it says nothing of the latest one.
        $outdated = $attempt !== null && $attempt->succeeded && $repository?->read_at !== null && $attempt->attempted_at->greaterThan($repository->read_at);

        $state = match (true) {
            ! $this->isKnown($repository) => BackupState::Unknown,
            $latest !== null && $latest->taken_at->greaterThanOrEqualTo($limit) => BackupState::Ok,
            $outdated => BackupState::Unknown,
            $arrivedAt !== null && $arrivedAt->greaterThanOrEqualTo($limit) => BackupState::Pending,
            $latest === null => BackupState::Missing,
            default => BackupState::Late,
        };

        return new BackupLight($state, $latest?->taken_at, $keeper, match (true) {
            $state === BackupState::Pending => $first,
            $attempt?->succeeded === false => (string) __('monitoring.backups.last_failed'),
            default => null,
        });
    }

    /**
     * When a production arrived on its server: moved there, or deployed for the
     * first time. GitHub only tells the latest deployment: a backup of it made
     * earlier shows it was not the first.
     *
     * @param  list<string>  $hosts
     */
    private function arrival(ClientRow $row, string $slug, string $server, array $hosts): ?CarbonInterface
    {
        $repository = $row->client->repository;
        $move = $this->moves->first(fn (ClientMove $move): bool => $move->repository === $repository);

        if ($move?->productionServer !== null && in_array(mb_strtolower($move->productionServer->host), $hosts, true)) {
            return $move->production_moved_at;
        }

        $promotedAt = $this->promotions->get($repository);

        if ($promotedAt !== null) {
            return $promotedAt;
        }

        $oldest = $this->snapshots->last(fn (BackupSnapshot $snapshot): bool => $snapshot->client === $slug && self::same($snapshot->server, $server));
        $deployedAt = $row->client->deployedAt;

        return $deployedAt !== null && $oldest !== null && $oldest->taken_at->lessThan($deployedAt) ? $oldest->taken_at : $deployedAt;
    }

    /**
     * The address, as published, of the first of these servers that publishes
     * its backups.
     *
     * @param  list<string>  $hosts
     */
    private function serverAmong(array $hosts): ?string
    {
        foreach ($hosts as $host) {
            $server = $this->repositories->first(fn (BackupRepository $repository): bool => self::same($repository->server, $host))->server
                ?? $this->plans->first(fn (StandbyPlan $plan): bool => self::same($plan->server, $host))?->server;

            if ($server !== null) {
                return $server;
            }
        }

        return null;
    }

    /**
     * @param  list<string|null>  $hosts
     * @return list<string>
     */
    private static function hosts(array $hosts): array
    {
        return array_values(array_unique(array_map(mb_strtolower(...), array_filter($hosts, fn (?string $host): bool => $host !== null && $host !== ''))));
    }

    public static function reason(?string $reason): string
    {
        return in_array($reason, ['off', 'no-host', 'invalid', 'not-prepared', 'stopped'], true)
            ? __("monitoring.backups.reasons.{$reason}")
            : __('monitoring.backups.reasons.other');
    }

    public static function same(?string $a, string $b): bool
    {
        return $a !== null && mb_strtolower($a) === mb_strtolower($b);
    }
}
