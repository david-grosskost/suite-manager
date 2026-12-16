<?php

namespace App\Http\Integrations\GitHub\Data;

use Carbon\CarbonImmutable;

/**
 * A token GitHub gave to the App's installation, valid until expiresAt.
 */
final readonly class InstallationToken
{
    public function __construct(
        #[\SensitiveParameter] public string $token,
        public CarbonImmutable $expiresAt,
    ) {}
}
