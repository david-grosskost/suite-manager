<?php

namespace App\Actions\Demos;

use App\Exceptions\LogoNotPublished;
use App\Http\Integrations\GitHub\Data\Repository;
use App\Http\Integrations\GitHub\GitHubConnector;
use App\Http\Integrations\GitHub\Requests\CreateFile;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use RuntimeException;
use Saloon\Exceptions\SaloonException;

/**
 * Publishes a client's logo where the workflow can download it. The repository
 * is public: neither the file name nor the commit names the client.
 */
final class PublishLogo
{
    public function __construct(private readonly GitHubConnector $github) {}

    /**
     * @return string the logo's https address
     *
     * @throws LogoNotPublished
     */
    public function handle(UploadedFile $logo): string
    {
        $repository = Repository::ofPlatform(config()->string('demos.assets_repository'));
        // The extension comes from the content, never from the name given.
        $path = 'logos/'.Str::uuid()->toString().'.'.$logo->extension();

        try {
            /** @var string $url */
            $url = $this->github->send(new CreateFile($repository, $path, $logo->getContent(), 'Add a logo'))->dto();
        } catch (SaloonException|RuntimeException $exception) {
            throw new LogoNotPublished('The logo could not be published.', previous: $exception);
        }

        return $url;
    }
}
