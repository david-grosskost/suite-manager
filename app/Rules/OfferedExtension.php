<?php

namespace App\Rules;

use App\Models\Extension;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Translation\PotentiallyTranslatedString;

/**
 * An extension a person may choose, wherever extensions are chosen (a new
 * demo, « Ajouter des extensions » to a demo, a client's staging or
 * « Installer des extensions »): known, active, not provided by the core,
 * and not already installed where that is known.
 */
final class OfferedExtension implements ValidationRule
{
    public const int MAX = 20;

    /**
     * @param  list<string>  $installed  slugs already there (a demo's), none when not known (a client's)
     */
    public function __construct(private readonly array $installed = []) {}

    /**
     * The rules of a list of extensions (field extensions, slugs).
     *
     * @param  list<string>  $installed
     * @return array<string, array<mixed>>
     */
    public static function rules(bool $required, array $installed = []): array
    {
        return [
            'extensions' => $required
                ? ['required', 'array', 'min:1', 'max:'.self::MAX]
                : ['array', 'max:'.self::MAX],
            'extensions.*' => ['bail', 'string', 'distinct', new self($installed)],
        ];
    }

    /**
     * Run the validation rule.
     *
     * @param  Closure(string, ?string=): PotentiallyTranslatedString  $fail
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $slug = is_string($value) ? $value : '';
        $extension = Extension::query()->where('slug', $slug)->first();

        $reason = match (true) {
            $extension === null => 'unknown',
            ! $extension->active => 'inactive',
            $extension->provided_by_core => 'core',
            in_array($slug, $this->installed, true) => 'installed',
            default => null,
        };

        if ($reason !== null) {
            $fail(__("extensions.validation.{$reason}", ['name' => $extension->name ?? $slug]));
        }
    }
}
