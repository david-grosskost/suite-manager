<?php

namespace App\Enums;

/**
 * The extensions offered in the demo form, by package name (suitecrm-ext-…).
 * upstream-fixes and french-locale are always installed, so never offered.
 */
enum DemoExtension: string
{
    case CustomTheme = 'custom-theme';
    case FrenchCompanyFields = 'french-company-fields';
    case FrenchCompanyValidation = 'french-company-validation';
    case OpportunityReminders = 'opportunity-reminders';
    case FrenchCurrencyFormat = 'french-currency-format';
    case Pwa = 'pwa';
    case LoginBackground = 'login-background';

    /**
     * The extension's name shown to the salesperson.
     */
    public function label(): string
    {
        return __("demos.extensions.{$this->value}.label");
    }

    /**
     * What it brings, in a few words.
     */
    public function description(): string
    {
        return __("demos.extensions.{$this->value}.description");
    }

    /**
     * The extension this one needs, installed before it.
     */
    public function requires(): ?self
    {
        return match ($this) {
            self::FrenchCompanyValidation => self::FrenchCompanyFields,
            default => null,
        };
    }

    /**
     * The chosen extensions and those they need, in the order of installation.
     *
     * @param  list<self>  $chosen
     * @return list<self>
     */
    public static function withRequirements(array $chosen): array
    {
        $needed = array_filter(array_map(fn (self $extension): ?self => $extension->requires(), $chosen));
        $all = [...$chosen, ...$needed];

        return array_values(array_filter(self::cases(), fn (self $extension): bool => in_array($extension, $all, true)));
    }
}
