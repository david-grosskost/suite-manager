<?php

namespace App\Http\Integrations\Grafana\Requests;

use Saloon\Enums\Method;
use Saloon\Http\Request;

/**
 * The alerts under way, as Grafana's own Alertmanager lists them.
 */
final class ListActiveAlerts extends Request
{
    protected Method $method = Method::GET;

    public function resolveEndpoint(): string
    {
        return '/api/alertmanager/grafana/api/v2/alerts';
    }

    /**
     * @return array<string, string>
     */
    protected function defaultQuery(): array
    {
        return ['active' => 'true'];
    }
}
