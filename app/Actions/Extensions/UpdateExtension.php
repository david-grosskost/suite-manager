<?php

namespace App\Actions\Extensions;

use App\Models\Extension;

/**
 * What is set in the Extensions page: « par défaut » and « active », never
 * changed by the synchronisation.
 */
final class UpdateExtension
{
    /**
     * @param  array{is_default?: bool, active?: bool}  $changes  only what changes
     */
    public function handle(Extension $extension, array $changes): Extension
    {
        $extension->fill($changes)->save();

        return $extension;
    }
}
