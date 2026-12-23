<?php

namespace App\Support\Monitoring;

/**
 * The settings of the monitoring (.env, config/services.php): Grafana's
 * address and read-only token, and the secret of its calls. All optional:
 * without them, the page says so and nothing else changes.
 */
final class MonitoringSettings
{
    /**
     * Whether Grafana can be read: its address and its token are given.
     */
    public function isConfigured(): bool
    {
        return $this->url() !== null && $this->token() !== null;
    }

    /**
     * Grafana's public address, without a slash at the end.
     */
    public function url(): ?string
    {
        $url = self::text('url');

        return $url !== null && preg_match('#^https?://#', $url) === 1 ? rtrim($url, '/') : null;
    }

    public function token(): ?string
    {
        return self::text('token');
    }

    /**
     * What Grafana sends to prove its calls are its own.
     */
    public function webhookSecret(): ?string
    {
        return self::text('webhook_secret');
    }

    private static function text(string $key): ?string
    {
        $value = config("services.grafana.{$key}");

        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }
}
