<?php

namespace App\Http\Resources;

use App\Models\ClientScan;
use App\Support\Clients\ClientScanHistory;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The « Sécurité » tab of a client's page. Titles, packages and versions come
 * from outside: the page shows them as text only.
 *
 * @property ClientScanHistory $resource
 */
final class ClientSecurityResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array{
     *     scanning: bool,
     *     refusal: string|null,
     *     failure: array{at: string, reason: string}|null,
     *     result: array{
     *         version: string,
     *         scanned_at: string|null,
     *         outdated: bool,
     *         old: bool,
     *         os: array{critical: int, high: int},
     *         libraries: array{critical: int, high: int},
     *         critical: list<array{id: string, url: string|null, package: string, installed: string, fixed: string, title: string}>,
     *     }|null,
     *     history: list<array{id: int, version: string, status: string, status_label: string, reason: string|null, launched_by: string|null, created_at: string, html_url: string|null}>,
     * }
     */
    public function toArray(Request $request): array
    {
        $history = $this->resource;
        $failure = $history->failure();
        $result = $history->result();

        return [
            'scanning' => $history->isScanning(),
            'refusal' => $history->refusal,
            'failure' => $failure === null ? null : [
                'at' => $failure->created_at->toIso8601String(),
                'reason' => $failure->failure?->label() ?? __('clients.scans.lost'),
            ],
            'result' => $result?->report === null ? null : [
                'version' => $result->version,
                'scanned_at' => $result->report['scanned_at'],
                'outdated' => $history->isOutdated($result),
                'old' => $history->isOld($result),
                'os' => $result->report['os'],
                'libraries' => $result->report['libraries'],
                'critical' => array_map(fn (array $flaw): array => [...$flaw, 'url' => self::url($flaw['id'])], $result->report['critical']),
            ],
            'history' => array_values($history->scans->map(fn (ClientScan $scan): array => [
                'id' => $scan->id,
                'version' => $scan->version,
                'status' => $scan->status->value,
                'status_label' => $scan->status->label(),
                'reason' => $scan->failure?->label(),
                'launched_by' => $scan->launcher?->name,
                'created_at' => $scan->created_at->toIso8601String(),
                'html_url' => $scan->run_url,
            ])->all()),
        ];
    }

    /**
     * Aqua's page on a CVE; null for another identifier (DSA…, GHSA…).
     */
    private static function url(string $id): ?string
    {
        return preg_match('/^CVE-\d{4}-\d{1,19}$/D', $id) === 1 ? 'https://avd.aquasec.com/nvd/'.strtolower($id) : null;
    }
}
