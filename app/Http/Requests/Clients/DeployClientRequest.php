<?php

namespace App\Http\Requests\Clients;

use App\Actions\Clients\FindClient;
use App\Actions\Clients\ListClientReleases;
use App\Http\Integrations\GitHub\Data\Release;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Validator;

/**
 * Deploy a version: one of the client's published releases (its tag), to
 * production or staging.
 */
final class DeployClientRequest extends ClientActionRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'tag' => ['required', 'string', 'max:100'],
            'environment' => ['required', 'in:production,staging'],
        ];
    }

    public function environment(): string
    {
        return $this->string('environment')->toString();
    }

    public function tag(): string
    {
        return $this->string('tag')->toString();
    }

    /**
     * Get the "after" validation callables for the request: only a released tag.
     *
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                $client = app(FindClient::class)->handle($this->slug());
                $tags = $client === null ? [] : array_map(
                    fn (Release $release): string => $release->tag,
                    app(ListClientReleases::class)->handle($client),
                );

                if (! in_array($this->tag(), $tags, true)) {
                    $validator->errors()->add('tag', __('clients.errors.unknown_tag', ['tag' => $this->tag()]));
                }
            },
            ...parent::after(),
        ];
    }
}
