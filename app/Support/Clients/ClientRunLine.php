<?php

namespace App\Support\Clients;

use App\Enums\ClientAction;
use App\Http\Integrations\GitHub\Data\RepositoryRun;
use App\Models\ClientRun;

/**
 * A line of a client's latest actions: the run in GitHub, and its launch from
 * the suite-manager when it was launched here (who, which environment).
 */
final readonly class ClientRunLine
{
    public function __construct(
        public ClientAction $action,
        public RepositoryRun $run,
        public ?ClientRun $launch,
    ) {}
}
