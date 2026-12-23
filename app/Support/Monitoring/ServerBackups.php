<?php

namespace App\Support\Monitoring;

use App\Models\BackupAttempt;
use App\Models\BackupRepository;
use Illuminate\Support\Collection;

/**
 * What the « Sauvegardes » tab of a server shows.
 */
final readonly class ServerBackups
{
    /**
     * @param  Collection<int, BackupRepository>  $standbyRepositories  its copies, on other servers
     * @param  list<array{name: string|null, backups: ClientBackups}>  $productions  name: null for one the suite-manager does not know
     */
    public function __construct(
        public BackupBoard $board,
        public ?BackupRepository $repository,
        public ?BackupAttempt $lastRun,
        public Collection $standbyRepositories,
        public array $productions,
    ) {}
}
