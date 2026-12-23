<?php

namespace App\Support\Monitoring;

use App\Enums\AlertSeverity;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;
use Throwable;

/**
 * An alert as Grafana tells it, in its API or in one of its calls: cleaned
 * (plain text, cut to a reasonable length), or null when it is not one.
 */
final readonly class AlertReport
{
    public const int TEXT_LENGTH = 1000;

    private const int LABEL_LENGTH = 255;

    public function __construct(
        public string $fingerprint,
        public string $name,
        public AlertSeverity $severity,
        public ?string $server,
        public ?string $client,
        public ?string $environment,
        public ?string $site,
        public string $summary,
        public ?string $description,
        public CarbonImmutable $startedAt,
        /** When it ended, null while it goes on. */
        public ?CarbonImmutable $endedAt = null,
    ) {}

    /**
     * @param  array<mixed>  $alert  fingerprint, labels, annotations, startsAt, and in a call status and endsAt
     */
    public static function fromGrafana(array $alert): ?self
    {
        $labels = is_array($alert['labels'] ?? null) ? $alert['labels'] : [];
        $annotations = is_array($alert['annotations'] ?? null) ? $alert['annotations'] : [];

        $fingerprint = $alert['fingerprint'] ?? null;
        $name = self::text($labels, 'alertname', self::LABEL_LENGTH);
        $severity = AlertSeverity::tryFrom((string) self::text($labels, 'severity', self::LABEL_LENGTH));
        $startedAt = self::date($alert['startsAt'] ?? null);

        if (! is_string($fingerprint) || preg_match('/^[0-9a-f]{1,64}$/', $fingerprint) !== 1 || $name === null || $severity === null || $startedAt === null) {
            return null;
        }

        return new self(
            fingerprint: $fingerprint,
            name: $name,
            severity: $severity,
            server: self::text($labels, 'server', self::LABEL_LENGTH),
            client: self::text($labels, 'client', self::LABEL_LENGTH),
            environment: self::text($labels, 'environment', 20),
            site: self::text($labels, 'site', self::LABEL_LENGTH),
            summary: self::text($annotations, 'summary', self::TEXT_LENGTH) ?? $name,
            description: self::text($annotations, 'description', self::TEXT_LENGTH),
            startedAt: $startedAt,
            endedAt: ($alert['status'] ?? null) === 'resolved' ? (self::date($alert['endsAt'] ?? null) ?? CarbonImmutable::now()) : null,
        );
    }

    /**
     * @param  array<mixed>  $values
     */
    private static function text(array $values, string $key, int $length): ?string
    {
        $value = $values[$key] ?? null;

        if (! is_string($value)) {
            return null;
        }

        // Line breaks and other control characters have no place here.
        $value = trim((string) preg_replace('/[\p{C}\s]+/u', ' ', $value));

        return $value === '' ? null : Str::limit($value, $length - 1, '…');
    }

    /**
     * To the second, in the application's time zone: what the database keeps.
     */
    private static function date(mixed $value): ?CarbonImmutable
    {
        if (! is_string($value) || preg_match('/^\d{4}-\d{2}-\d{2}T/', $value) !== 1) {
            return null;
        }

        try {
            return CarbonImmutable::parse($value)->setTimezone(config()->string('app.timezone'))->startOfSecond();
        } catch (Throwable) {
            return null;
        }
    }
}
