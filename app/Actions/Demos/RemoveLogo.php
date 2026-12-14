<?php

namespace App\Actions\Demos;

use App\Models\Demo;
use Illuminate\Support\Facades\Storage;

/**
 * Deletes the logo published for a demo that no longer exists.
 */
final class RemoveLogo
{
    public function handle(Demo $demo): void
    {
        if ($demo->logo_url !== null) {
            Storage::disk('public')->delete('logos/'.basename($demo->logo_url));
        }
    }
}
