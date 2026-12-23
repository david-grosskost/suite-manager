<?php

namespace App\Support\Clients;

use App\Enums\ClientScanStatus;
use App\Models\ClientScan;

/**
 * What the list says of a client's security: where its latest scan stands,
 * and its last valid result, which a scan that fails does not erase.
 */
final readonly class ClientSecurity
{
    public function __construct(
        public ?ClientScan $latest = null,
        public ?ClientScan $lastResult = null,
    ) {}

    /**
     * never, or the status of the latest scan.
     */
    public function state(): string
    {
        return $this->latest->status->value ?? 'never';
    }

    public function label(): string
    {
        return $this->latest?->status === ClientScanStatus::Critical
            ? self::count($this->latest)
            : __("clients.scans.light.{$this->state()}");
    }

    /**
     * The last valid result, when the latest scan gives none (yet).
     */
    public function formerResult(): ?string
    {
        if ($this->lastResult === null || $this->lastResult->is($this->latest)) {
            return null;
        }

        return __('clients.scans.light.former', [
            'result' => $this->lastResult->status === ClientScanStatus::Critical ? self::count($this->lastResult) : __('clients.scans.light.clean'),
            'date' => $this->lastResult->created_at->format('d/m/Y'),
        ]);
    }

    private static function count(ClientScan $scan): string
    {
        return trans_choice('clients.scans.light.critical', (int) $scan->critical_count, ['count' => (int) $scan->critical_count]);
    }
}
