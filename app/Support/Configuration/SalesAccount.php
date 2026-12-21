<?php

namespace App\Support\Configuration;

/**
 * The salesperson's account created in every new demo, as set in GitHub
 * (repository of the demos): names and address in variables, the password
 * hash in a secret. demo-configure.yml of the devkit reads them. The password
 * itself is nowhere, and GitHub never gives the secret back: only whether it
 * is set.
 */
final readonly class SalesAccount
{
    public const string FIRST_NAME = 'SALES_FIRST_NAME';

    public const string LAST_NAME = 'SALES_LAST_NAME';

    public const string EMAIL = 'SALES_EMAIL';

    public const string PASSWORD_HASH = 'SALES_PASSWORD_HASH';

    public function __construct(
        public ?string $firstName = null,
        public ?string $lastName = null,
        public ?string $email = null,
        public bool $passwordSet = false,
    ) {}

    /**
     * The variables, by name, in the order they are written.
     *
     * @return array<string, string|null>
     */
    public function variables(): array
    {
        return [
            self::FIRST_NAME => $this->firstName,
            self::LAST_NAME => $this->lastName,
            self::EMAIL => $this->email,
        ];
    }

    /**
     * @return array{first_name: string|null, last_name: string|null, email: string|null, password_set: bool}
     */
    public function toArray(): array
    {
        return [
            'first_name' => $this->firstName,
            'last_name' => $this->lastName,
            'email' => $this->email,
            'password_set' => $this->passwordSet,
        ];
    }
}
