<?php

namespace App\Actions\Demos;

use App\Enums\DemoStatus;
use App\Exceptions\LogoNotPublished;
use App\Models\Demo;
use App\Models\Extension;
use App\Models\User;
use Illuminate\Http\UploadedFile;

/**
 * Records a demo for a prospect, with the chosen extensions and those they
 * need. It is then launched by LaunchDemo.
 */
final class CreateDemo
{
    public function __construct(private readonly PublishLogo $publishLogo) {}

    /**
     * @param  array{client_name: string, server_id: int, prospect_first_name: string, prospect_last_name: string, prospect_email: string, extensions: list<string>, demo_data: bool}  $details
     * @param  UploadedFile|null  $logo  without it, the demo keeps SuiteCRM's logo
     *
     * @throws LogoNotPublished nothing is recorded then
     */
    public function handle(User $creator, array $details, ?UploadedFile $logo): Demo
    {
        $extensions = $details['extensions'];
        unset($details['extensions']);

        $demo = Demo::query()->create([
            ...$details,
            'slug' => Demo::slugFor($details['client_name']),
            'user_id' => $creator->id,
            'logo_url' => $logo === null ? null : $this->publishLogo->handle($logo),
            'status' => DemoStatus::Creating,
        ]);

        $demo->setExtensions(Extension::withRequirements($extensions));

        return $demo;
    }
}
