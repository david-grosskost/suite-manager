<?php

namespace App\Support\Clients;

use Carbon\CarbonImmutable;

/**
 * The server a client's production sends its e-mails through: the variables
 * SMTP_* of its environment production, read by deploy.yml. The password is a
 * secret: only when it was written is known.
 */
final readonly class ClientMailSettings
{
    public const string ENVIRONMENT = 'production';

    public function __construct(
        public ?string $host = null,
        public int $port = 587,
        public string $security = 'tls',
        public ?string $user = null,
        public ?string $fromAddress = null,
        public ?string $fromName = null,
        public ?CarbonImmutable $passwordSetAt = null,
    ) {}

    /**
     * @return array{host: string|null, port: int, security: string, user: string|null, from_address: string|null, from_name: string|null, password_set_at: string|null}
     */
    public function toArray(): array
    {
        return [
            'host' => $this->host,
            'port' => $this->port,
            'security' => $this->security,
            'user' => $this->user,
            'from_address' => $this->fromAddress,
            'from_name' => $this->fromName,
            'password_set_at' => $this->passwordSetAt?->toIso8601String(),
        ];
    }
}
