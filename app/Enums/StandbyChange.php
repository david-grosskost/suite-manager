<?php

namespace App\Enums;

use App\Models\StandbyPlan;
use App\Support\Clients\ClientStandbySettings;
use Carbon\CarbonInterface;

/**
 * Where the standby setting chosen in GitHub stands: a deployment brings it to
 * the server, which then publishes what it really does.
 */
enum StandbyChange: string
{
    /** Nothing to say: applied, nothing chosen, or nothing to compare with. */
    case None = 'none';
    /** Written since the last deployment: the next one applies it. */
    case Pending = 'pending';
    /** Deployed just now: what the server does was read before. */
    case Checking = 'checking';
    /** Deployed, but the server cannot copy, for a reason of its own. */
    case Blocked = 'blocked';
    /** Deployed, but the server does something else. */
    case Different = 'different';

    /**
     * Minutes for a server to publish its settings, and for them to be read.
     */
    public const int PUBLISHED_MINUTES = 10;

    /**
     * @param  StandbyPlan|null  $plan  what the server does; null: unknown
     * @param  CarbonInterface|null  $deployedAt  last deployment of the production
     * @param  CarbonInterface|null  $planReadAt  when the plan was read
     */
    public static function of(ClientStandbySettings $settings, ?StandbyPlan $plan, ?CarbonInterface $deployedAt, ?CarbonInterface $planReadAt): self
    {
        $setting = $settings->setting();

        if ($setting === null || $settings->value === null) {
            return self::None;
        }

        $compares = $setting !== StandbySetting::Default && $plan !== null;

        if ($compares && self::matches($setting, $plan)) {
            return self::None;
        }

        if ($deployedAt === null || $settings->updatedAt?->greaterThan($deployedAt) === true) {
            return self::Pending;
        }

        return match (true) {
            // A stopped production says nothing of its frequency.
            ! $compares, $plan->disabled_reason === 'stopped' => self::None,
            $planReadAt === null || $planReadAt->lessThan($deployedAt->toImmutable()->addMinutes(self::PUBLISHED_MINUTES)) => self::Checking,
            $setting !== StandbySetting::Off && in_array($plan->disabled_reason, ['no-host', 'invalid', 'not-prepared'], true) => self::Blocked,
            default => self::Different,
        };
    }

    private static function matches(StandbySetting $setting, StandbyPlan $plan): bool
    {
        return $setting === StandbySetting::Off
            ? $plan->disabled_reason === 'off'
            : $plan->interval_seconds !== null && $plan->interval_seconds === $setting->minutes() * 60;
    }
}
