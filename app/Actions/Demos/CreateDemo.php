<?php

namespace App\Actions\Demos;

use App\Enums\DemoExtension;
use App\Enums\DemoStatus;
use App\Exceptions\LogoNotPublished;
use App\Models\Demo;
use App\Models\User;
use Illuminate\Http\UploadedFile;

/**
 * Records a demo for a prospect. It is then launched by LaunchDemo.
 */
final class CreateDemo
{
    public function __construct(private readonly PublishLogo $publishLogo) {}

    /**
     * @param  array{client_name: string, server_id: int, prospect_first_name: string|null, prospect_last_name: string, prospect_email: string, extensions: list<DemoExtension>, demo_data: bool}  $details
     * @param  UploadedFile|null  $logo  without it, the demo keeps SuiteCRM's logo
     *
     * @throws LogoNotPublished nothing is recorded then
     */
    public function handle(User $creator, array $details, ?UploadedFile $logo): Demo
    {
        return Demo::query()->create([
            ...$details,
            'extensions' => DemoExtension::withRequirements($details['extensions']),
            'slug' => Demo::slugFor($details['client_name']),
            'user_id' => $creator->id,
            'logo_url' => $logo === null ? null : $this->publishLogo->handle($logo),
            'status' => DemoStatus::Creating,
        ]);
    }
}
