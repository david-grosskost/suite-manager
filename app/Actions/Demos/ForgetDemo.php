<?php

namespace App\Actions\Demos;

use App\Models\Demo;

/**
 * Takes a missing demo off the list, without any workflow: it was already
 * deleted elsewhere. Its logo, published here, goes with it.
 */
final class ForgetDemo
{
    public function __construct(private readonly RemoveLogo $removeLogo) {}

    public function handle(Demo $demo): void
    {
        $demo->delete();
        $this->removeLogo->handle($demo);
    }
}
