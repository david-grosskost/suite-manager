<?php

namespace App\Support\GitHub;

/**
 * One dependency a Dependabot pull request moves, from one version to another.
 */
final readonly class DependencyUpdate
{
    private const string VERSION = '/^v?(\d+)\.(\d+)\.(\d+)$/';

    public function __construct(
        public string $package,
        public string $from,
        public string $to,
    ) {}

    /**
     * Only the last number goes up: 0.3.3 -> 0.3.4, not 0.3.4 -> 0.4.0. A
     * version that is not plain major.minor.patch (pre-release…) is refused.
     */
    public function isPatch(): bool
    {
        if (preg_match(self::VERSION, $this->from, $from) !== 1 || preg_match(self::VERSION, $this->to, $to) !== 1) {
            return false;
        }

        return $from[1] === $to[1]
            && $from[2] === $to[2]
            && (int) $to[3] > (int) $from[3];
    }

    /**
     * The repository or Composer package: vendor/name, without the path of a
     * workflow (david-grosskost/suitecrm-devkit/.github/workflows/checks.yml).
     */
    public function packageName(): string
    {
        return implode('/', array_slice(explode('/', $this->package), 0, 2));
    }

    public function describe(): string
    {
        return "{$this->package} {$this->from} → {$this->to}";
    }
}
