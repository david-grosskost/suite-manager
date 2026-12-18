<?php

namespace App\Http\Requests\Clients;

use App\Actions\Clients\StartClientRun;
use App\Models\Extension;
use App\Support\Clients\ClientState;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * An action launched on a client's repository (route parameter slug): refused
 * while another one runs on the same client and environment. Extensions are
 * package names (custom-theme…): lower-case letters, digits and dashes,
 * ticked in the known list (extensions[]) or typed, separated by spaces
 * (other_extensions).
 */
abstract class ClientActionRequest extends FormRequest
{
    public const string EXTENSION_NAME = '[a-z0-9]+(?:-[a-z0-9]+)*';

    public const int MAX_EXTENSIONS = 20;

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
        $names = '/^\s*'.self::EXTENSION_NAME.'(?:\s+'.self::EXTENSION_NAME.')*\s*$/';

        return [
            'extensions' => ['array', 'max:'.self::MAX_EXTENSIONS],
            'extensions.*' => ['string', 'regex:/^'.self::EXTENSION_NAME.'$/'],
            'other_extensions' => [$required ? 'required_without:extensions' : 'nullable', 'nullable', 'string', 'max:255', "regex:{$names}"],
        ];
    }

    /**
     * The extensions ticked and typed, each once, with those they need
     * before them (Extension::withRequirements()).
     *
     * @return list<string>
     */
    public function extensionNames(): array
    {
        /** @var list<string> $ticked */
        $ticked = $this->validated('extensions', []);
        $typed = preg_split('/\s+/', trim($this->string('other_extensions')->toString()), -1, PREG_SPLIT_NO_EMPTY);

        return Extension::withRequirements(array_values(array_unique([...$ticked, ...($typed === false ? [] : $typed)])));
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
            'other_extensions' => __('clients.fields.other_extensions'),
        ];
    }
}
