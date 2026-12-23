<?php

namespace App\Http\Integrations\Grafana;

use App\Support\Monitoring\MonitoringSettings;
use Saloon\Contracts\Authenticator;
use Saloon\Http\Auth\TokenAuthenticator;
use Saloon\Http\Connector;
use Saloon\Traits\Plugins\AcceptsJson;
use Saloon\Traits\Plugins\AlwaysThrowOnErrors;
use Saloon\Traits\Plugins\HasTimeout;

/**
 * Grafana's API, at its public address, with a token that only reads. Any
 * error status throws a Saloon RequestException.
 */
final class GrafanaConnector extends Connector
{
    use AcceptsJson;
    use AlwaysThrowOnErrors;
    use HasTimeout;

    protected int $connectTimeout = 5;

    protected int $requestTimeout = 10;

    public function __construct(private readonly MonitoringSettings $settings) {}

    public function resolveBaseUrl(): string
    {
        return (string) $this->settings->url();
    }

    protected function defaultAuth(): Authenticator
    {
        return new TokenAuthenticator((string) $this->settings->token());
    }

    /**
     * A redirect is an error: the token goes to Grafana only.
     *
     * @return array<string, mixed>
     */
    protected function defaultConfig(): array
    {
        return ['allow_redirects' => false];
    }
}
