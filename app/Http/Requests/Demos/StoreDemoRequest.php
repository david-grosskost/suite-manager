<?php

namespace App\Http\Requests\Demos;

use App\Models\Demo;
use App\Models\Extension;
use App\Models\Server;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Database\Query\Builder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * The form creating a demo for a prospect. The limits are those of the
 * workflows (demo-configure.yml), so that a demo accepted here is not refused
 * there.
 */
final class StoreDemoRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return $this->user()?->can('create', Demo::class) ?? false;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'client_name' => ['bail', 'required', 'string', 'max:100', $this->clientNameRule()],
            'logo' => config()->boolean('demos.logos') ? ['nullable', 'file', 'mimes:png,jpg,jpeg,gif', 'max:2048'] : ['prohibited'],
            'prospect_first_name' => ['required', 'string', 'max:60', 'not_regex:/[=[:cntrl:]]/'],
            // Two letters or digits at least: the login is made from it.
            'prospect_last_name' => ['bail', 'required', 'string', 'max:60', 'not_regex:/[=[:cntrl:]]/', 'regex:/[\p{L}\p{N}]{2}/u'],
            'prospect_email' => ['bail', 'required', 'string', 'max:255', 'email', 'regex:/^[^\s@=]+@[^\s@=]+\.[a-z]{2,}$/'],
            'server_id' => [
                'bail', 'required', 'integer',
                Rule::exists(Server::class, 'id')->where(
                    fn (Builder $query) => $query->where('hosts_demos', true),
                ),
                $this->reachableServerRule(),
            ],
            'extensions' => ['array'],
            'extensions.*' => [
                'string',
                Rule::exists(Extension::class, 'slug')->where(
                    fn (Builder $query) => $query->where('active', true)->where('provided_by_core', false),
                ),
            ],
            'demo_data' => ['boolean'],
        ];
    }

    /**
     * Get custom messages for validator errors.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'logo.mimes' => __('demos.errors.logo_format'),
            'logo.max' => __('demos.errors.logo_size'),
            'logo.uploaded' => __('demos.errors.logo_size'),
            'server_id.exists' => __('demos.errors.server_unavailable'),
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
            'client_name' => __('demos.fields.client_name'),
            'logo' => __('demos.fields.logo'),
            'prospect_first_name' => __('demos.fields.prospect_first_name'),
            'prospect_last_name' => __('demos.fields.prospect_last_name'),
            'prospect_email' => __('demos.fields.prospect_email'),
            'server_id' => __('demos.fields.server'),
            'extensions' => __('demos.fields.extensions'),
            'demo_data' => __('demos.fields.demo_data'),
        ];
    }

    /**
     * The workflows accept lower case addresses only.
     */
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('prospect_email'))) {
            $this->merge(['prospect_email' => Str::lower(trim($this->input('prospect_email')))]);
        }
    }

    /**
     * The fields to save.
     *
     * @return array{client_name: string, server_id: int, prospect_first_name: string, prospect_last_name: string, prospect_email: string, extensions: list<string>, demo_data: bool}
     */
    public function details(): array
    {
        return [
            'client_name' => $this->string('client_name')->toString(),
            'server_id' => $this->integer('server_id'),
            'prospect_first_name' => $this->string('prospect_first_name')->toString(),
            'prospect_last_name' => $this->string('prospect_last_name')->toString(),
            'prospect_email' => $this->string('prospect_email')->toString(),
            'extensions' => array_values(array_unique($this->extensionSlugs())),
            'demo_data' => $this->boolean('demo_data'),
        ];
    }

    /**
     * The extensions ticked, as validated (slugs of offered extensions).
     *
     * @return list<string>
     */
    private function extensionSlugs(): array
    {
        /** @var list<string> $slugs */
        $slugs = $this->validated('extensions', []);

        return $slugs;
    }

    /**
     * The client's logo, if any.
     */
    public function logo(): ?UploadedFile
    {
        $logo = $this->file('logo');

        return $logo instanceof UploadedFile ? $logo : null;
    }

    /**
     * A server that does not answer would make the creation fail after
     * minutes. A server never checked (always the case in local) is accepted.
     */
    private function reachableServerRule(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            if (Server::query()->whereKey($value)->where('reachable', false)->exists()) {
                $fail(__('demos.errors.server_unreachable'));
            }
        };
    }

    /**
     * A name that gives a free address: demo-core is the platform's own demo.
     */
    private function clientNameRule(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            $slug = Demo::slugFor(is_string($value) ? $value : '');

            if ($slug === '') {
                $fail(__('demos.errors.client_name_empty'));
            } elseif (strlen($slug) > Demo::MAX_SLUG_LENGTH) {
                $fail(__('demos.errors.client_name_long', ['max' => (string) Demo::MAX_SLUG_LENGTH]));
            } elseif ($slug === 'core') {
                $fail(__('demos.errors.client_name_reserved'));
            } elseif (Demo::query()->where('slug', $slug)->exists()) {
                $fail(__('demos.errors.client_name_taken', ['name' => "demo-{$slug}"]));
            }
        };
    }
}
