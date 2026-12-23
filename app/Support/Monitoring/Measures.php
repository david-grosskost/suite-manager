<?php

namespace App\Support\Monitoring;

use UnexpectedValueException;

/**
 * The latest measures, as Prometheus answers QueryMeasures: one line per
 * measure, gathered here by server and by site.
 */
final readonly class Measures
{
    /**
     * @param  list<array{host: string, up: bool|null, cpu: float|null, memory: float|null, disk: float|null}>  $servers
     * @param  list<array{address: string, server: string, client: string|null, environment: string|null, up: bool|null, duration_ms: int|null, certificate_days: int|null}>  $sites
     */
    public function __construct(public array $servers, public array $sites) {}

    /**
     * @throws UnexpectedValueException when it is not an answer of Prometheus
     */
    public static function fromPrometheus(mixed $answer): self
    {
        /** @var array<string, array<string, float>> $servers */
        $servers = [];
        /** @var array<string, array{labels: array{address: string, server: string, client: string|null, environment: string|null}, values: array<string, float>}> $sites */
        $sites = [];

        foreach (PrometheusAnswer::lines($answer) as ['measure' => $measure, 'server' => $server, 'value' => $value, 'labels' => $labels]) {
            $site = PrometheusAnswer::label($labels, 'site');

            if ($site === null) {
                $servers[$server][$measure] = $value;

                continue;
            }

            $key = "{$site} {$server}";
            $sites[$key] ??= ['labels' => [
                'address' => $site,
                'server' => $server,
                'client' => PrometheusAnswer::label($labels, 'client'),
                'environment' => PrometheusAnswer::label($labels, 'environment', 20),
            ], 'values' => []];
            $sites[$key]['values'][$measure] = $value;
        }

        $serverRows = [];
        foreach ($servers as $host => $values) {
            $serverRows[] = [
                'host' => (string) $host,
                'up' => self::isUp($values['monitoring:server_up'] ?? null),
                'cpu' => $values['monitoring:server_cpu:ratio'] ?? null,
                'memory' => $values['monitoring:server_memory:ratio'] ?? null,
                'disk' => $values['monitoring:server_disk:ratio'] ?? null,
            ];
        }

        $siteRows = [];
        foreach ($sites as $site) {
            $duration = $site['values']['monitoring:site_duration:seconds'] ?? null;
            $certificate = $site['values']['monitoring:site_certificate:days'] ?? null;
            $siteRows[] = [
                ...$site['labels'],
                'up' => self::isUp($site['values']['monitoring:site_up'] ?? null),
                'duration_ms' => $duration === null ? null : max(0, (int) round($duration * 1000)),
                'certificate_days' => $certificate === null ? null : (int) floor($certificate),
            ];
        }

        return new self($serverRows, $siteRows);
    }

    private static function isUp(?float $value): ?bool
    {
        return $value === null ? null : $value >= 1;
    }
}
