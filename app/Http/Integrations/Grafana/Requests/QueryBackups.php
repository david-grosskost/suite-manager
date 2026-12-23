<?php

namespace App\Http\Integrations\Grafana\Requests;

use Saloon\Enums\Method;
use Saloon\Http\Request;

/**
 * The backups and the standby copies still kept, the last attempts, the
 * interval of the copies and the repositories, in one PromQL query: the
 * measures server_backup_* and server_standby_* of the server repository
 * (docs/surveillance.md, « Les sauvegardes »).
 */
final class QueryBackups extends Request
{
    public const string QUERY = '{__name__=~"server_(backup|standby)_.+"}';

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
