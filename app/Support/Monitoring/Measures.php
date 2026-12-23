<?php

namespace App\Support\Monitoring;

use UnexpectedValueException;

/**
 * The latest measures, as Prometheus answers QueryMeasures: one line per
 * measure, gathered here by server and by site.
 */
final readonly class Measures
{
    private const int LABEL_LENGTH = 255;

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
        $data = is_array($answer) && ($answer['status'] ?? null) === 'success' && is_array($answer['data'] ?? null) ? $answer['data'] : [];

        if (! is_array($data['result'] ?? null)) {
            throw new UnexpectedValueException('Not an answer of Prometheus.');
        }

        /** @var array<string, array<string, float>> $servers */
        $servers = [];
        /** @var array<string, array{labels: array{address: string, server: string, client: string|null, environment: string|null}, values: array<string, float>}> $sites */
        $sites = [];

        foreach ($data['result'] as $line) {
            $labels = is_array($line) && is_array($line['metric'] ?? null) ? $line['metric'] : [];
            $sample = is_array($line) && is_array($line['value'] ?? null) ? ($line['value'][1] ?? null) : null;
            $measure = self::label($labels, '__name__');
            $server = self::label($labels, 'server');
            $site = self::label($labels, 'site');

            // « NaN » and « +Inf » are no measure.
            if ($measure === null || $server === null || ! is_numeric($sample)) {
                continue;
            }

            if ($site === null) {
                $servers[$server][$measure] = (float) $sample;

                continue;
            }

            $key = "{$site} {$server}";
            $sites[$key] ??= ['labels' => [
                'address' => $site,
                'server' => $server,
                'client' => self::label($labels, 'client'),
                'environment' => self::label($labels, 'environment', 20),
            ], 'values' => []];
            $sites[$key]['values'][$measure] = (float) $sample;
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

    /**
     * @param  array<mixed>  $labels
     */
    private static function label(array $labels, string $name, int $length = self::LABEL_LENGTH): ?string
    {
        $value = $labels[$name] ?? null;

        return is_string($value) && $value !== '' && mb_strlen($value) <= $length ? $value : null;
    }
}
