<?php

namespace App\Support\GitHub;

use App\Enums\SettingChange;

/**
 * What the synchronisation of the GitHub settings did in one repository, or
 * why it failed there. Never holds a secret value.
 */
final readonly class RepositorySyncResult
{
    public function __construct(
        public string $repository,
        public bool $dryRun,
        public ?SettingChange $variable = null,
        public ?SettingChange $secret = null,
        public ?string $error = null,
        /** The public key of the phpMyAdmin links (SUITE_MANAGER_PUBLIC_KEY). */
        public ?SettingChange $signOnKey = null,
        /** The pair was not generated yet: nothing to publish. */
        public bool $signOnKeyMissing = false,
    ) {}

    /**
     * What happened to the phpMyAdmin public key, ready to show.
     */
    public function signOnKeyLabel(): ?string
    {
        if ($this->signOnKeyMissing) {
            return __('repositories.state.signon_key_missing');
        }

        return $this->signOnKey?->label($this->dryRun);
    }

    public function failed(): bool
    {
        return $this->error !== null;
    }

    /**
     * @return array{repository: string, dry_run: bool, variable: string|null, secret: string|null, error: string|null, signon_key: string|null, signon_key_missing: bool}
     */
    public function toArray(): array
    {
        return [
            'repository' => $this->repository,
            'dry_run' => $this->dryRun,
            'variable' => $this->variable?->value,
            'secret' => $this->secret?->value,
            'error' => $this->error,
            'signon_key' => $this->signOnKey?->value,
            'signon_key_missing' => $this->signOnKeyMissing,
        ];
    }

    /**
     * @param  array<array-key, mixed>  $data  as toArray() wrote it
     */
    public static function fromArray(array $data): self
    {
        $string = fn (string $key): ?string => isset($data[$key]) && is_string($data[$key]) ? $data[$key] : null;
        $change = fn (string $key): ?SettingChange => SettingChange::tryFrom($string($key) ?? '');

        return new self(
            repository: $string('repository') ?? '',
            dryRun: ($data['dry_run'] ?? false) === true,
            variable: $change('variable'),
            secret: $change('secret'),
            error: $string('error'),
            signOnKey: $change('signon_key'),
            signOnKeyMissing: ($data['signon_key_missing'] ?? false) === true,
        );
    }
}
