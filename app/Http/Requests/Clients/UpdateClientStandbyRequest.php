<?php

namespace App\Http\Requests\Clients;

use App\Actions\Clients\StartClientRun;
use App\Enums\StandbySetting;
use App\Support\Clients\ClientStandbySettings;
use App\Support\Clients\ClientState;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * The standby copy of a client's production: one of the values deploy.yml
 * accepts, refused while an action, a move or a retirement is at work on it.
 */
final class UpdateClientStandbyRequest extends FormRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return ['setting' => ['required', 'string', Rule::enum(StandbySetting::class)]];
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
                $slug = $this->route('slug');

                if ($validator->errors()->isEmpty() && is_string($slug)
                    && StartClientRun::isBusy(ClientState::REPOSITORY_PREFIX.$slug, ClientStandbySettings::ENVIRONMENT)) {
                    $validator->errors()->add('setting', __('clients.standby.errors.busy'));
                }
            },
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['setting' => __('clients.standby.field')];
    }

    public function setting(): StandbySetting
    {
        return StandbySetting::from($this->string('setting')->toString());
    }
}
