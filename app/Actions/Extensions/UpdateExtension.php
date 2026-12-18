<?php

namespace App\Actions\Extensions;

use App\Models\Extension;

/**
 * What is set in the Extensions page: the name (then kept by the
 * synchronisation), « par défaut » and « active ».
 */
final class UpdateExtension
{
    /**
     * @param  array{name?: string, is_default?: bool, active?: bool}  $changes  only what changes
     */
    public function handle(Extension $extension, array $changes): Extension
    {
        if (array_key_exists('name', $changes) && $changes['name'] !== $extension->name) {
            $extension->name_customized = true;
        }

        $extension->fill($changes)->save();

        return $extension;
    }
}
