<?php

namespace App\Actions\Clients\Scan;

use App\Enums\ClientScanFailure;
use App\Exceptions\ClientScanUnreadable;
use App\Http\Integrations\GitHub\Data\Artifact;
use App\Http\Integrations\GitHub\GitHubConnector;
use App\Http\Integrations\GitHub\Requests\DownloadArtifact;
use App\Http\Integrations\GitHub\Requests\GetArtifactLocation;
use App\Http\Integrations\GitHub\Requests\ListRunArtifacts;
use App\Models\ClientScan;
use App\Support\Clients\ScanReport;
use Psr\Http\Message\StreamInterface;
use Saloon\Exceptions\Request\ClientException;
use Saloon\Exceptions\Request\Statuses\NotFoundException;
use ZipArchive;

/**
 * Reads the report a scan's run left (artifact scan-report, a zip with
 * scan-report.json). It comes from outside: its size is limited, zipped and
 * not, only that file is read, in memory, and it must be about the client
 * and version asked for. GitHub failing to answer throws as is, to be tried
 * again.
 */
final class ReadScanReport
{
    public const string ARTIFACT = 'scan-report';

    /** A real report is under 1 KB; a thousand vulnerabilities fit. */
    public const int MAX_BYTES = 1024 * 1024;

    private const string FILE = 'scan-report.json';

    public function __construct(private readonly GitHubConnector $github) {}

    /**
     * @throws ClientScanUnreadable
     */
    public function handle(ClientScan $scan): ScanReport
    {
        $report = ScanReport::fromJson($this->unzip($this->download($scan)));
        $repository = $scan->gitHubRepository();

        if ($report === null || ! $report->isAbout("{$repository->owner}/{$repository->name}", $scan->version)) {
            throw new ClientScanUnreadable(ClientScanFailure::Invalid);
        }

        if ($report->isBroken()) {
            throw new ClientScanUnreadable(ClientScanFailure::Broken);
        }

        return $report;
    }

    /**
     * The zip, never longer than MAX_BYTES.
     */
    private function download(ClientScan $scan): string
    {
        try {
            $artifact = $this->artifact($scan);
            $location = $this->github->send(new GetArtifactLocation($scan->gitHubRepository(), $artifact->id))->dto();
        } catch (NotFoundException) {
            throw new ClientScanUnreadable(ClientScanFailure::Missing);
        } catch (ClientException $exception) {
            // 410 Gone: expired. Anything else (rate limit…) is tried again.
            throw $exception->getStatus() === 410 ? new ClientScanUnreadable(ClientScanFailure::Missing) : $exception;
        }

        if (! is_string($location)) {
            throw new ClientScanUnreadable(ClientScanFailure::Missing);
        }

        return $this->read((new DownloadArtifact($location))->send()->stream());
    }

    private function artifact(ClientScan $scan): Artifact
    {
        /** @var list<Artifact> $artifacts */
        $artifacts = $this->github->send(new ListRunArtifacts($scan->gitHubRepository(), (int) $scan->run_id, self::ARTIFACT))->dto();

        foreach ($artifacts as $artifact) {
            if ($artifact->name === self::ARTIFACT && ! $artifact->expired) {
                if ($artifact->size > self::MAX_BYTES) {
                    throw new ClientScanUnreadable(ClientScanFailure::Invalid);
                }

                return $artifact;
            }
        }

        throw new ClientScanUnreadable(ClientScanFailure::Missing);
    }

    /**
     * The size announced is not trusted: the reading stops past the limit.
     */
    private function read(StreamInterface $stream): string
    {
        $contents = '';

        while (! $stream->eof()) {
            $contents .= $stream->read(64 * 1024);

            if (strlen($contents) > self::MAX_BYTES) {
                throw new ClientScanUnreadable(ClientScanFailure::Invalid);
            }
        }

        return $contents;
    }

    /**
     * scan-report.json out of the zip, in memory. ZipArchive only opens a
     * file: the zip itself goes in a temporary one, gone at the end.
     */
    private function unzip(string $contents): string
    {
        $file = tmpfile();
        $zip = new ZipArchive;

        if ($file === false || fwrite($file, $contents) !== strlen($contents) || $zip->open(stream_get_meta_data($file)['uri'] ?? '', ZipArchive::RDONLY) !== true) {
            throw new ClientScanUnreadable(ClientScanFailure::Invalid);
        }

        try {
            $size = $zip->statName(self::FILE)['size'] ?? null;
            // One byte more than allowed: the size written in the zip may lie.
            $json = is_int($size) && $size <= self::MAX_BYTES ? $zip->getFromName(self::FILE, self::MAX_BYTES + 1) : false;
        } finally {
            $zip->close();
            fclose($file);
        }

        if ($json === false || strlen($json) > self::MAX_BYTES) {
            throw new ClientScanUnreadable(ClientScanFailure::Invalid);
        }

        return $json;
    }
}
