<?php

namespace App\Http\Requests\Clients;

use App\Actions\Clients\StartClientRun;
use App\Models\Extension;
use App\Rules\OfferedExtension;
use App\Support\Clients\ClientState;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * An action launched on a client's repository (route parameter slug): refused
 * while another one runs on the same client and environment. Extensions are
 * chosen in the catalogue only (OfferedExtension); those already installed on
 * the client are not known here.
 */
abstract class ClientActionRequest extends FormRequest
{
    /**
     * The environment the action works on.
     */
    abstract public function environment(): string;

    /**
     * The client's repository, suitecrm-client-<slug>.
     */
    public function repository(): string
    {
        return ClientState::REPOSITORY_PREFIX.$this->slug();
    }

    public function slug(): string
    {
        $slug = $this->route('slug');

        return is_string($slug) ? $slug : '';
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    protected function extensionRules(bool $required): array
    {
        return [
            ...OfferedExtension::rules($required),
            // Typed names are no longer taken: the catalogue only.
            'other_extensions' => ['prohibited'],
        ];
    }

    /**
     * The extensions ticked, with those they need before them
     * (Extension::withRequirements()).
     *
     * @return list<string>
     */
    public function extensionNames(): array
    {
        /** @var list<string> $ticked */
        $ticked = $this->validated('extensions', []);

        return Extension::withRequirements($ticked);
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
                if ($validator->errors()->isEmpty() && StartClientRun::isBusy($this->repository(), $this->environment())) {
                    $validator->errors()->add('environment', __('clients.errors.busy'));
                }
            },
        ];
    }

    /**
     * Get custom attributes for validator errors.
     *
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'tag' => __('clients.fields.version'),
            'environment' => __('clients.fields.environment'),
            'refresh' => __('clients.fields.refresh'),
            'extensions' => __('clients.fields.extensions'),
            'extensions.*' => __('clients.fields.extensions'),
        ];
    }
}
