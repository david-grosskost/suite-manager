<?php

namespace App\Actions\Demos;

use App\Exceptions\LogoNotPublished;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Keeps a client's logo where the workflow can download it: a public address
 * of the suite-manager. The file name is random and does not name the client.
 */
final class PublishLogo
{
    /**
     * @return string the logo's https address
     *
     * @throws LogoNotPublished
     */
    public function handle(UploadedFile $logo): string
    {
        // The extension comes from the content, never from the name given.
        $path = Storage::disk('public')->putFileAs('logos', $logo, Str::uuid()->toString().'.'.$logo->extension());

        if ($path === false) {
            throw new LogoNotPublished('The logo could not be written to the public disk.');
        }

        return Storage::disk('public')->url($path);
    }
}
