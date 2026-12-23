<?php

namespace App\Support\Monitoring;

use App\Enums\BackupKind;
use Carbon\CarbonImmutable;
use UnexpectedValueException;

/**
 * The backups and the copies, as Prometheus answers QueryBackups: one line per
 * measure, turned here into the rows to record. Productions only.
 */
final readonly class BackupMeasures
{
    /**
     * @param  list<string>  $servers  those that published something
     * @param  list<array{kind: BackupKind, server: string, kept_on: string|null, read_at: CarbonImmutable|null, size_bytes: int|null}>  $repositories
     * @param  list<array{kind: BackupKind, server: string, kept_on: string|null, snapshot: string, type: string|null, client: string|null, taken_at: CarbonImmutable}>  $snapshots
     * @param  list<array{kind: BackupKind, server: string, type: string|null, client: string|null, attempted_at: CarbonImmutable, succeeded: bool}>  $attempts
     * @param  list<array{server: string, client: string, kept_on: string|null, interval_seconds: int|null, disabled_reason: string|null}>  $plans
     */
    public function __construct(
        public array $servers,
        public array $repositories,
        public array $snapshots,
        public array $attempts,
        public array $plans,
    ) {}

    /**
     * @throws UnexpectedValueException when it is not an answer of Prometheus
     */
    public static function fromPrometheus(mixed $answer): self
    {
        $servers = $repositories = $snapshots = $attempts = $plans = [];

        foreach (PrometheusAnswer::lines($answer) as ['measure' => $name, 'server' => $server, 'value' => $value, 'labels' => $labels]) {
            if (preg_match('/^server_(backup|standby)_(.+)$/', $name, $matches) !== 1) {
                continue;
            }

            $kind = BackupKind::from($matches[1]);
            $keptOn = PrometheusAnswer::label($labels, 'kept_on');
            $client = PrometheusAnswer::label($labels, 'client');
            $type = PrometheusAnswer::label($labels, 'type', 40);
            $servers[$server] = $server;

            // One line per measure: those of the same thing are put together.
            $repository = "{$kind->value} {$server} {$keptOn}";
            $attempt = "{$kind->value} {$server} {$type} {$client}";

            switch ($matches[2]) {
                case 'timestamp_seconds':
                    $snapshot = PrometheusAnswer::label($labels, 'snapshot', 64);
                    if ($snapshot !== null) {
                        $snapshots[] = ['kind' => $kind, 'server' => $server, 'kept_on' => $keptOn, 'snapshot' => $snapshot, 'type' => $type, 'client' => $client, 'taken_at' => self::date($value)];
                    }
                    break;
                case 'read_timestamp_seconds':
                case 'repository_bytes':
                    $repositories[$repository] ??= ['kind' => $kind, 'server' => $server, 'kept_on' => $keptOn, 'read_at' => null, 'size_bytes' => null];
                    if ($matches[2] === 'repository_bytes') {
                        $repositories[$repository]['size_bytes'] = max(0, (int) $value);
                    } else {
                        $repositories[$repository]['read_at'] = self::date($value);
                    }
                    break;
                case 'attempt_timestamp_seconds':
                case 'attempt_success':
                    $attempts[$attempt] ??= ['kind' => $kind, 'server' => $server, 'type' => $type, 'client' => $client, 'attempted_at' => null, 'succeeded' => null];
                    if ($matches[2] === 'attempt_success') {
                        $attempts[$attempt]['succeeded'] = $value >= 1;
                    } else {
                        $attempts[$attempt]['attempted_at'] = self::date($value);
                    }
                    break;
                case 'interval_seconds':
                    if ($client !== null) {
                        $plans["{$server} {$client}"] = ['server' => $server, 'client' => $client, 'kept_on' => $keptOn, 'interval_seconds' => max(0, (int) $value), 'disabled_reason' => null];
                    }
                    break;
                case 'disabled':
                    if ($client !== null) {
                        $plans["{$server} {$client}"] ??= ['server' => $server, 'client' => $client, 'kept_on' => null, 'interval_seconds' => null, 'disabled_reason' => PrometheusAnswer::label($labels, 'reason', 40)];
                    }
                    break;
            }
        }

        $complete = [];
        foreach ($attempts as $row) {
            if ($row['attempted_at'] !== null && $row['succeeded'] !== null) {
                $complete[] = $row;
            }
        }

        return new self(array_values($servers), array_values($repositories), $snapshots, $complete, array_values($plans));
    }

    private static function date(float $timestamp): CarbonImmutable
    {
        return CarbonImmutable::createFromTimestamp((int) $timestamp, config()->string('app.timezone'));
    }
}
