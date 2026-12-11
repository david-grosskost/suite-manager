<?php

namespace App\Http\Integrations\GitHub\Data;

/**
 * A repository of the platform, such as david-grosskost/suitecrm-core.
 */
final readonly class Repository
{
    public function __construct(
        public string $owner,
        public string $name,
    ) {}

    /**
     * A repository of the platform's owner (services.github.owner).
     */
    public static function ofPlatform(string $name): self
    {
        return new self(config()->string('services.github.owner'), $name);
    }

    public function path(): string
    {
        return "/repos/{$this->owner}/{$this->name}";
    }
}
