<?php

namespace Database\Factories;

use App\Enums\AutoMergeOutcome;
use App\Models\AutoMergeDecision;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AutoMergeDecision>
 */
class AutoMergeDecisionFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $number = fake()->numberBetween(1, 500);

        return [
            'repository' => 'suitecrm-client-'.fake()->unique()->slug(2),
            'pull_number' => $number,
            'title' => 'Bump david-grosskost/suitecrm-devkit from 0.39.0 to 0.39.1',
            'html_url' => "https://github.com/example/suitecrm-core/pull/{$number}",
            'head_sha' => fake()->sha1(),
            'outcome' => AutoMergeOutcome::Merged,
            'detail' => null,
        ];
    }
}
