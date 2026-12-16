<?php

namespace App\Actions\GitHub;

use App\Enums\AutoMergeOutcome;
use App\Http\Integrations\GitHub\Data\CheckRun;
use App\Http\Integrations\GitHub\Data\CheckRunList;
use App\Http\Integrations\GitHub\Data\InstallationRepository;
use App\Http\Integrations\GitHub\Data\PullRequest;
use App\Http\Integrations\GitHub\Data\Repository;
use App\Http\Integrations\GitHub\GitHubConnector;
use App\Http\Integrations\GitHub\Requests\GetPullRequest;
use App\Http\Integrations\GitHub\Requests\ListCheckRuns;
use App\Http\Integrations\GitHub\Requests\ListPullRequestFiles;
use App\Http\Integrations\GitHub\Requests\ListPullRequests;
use App\Http\Integrations\GitHub\Requests\MergePullRequest;
use App\Models\AutoMergeDecision;
use App\Support\GitHub\DependabotUpdates;
use App\Support\GitHub\DependencyUpdate;
use App\Support\GitHub\GitHubFailure;
use App\Support\GitHub\PullRequestDecision;
use Illuminate\Support\Str;
use Saloon\Exceptions\Request\RequestException;
use Throwable;

/**
 * Merges, as the GitHub App, the Dependabot pull requests of the SuiteCRM
 * repositories that only bring a fix of our own packages (the devkit, the
 * extensions): same major and minor version, only the last number goes up.
 * Every condition must hold, and anything unsure leaves the pull request to a
 * person:
 *
 * - only dependency files changed (composer.json, composer.lock, workflows,
 *   and the Dockerfile of suitecrm-core);
 * - only david-grosskost/suitecrm-devkit or david-grosskost/suitecrm-ext-*,
 *   each by a patch version, read from the title and the body;
 * - mergeable_state is clean, and every check of the last commit has finished
 *   with success.
 *
 * The merge (squash) names the commit that was checked: GitHub refuses it if a
 * newer one arrived. Pull requests merged by the App start the CI and
 * release-please like any other. Each decision is recorded once per commit;
 * a dry run reads only, merges and records nothing.
 */
final class MergeFixes
{
    public const string DEPENDABOT = 'dependabot[bot]';

    private const string OUR_FIX_PACKAGE = '~^david-grosskost/suitecrm-(devkit|ext-[\w.\-]+)$~';

    public function __construct(
        private readonly GitHubConnector $github,
        private readonly ListPlatformRepositories $listRepositories,
    ) {}

    /**
     * @return list<PullRequestDecision>
     */
    public function handle(bool $dryRun = false): array
    {
        $decisions = [];

        foreach ($this->listRepositories->handle() as $repository) {
            foreach ($this->decideFor($repository, $dryRun) as $decision) {
                $decisions[] = $decision;

                if (! $dryRun) {
                    $this->record($decision);
                }
            }
        }

        return $decisions;
    }

    /**
     * @return list<PullRequestDecision>
     */
    private function decideFor(InstallationRepository $repository, bool $dryRun): array
    {
        try {
            $pullRequests = $this->dependabotPullRequests($repository->repository);
        } catch (Throwable $exception) {
            return [new PullRequestDecision(
                $repository->repository->name, 0, __('auto_merge.repository_error'), $repository->htmlUrl, '',
                AutoMergeOutcome::Error, GitHubFailure::reason($exception),
            )];
        }

        return array_map(
            fn (PullRequest $pullRequest): PullRequestDecision => $this->decide($repository->repository, $pullRequest, $dryRun),
            $pullRequests,
        );
    }

    /**
     * @return list<PullRequest>
     */
    private function dependabotPullRequests(Repository $repository): array
    {
        $pullRequests = [];
        $page = 1;

        do {
            /** @var list<PullRequest> $batch */
            $batch = $this->github->send(new ListPullRequests($repository, $page))->dto();
            array_push($pullRequests, ...$batch);
            $page++;
        } while (count($batch) === ListPullRequests::PER_PAGE && $page <= 10);

        return array_values(array_filter(
            $pullRequests,
            fn (PullRequest $pullRequest): bool => $pullRequest->author === self::DEPENDABOT,
        ));
    }

