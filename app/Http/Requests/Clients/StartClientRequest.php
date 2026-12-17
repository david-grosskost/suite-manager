<?php

namespace App\Http\Requests\Clients;

use App\Actions\Clients\Creation\CreateClientRepository;
use App\Http\Integrations\GitHub\Data\Repository;
use App\Models\Client;
use App\Models\Demo;
use App\Models\Server;
use App\Support\GitHub\GitHubFailure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;
use Throwable;

/**
 * « Passer en prod » from a ready demo: the client's name (its slug gives the
 * repository suitecrm-client-<slug>), the server of its production (one that
 * hosts productions and answers) and of its staging. Refused when the
 * repository already exists, unless it is this client's, still in creation:
 * it is then taken up again.
 */
final class StartClientRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $active = fn (string $role) => Rule::exists('servers', 'id')->whereNull('retired_at')->where($role, true);

        return [
            'name' => ['required', 'string', 'max:60'],
            'production_server_id' => ['required', 'integer', $active('hosts_production')],
            'staging_server_id' => ['required', 'integer', $active('hosts_staging')],
        ];
    }

    public function slug(): string
    {
        return Demo::slugFor($this->string('name')->toString());
    }

    public function productionServer(): Server
    {
        return Server::query()->findOrFail($this->integer('production_server_id'));
    }

    public function stagingServer(): Server
    {
        return Server::query()->findOrFail($this->integer('staging_server_id'));
    }

    /**
     * Get the "after" validation callables for the request.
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

                $slug = $this->slug();

                if (preg_match('/^[a-z0-9]+(-[a-z0-9]+)*$/', $slug) !== 1 || strlen($slug) > Demo::MAX_SLUG_LENGTH) {
                    $validator->errors()->add('name', __('clients.creation.errors.name', ['max' => Demo::MAX_SLUG_LENGTH]));

                    return;
                }

                if ($this->productionServer()->isUnreachable()) {
                    $validator->errors()->add('production_server_id', __('clients.creation.errors.unreachable'));

                    return;
                }

                $this->checkRepository($validator, $slug);
            },
        ];
    }

    /**
     * Free, or the repository of this client still in creation.
     */
    private function checkRepository(Validator $validator, string $slug): void
    {
        $existing = Client::query()->where('slug', $slug)->first();

        if ($existing !== null) {
            if (! $existing->isInCreation()) {
                $validator->errors()->add('name', __('clients.creation.errors.exists', ['repository' => $existing->repository]));
            }

            return;
        }

        $repository = Client::repositoryFor($slug);

        try {
            $exists = app(CreateClientRepository::class)->exists(Repository::ofPlatform($repository));
        } catch (Throwable $exception) {
            $validator->errors()->add('name', GitHubFailure::reason($exception));

            return;
        }

        if ($exists) {
            $validator->errors()->add('name', __('clients.creation.errors.exists', ['repository' => $repository]));
        }
    }
}
