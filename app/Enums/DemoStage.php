<?php

namespace App\Enums;

/**
 * The stages of a demo's creation: the jobs of create-demo.yml, by their names.
 */
enum DemoStage: string
{
    case Deploy = 'deploy';
    case Configure = 'configure';
    case Seed = 'seed';
}
