<?php

namespace App\Models;

use App\Enums\AutoMergeOutcome;
use Database\Factories\AutoMergeDecisionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * What the automatic merge decided about a Dependabot pull request: merged
 * by the GitHub App, or left and why. Recorded again only when the decision
 * or the pull request's last commit changes.
 *
 * @property int $id
 * @property string $repository
 * @property int $pull_number
 * @property string $title
 * @property string $html_url
 * @property string $head_sha
 * @property AutoMergeOutcome $outcome
 * @property string|null $detail
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
#[Fillable(['repository', 'pull_number', 'title', 'html_url', 'head_sha', 'outcome', 'detail'])]
class AutoMergeDecision extends Model
{
    /** @use HasFactory<AutoMergeDecisionFactory> */
    use HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'pull_number' => 'integer',
            'outcome' => AutoMergeOutcome::class,
        ];
    }
}
