<?php

namespace App\Http\Integrations\Grafana\Requests;

use Saloon\Enums\Method;
use Saloon\Http\Request;

/**
 * Every current measure of the servers and the sites, in one PromQL query:
 * the recording rules monitoring:server_* and monitoring:site_* of the server
 * repository (monitoring/prometheus/rules.yml).
 */
final class QueryMeasures extends Request
{
    public const string QUERY = '{__name__=~"monitoring:(server|site)_.+"}';

    protected Method $method = Method::GET;

    public function resolveEndpoint(): string
    {
        return '/api/datasources/proxy/uid/prometheus/api/v1/query';
    }

    /**
     * @return array<string, string>
     */
    protected function defaultQuery(): array
    {
        return ['query' => self::QUERY];
    }
}
