<?php

namespace App\Support\Clients;

use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Fluent;
use Illuminate\Support\Str;

/**
 * What a scan found in an image (scan-report.json of the devkit's scan.yml):
 * counts of the vulnerabilities that have a fix, and the critical ones of the
 * system. Written outside the suite-manager: checked, never trusted.
 */
final readonly class ScanReport
{
    /**
     * Longest title kept: the page shows one line or two.
     */
    private const int TITLE_LENGTH = 300;

    /**
     * @param  array{critical: int, high: int}  $os
     * @param  array{critical: int, high: int}  $libraries
     * @param  list<array{id: string, package: string, installed: string, fixed: string, title: string}>  $critical
     */
    private function __construct(
        public string $repository,
        public string $version,
        public string $scannedAt,
        public string $status,
        public array $os,
        public array $libraries,
        public array $critical,
    ) {}

    /**
     * Null when it is not a report.
     */
    public static function fromJson(string $json): ?self
    {
        $data = json_decode($json, true, 16);

        if (! is_array($data)) {
            return null;
        }

        $count = ['required', 'integer', 'min:0', 'max:1000000'];
        $text = ['required', 'string', 'max:255'];

        $isValid = Validator::make($data, [
            'repository' => $text,
            'version' => $text,
            'scanned_at' => ['required', 'date_format:Y-m-d\TH:i:s\Z'],
            'status' => ['required', 'in:ok,critical'],
            'os' => ['required', 'array'],
            'os.critical' => $count,
            'os.high' => $count,
            'libraries' => ['required', 'array'],
            'libraries.critical' => $count,
            'libraries.high' => $count,
            'critical_fixable' => ['present', 'list', 'max:1000'],
            'critical_fixable.*' => ['array'],
            'critical_fixable.*.id' => $text,
            'critical_fixable.*.package' => $text,
            'critical_fixable.*.installed' => $text,
            'critical_fixable.*.fixed' => $text,
            'critical_fixable.*.title' => ['nullable', 'string'],
        ])->passes();

        if (! $isValid) {
            return null;
        }

        $report = new Fluent($data);

        return new self(
            repository: $report->string('repository')->toString(),
            version: $report->string('version')->toString(),
            scannedAt: $report->string('scanned_at')->toString(),
            status: $report->string('status')->toString(),
            os: ['critical' => $report->integer('os.critical'), 'high' => $report->integer('os.high')],
            libraries: ['critical' => $report->integer('libraries.critical'), 'high' => $report->integer('libraries.high')],
            critical: array_values(array_map(function (mixed $item): array {
                $flaw = new Fluent(is_array($item) ? $item : []);

                return [
                    'id' => $flaw->string('id')->toString(),
                    'package' => $flaw->string('package')->toString(),
                    'installed' => $flaw->string('installed')->toString(),
                    'fixed' => $flaw->string('fixed')->toString(),
                    'title' => Str::limit($flaw->string('title')->toString(), self::TITLE_LENGTH),
                ];
            }, $report->array('critical_fixable'))),
        );
    }

    /**
     * Whether it is about this image: vX.Y.Z and X.Y.Z are the same version.
     */
    public function isAbout(string $repository, string $version): bool
    {
        return strcasecmp($this->repository, $repository) === 0 && ltrim($this->version, 'v') === ltrim($version, 'v');
    }

    /**
     * « critical » with no vulnerability listed: scan.yml says so whenever
     * the scanner fails, whatever the reason. Nothing is known of the image.
     */
    public function isBroken(): bool
    {
        return $this->status === 'critical' && $this->critical === [];
    }

    /**
     * What is kept of it.
     *
     * @return array{scanned_at: string, os: array{critical: int, high: int}, libraries: array{critical: int, high: int}, critical: list<array{id: string, package: string, installed: string, fixed: string, title: string}>}
     */
    public function toArray(): array
    {
        return ['scanned_at' => $this->scannedAt, 'os' => $this->os, 'libraries' => $this->libraries, 'critical' => $this->critical];
    }
}