    private function decide(Repository $repository, PullRequest $listed, bool $dryRun): PullRequestDecision
    {
        $pullRequest = $listed;
        // By reference: once read again, the decision names the commit checked.
        $decision = function (AutoMergeOutcome $outcome, ?string $detail = null) use ($repository, &$pullRequest): PullRequestDecision {
            return new PullRequestDecision(
                $repository->name, $pullRequest->number, $pullRequest->title, $pullRequest->htmlUrl, $pullRequest->headSha,
                $outcome, $detail === null || $detail === '' ? null : Str::limit($detail, 490),
            );
        };

        try {
            // Read again: its state, and the commit everything below checks.
            /** @var PullRequest $pullRequest */
            $pullRequest = $this->github->send(new GetPullRequest($repository, $listed->number))->dto();

            /** @var list<string> $files */
            $files = $this->github->send(new ListPullRequestFiles($repository, $pullRequest->number))->dto();
            $otherFiles = array_values(array_filter($files, fn (string $file): bool => ! self::isDependencyFile($repository, $file)));

            if ($otherFiles !== [] || $files === [] || count($files) >= ListPullRequestFiles::PER_PAGE) {
                return $decision(AutoMergeOutcome::OtherFiles, implode(', ', $otherFiles));
            }

            $updates = DependabotUpdates::parse($pullRequest->title, $pullRequest->body);

            if ($updates === null) {
                return $decision(AutoMergeOutcome::VersionsUnclear);
            }

            $otherPackages = array_filter($updates, fn (DependencyUpdate $update): bool => preg_match(self::OUR_FIX_PACKAGE, $update->packageName()) !== 1);

            if ($otherPackages !== []) {
                return $decision(AutoMergeOutcome::OtherPackage, self::describe($otherPackages));
            }

            $notPatches = array_filter($updates, fn (DependencyUpdate $update): bool => ! $update->isPatch());

            if ($notPatches !== []) {
                return $decision(AutoMergeOutcome::NotAPatch, self::describe($notPatches));
            }

            if ($pullRequest->mergeableState !== 'clean') {
                return $decision(AutoMergeOutcome::NotClean, $pullRequest->mergeableState ?? 'unknown');
            }

            $checks = $this->checksVerdict($repository, $pullRequest->headSha);

            if ($checks !== null) {
                return $decision(...$checks);
            }

            if ($dryRun) {
                return $decision(AutoMergeOutcome::WouldMerge, self::describe($updates));
            }

            try {
                $this->github->send(new MergePullRequest($repository, $pullRequest->number, $pullRequest->headSha));
            } catch (RequestException $exception) {
                return $decision(AutoMergeOutcome::MergeRefused, GitHubFailure::reason($exception));
            }

            return $decision(AutoMergeOutcome::Merged, self::describe($updates));
        } catch (Throwable $exception) {
            return $decision(AutoMergeOutcome::Error, GitHubFailure::reason($exception));
        }
    }

    /**
     * Null when every check of the commit has finished with success; otherwise
     * why not (none yet, still running, or failed, cancelled, skipped…).
     *
     * @return array{0: AutoMergeOutcome, 1: string}|null
     */
    private function checksVerdict(Repository $repository, string $sha): ?array
    {
        /** @var CheckRunList $checks */
        $checks = $this->github->send(new ListCheckRuns($repository, $sha))->dto();

        if ($checks->checkRuns === [] || $checks->total !== count($checks->checkRuns)) {
            return [AutoMergeOutcome::ChecksPending, __('auto_merge.no_checks')];
        }

        $running = array_filter($checks->checkRuns, fn (CheckRun $run): bool => $run->status !== 'completed');

        if ($running !== []) {
            return [AutoMergeOutcome::ChecksPending, implode(', ', array_map(fn (CheckRun $run): string => $run->name, $running))];
        }

        $failed = array_filter($checks->checkRuns, fn (CheckRun $run): bool => ! $run->succeeded());

        if ($failed !== []) {
            return [AutoMergeOutcome::ChecksFailed, implode(', ', array_map(fn (CheckRun $run): string => "{$run->name} ({$run->conclusion})", $failed))];
        }

        return null;
    }

    private static function isDependencyFile(Repository $repository, string $file): bool
    {
        return in_array($file, ['composer.json', 'composer.lock'], true)
            || str_starts_with($file, '.github/workflows/')
            || ($repository->name === 'suitecrm-core' && $file === '.docker/Dockerfile');
    }

    /**
     * @param  array<DependencyUpdate>  $updates
     */
    private static function describe(array $updates): string
    {
        return implode(', ', array_map(fn (DependencyUpdate $update): string => $update->describe(), $updates));
    }

    /**
     * Keeps the decision, unless the last one for this pull request was the
     * same on the same commit (it is checked every 15 minutes).
     */
    private function record(PullRequestDecision $decision): void
    {
        $last = AutoMergeDecision::query()
            ->where('repository', $decision->repository)
            ->where('pull_number', $decision->number)
            ->latest('id')
            ->first();

        if ($last !== null && $last->head_sha === $decision->headSha && $last->outcome === $decision->outcome) {
            return;
        }

        AutoMergeDecision::query()->create([
            'repository' => $decision->repository,
            'pull_number' => $decision->number,
            'title' => Str::limit($decision->title, 250),
            'html_url' => $decision->htmlUrl,
            'head_sha' => $decision->headSha,
            'outcome' => $decision->outcome,
            'detail' => $decision->detail,
        ]);
    }
}
