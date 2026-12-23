<?php

namespace App\Support\Clients;

use App\Enums\StandbySetting;
use Carbon\CarbonImmutable;

/**
 * The standby copy chosen for a client's production: the variable
 * STANDBY_SETTING of its environment production, read by deploy.yml.
 */
final readonly class ClientStandbySettings
{
    public const string ENVIRONMENT = 'production';

    public const string VARIABLE = 'STANDBY_SETTING';

    public function __construct(
        /** As written in GitHub, known or not; null: absent or empty. */
        public ?string $value = null,
        public ?CarbonImmutable $updatedAt = null,
        /** False: the repository has no environment production yet. */
        public bool $environmentExists = true,
    ) {}

    /**
     * Null for a value deploy.yml would refuse.
     */
    public function setting(): ?StandbySetting
    {
        return $this->value === null ? StandbySetting::Default : StandbySetting::tryFrom($this->value);
    }

    /**
     * @return array{value: string, label: string, known: bool, updated_at: string|null, environment_exists: bool}
     */
    public function toArray(): array
    {
        $setting = $this->setting();

        return [
            'value' => $setting->value ?? (string) $this->value,
            'label' => $setting?->label() ?? (string) $this->value,
            'known' => $setting !== null,
            'updated_at' => $this->updatedAt?->toIso8601String(),
            'environment_exists' => $this->environmentExists,
        ];
    }
}
