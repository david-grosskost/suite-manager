<?php

use App\Actions\GitHub\ListPlatformRepositories;
use App\Actions\GitHub\MergeFixes;
use App\Actions\GitHub\ReadCommitChecks;
use App\Enums\AutoMergeOutcome;
use App\Http\Integrations\GitHub\Auth\GitHubCredentials;
use App\Http\Integrations\GitHub\GitHubConnector;
use App\Http\Integrations\GitHub\Requests\GetPullRequest;
use App\Http\Integrations\GitHub\Requests\ListCheckRuns;
use App\Http\Integrations\GitHub\Requests\ListInstallationRepositories;
use App\Http\Integrations\GitHub\Requests\ListPullRequestFiles;
use App\Http\Integrations\GitHub\Requests\ListPullRequests;
use App\Http\Integrations\GitHub\Requests\MergePullRequest;
use App\Jobs\MergeFixesInBackground;
use App\Models\AutoMergeDecision;
use App\Models\User;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;
use Saloon\Http\Faking\MockClient;
use Saloon\Http\Faking\MockResponse;
use Tests\Fakes\FakeGitHubCredentials;

/*
 * The automatic merge of Dependabot's fixes, against MockClient (no network):
 * one repository, suitecrm-core, with the pull requests each test describes.
 */

const HEAD_SHA = 'a1b2c3d4e5f6a1b2c3d4e5f6a1b2c3d4e5f6a1b2';

/**
 * A pull request as GitHub describes it, Dependabot's devkit fix by default.
 *
 * @param  array<string, mixed>  $fields
 * @return array<string, mixed>
 */
function dependabotPullRequest(array $fields = []): array
{
    return [
        'number' => 42,
        'title' => 'fix(deps): bump david-grosskost/suitecrm-devkit from 0.39.0 to 0.39.1',
        'body' => "Bumps [david-grosskost/suitecrm-devkit](https://github.com/david-grosskost/suitecrm-devkit) from 0.39.0 to 0.39.1.\n<details><summary>Commits</summary><ul><li>Bump actions/checkout from 4 to 6</li></ul></details>",
        'user' => ['login' => 'dependabot[bot]'],
        'head' => ['sha' => HEAD_SHA],
        'html_url' => 'https://github.com/example/suitecrm-core/pull/42',
        'mergeable_state' => 'clean',
        ...$fields,
    ];
}

/**
 * GitHub's answers for suitecrm-core and the given pull request.
 *
 * @param  array<string, mixed>  $pullRequest
 * @param  list<string>  $files
 * @param  list<array{name: string, status: string, conclusion: string|null}>  $checks
 * @return array<class-string, MockResponse>
 */
function pullRequestResponses(
    array $pullRequest = [],
    array $files = ['composer.json', 'composer.lock', '.github/workflows/ci.yml'],
    array $checks = [['name' => 'checks', 'status' => 'completed', 'conclusion' => 'success']],
    ?MockResponse $merge = null,
): array {
    $pullRequest = dependabotPullRequest($pullRequest);

    return [
        ListInstallationRepositories::class => MockResponse::make([
            'total_count' => 1,
            'repositories' => [['name' => 'suitecrm-core', 'archived' => false, 'owner' => ['login' => 'example'], 'html_url' => 'https://github.com/example/suitecrm-core']],
        ]),
        ListPullRequests::class => MockResponse::make([$pullRequest]),
        GetPullRequest::class => MockResponse::make($pullRequest),
        ListPullRequestFiles::class => MockResponse::make(array_map(fn (string $file): array => ['filename' => $file], $files)),
        ListCheckRuns::class => MockResponse::make(['total_count' => count($checks), 'check_runs' => $checks]),
        MergePullRequest::class => $merge ?? MockResponse::make(['merged' => true, 'sha' => 'merged-sha']),
    ];
}

/**
 * @param  array<string, mixed>  $pullRequest
 * @param  list<string>  $files
 * @param  list<array{name: string, status: string, conclusion: string|null}>  $checks
 */
function gitHubWithPullRequest(array $pullRequest = [], array $files = ['composer.json', 'composer.lock', '.github/workflows/ci.yml'], array $checks = [['name' => 'checks', 'status' => 'completed', 'conclusion' => 'success']], ?MockResponse $merge = null): MockClient
{
    return new MockClient(pullRequestResponses($pullRequest, $files, $checks, $merge));
}

function mergeFixes(MockClient $mockClient): MergeFixes
{
    $github = (new GitHubConnector(new FakeGitHubCredentials))->withMockClient($mockClient);

    return new MergeFixes($github, new ListPlatformRepositories($github), new ReadCommitChecks($github));
}

it('merges a fix of the devkit, as squash, on the commit it checked', function (): void {
    $mockClient = gitHubWithPullRequest();

    [$decision] = mergeFixes($mockClient)->handle();

    expect($decision->outcome)->toBe(AutoMergeOutcome::Merged)
        ->and($decision->detail)->toBe('david-grosskost/suitecrm-devkit 0.39.0 → 0.39.1');

    $mockClient->assertSent(fn (MergePullRequest $request, $response): bool => $response->getPendingRequest()->getUrl() === 'https://api.github.com/repos/example/suitecrm-core/pulls/42/merge'
        && $response->getPendingRequest()->getMethod()->value === 'PUT'
        && $response->getPendingRequest()->body()?->all() === ['merge_method' => 'squash', 'sha' => HEAD_SHA]);
    $mockClient->assertSent(fn (ListCheckRuns $request, $response): bool => str_ends_with($response->getPendingRequest()->getUrl(), '/commits/'.HEAD_SHA.'/check-runs'));

    expect(AutoMergeDecision::query()->sole())
        ->repository->toBe('suitecrm-core')
        ->pull_number->toBe(42)
        ->outcome->toBe(AutoMergeOutcome::Merged)
        ->head_sha->toBe(HEAD_SHA);
});

it('merges a group of extension fixes, and the Dockerfile of suitecrm-core', function (): void {
    $mockClient = gitHubWithPullRequest(
        [
            'title' => 'Bump the suitecrm group with 2 updates',
            'body' => "Bumps the suitecrm group with 2 updates: [a](x) and [b](y).\n\nUpdates `david-grosskost/suitecrm-ext-pwa` from 0.3.3 to 0.3.4\n\nUpdates `david-grosskost/suitecrm-ext-login-background` from 1.2.0 to 1.2.5\n",
        ],
        files: ['composer.lock', '.docker/Dockerfile'],
    );

    expect(mergeFixes($mockClient)->handle()[0]->outcome)->toBe(AutoMergeOutcome::Merged);
});

it('merges a fix of the devkit across Composer and its workflows', function (): void {
    $mockClient = gitHubWithPullRequest([
        'title' => 'build: Bump the "devkit" group with 2 updates across multiple ecosystems',
        'body' => "Updates `david-grosskost/suitecrm-devkit` from 0.39.0 to 0.39.1\n\nBumps the devkit group with 2 updates: [david-grosskost/suitecrm-devkit/.github/workflows/checks.yml](https://github.com/david-grosskost/suitecrm-devkit) and [david-grosskost/suitecrm-devkit/.github/workflows/release.yml](https://github.com/david-grosskost/suitecrm-devkit).\n\nUpdates `david-grosskost/suitecrm-devkit/.github/workflows/checks.yml` from 0.39.0 to 0.39.1\n<details><summary>Commits</summary></details>\n\nUpdates `david-grosskost/suitecrm-devkit/.github/workflows/release.yml` from 0.39.0 to 0.39.1\n",
    ], files: ['composer.lock', '.github/workflows/ci.yml', '.github/workflows/release.yml']);

    expect(mergeFixes($mockClient)->handle()[0]->outcome)->toBe(AutoMergeOutcome::Merged);
});

it('leaves a pull request for the reason it gives', function (array $pullRequest, array $files, array $checks, AutoMergeOutcome $outcome, ?string $detail): void {
    $mockClient = gitHubWithPullRequest($pullRequest, $files, $checks);

    [$decision] = mergeFixes($mockClient)->handle();

    expect($decision->outcome)->toBe($outcome)
        ->and($decision->detail)->toBe($detail);
    $mockClient->assertNotSent(MergePullRequest::class);
    expect(AutoMergeDecision::query()->sole()->outcome)->toBe($outcome);
})->with([
    'a minor version' => [
        ['title' => 'Bump david-grosskost/suitecrm-ext-pwa from 0.3.4 to 0.4.0', 'body' => ''],
        ['composer.lock'], [['name' => 'checks', 'status' => 'completed', 'conclusion' => 'success']],
        AutoMergeOutcome::NotAPatch, 'david-grosskost/suitecrm-ext-pwa 0.3.4 → 0.4.0',
    ],
    'another package' => [
        ['title' => 'Bump symfony/console from 8.2.0 to 8.2.1', 'body' => ''],
        ['composer.lock'], [['name' => 'checks', 'status' => 'completed', 'conclusion' => 'success']],
        AutoMergeOutcome::OtherPackage, 'symfony/console 8.2.0 → 8.2.1',
    ],
    'versions it cannot read' => [
        ['title' => 'Bump the suitecrm group with 2 updates', 'body' => 'Updates `david-grosskost/suitecrm-ext-pwa` from 0.3.3 to 0.3.4'],
        ['composer.lock'], [['name' => 'checks', 'status' => 'completed', 'conclusion' => 'success']],
        AutoMergeOutcome::VersionsUnclear, null,
    ],
    'a new requirement, as Dependabot words it (seen on suitecrm-ext-contact-lastname-uppercase)' => [
        [
            'title' => 'build: Bump the "devkit" group with 2 updates across multiple ecosystems',
            'body' => "Updates the requirements on david-grosskost/suitecrm-devkit to permit the latest version.\nUpdates `david-grosskost/suitecrm-devkit` to 0.31.0\n\nBumps the devkit group with 2 updates: [a](x) and [b](y).\n\nUpdates `david-grosskost/suitecrm-devkit/.github/workflows/checks.yml` from 0.30.0 to 0.31.0\n\nUpdates `david-grosskost/suitecrm-devkit/.github/workflows/release.yml` from 0.30.0 to 0.31.0\n",
        ],
        ['composer.json', '.github/workflows/ci.yml'], [['name' => 'checks', 'status' => 'completed', 'conclusion' => 'success']],
        AutoMergeOutcome::VersionsUnclear, null,
    ],
    'a workflow of another repository' => [
        ['title' => 'Bump actions/checkout from 6.0.0 to 6.0.1', 'body' => 'Bumps [actions/checkout](https://github.com/actions/checkout) from 6.0.0 to 6.0.1.'],
        ['.github/workflows/ci.yml'], [['name' => 'checks', 'status' => 'completed', 'conclusion' => 'success']],
        AutoMergeOutcome::OtherPackage, 'actions/checkout 6.0.0 → 6.0.1',
    ],
    'another file' => [
        [], ['composer.lock', 'src/Service.php'], [['name' => 'checks', 'status' => 'completed', 'conclusion' => 'success']],
        AutoMergeOutcome::OtherFiles, 'src/Service.php',
    ],
    'not clean' => [
        ['mergeable_state' => 'blocked'], ['composer.lock'], [['name' => 'checks', 'status' => 'completed', 'conclusion' => 'success']],
        AutoMergeOutcome::NotClean, 'blocked',
    ],
    'a check still running' => [
        [], ['composer.lock'], [['name' => 'checks', 'status' => 'completed', 'conclusion' => 'success'], ['name' => 'scan', 'status' => 'in_progress', 'conclusion' => null]],
        AutoMergeOutcome::ChecksPending, 'scan',
    ],
    'a failed check' => [
        [], ['composer.lock'], [['name' => 'checks', 'status' => 'completed', 'conclusion' => 'failure']],
        AutoMergeOutcome::ChecksFailed, 'checks (failure)',
    ],
    'a check cancelled and never run again' => [
        [], ['composer.lock'], [['id' => 1, 'name' => 'checks', 'status' => 'completed', 'conclusion' => 'cancelled', 'completed_at' => '2026-01-01T00:00:00Z']],
        AutoMergeOutcome::ChecksFailed, 'checks (cancelled)',
    ],
    'a check red on its latest run' => [
        [], ['composer.lock'], [['id' => 2, 'name' => 'checks', 'status' => 'completed', 'conclusion' => 'failure'], ['id' => 1, 'name' => 'checks', 'status' => 'completed', 'conclusion' => 'success']],
        AutoMergeOutcome::ChecksFailed, 'checks (failure)',
    ],
    'a skipped check' => [
        [], ['composer.lock'], [['name' => 'checks', 'status' => 'completed', 'conclusion' => 'success'], ['name' => 'zap', 'status' => 'completed', 'conclusion' => 'skipped']],
        AutoMergeOutcome::ChecksFailed, 'zap (skipped)',
    ],
    'no check at all' => [
        [], ['composer.lock'], [],
        AutoMergeOutcome::ChecksPending, 'aucun contrôle terminé',
    ],
]);

it('ignores the pull requests of anyone but Dependabot', function (): void {
    $mockClient = gitHubWithPullRequest(['user' => ['login' => 'david-grosskost']]);

    expect(mergeFixes($mockClient)->handle())->toBe([]);
    $mockClient->assertNotSent(GetPullRequest::class);
    $mockClient->assertNotSent(MergePullRequest::class);
    expect(AutoMergeDecision::query()->count())->toBe(0);
});

it('says what it would merge in a dry run, without merging or recording', function (): void {
    $mockClient = gitHubWithPullRequest();

    [$decision] = mergeFixes($mockClient)->handle(dryRun: true);

    expect($decision->outcome)->toBe(AutoMergeOutcome::WouldMerge);
    $mockClient->assertNotSent(MergePullRequest::class);
    expect(AutoMergeDecision::query()->count())->toBe(0);
});

it('records why GitHub refused the merge', function (): void {
    $mockClient = gitHubWithPullRequest(merge: MockResponse::make(['message' => 'Head branch was modified. Review and try the merge again.'], 409));

    [$decision] = mergeFixes($mockClient)->handle();

    expect($decision->outcome)->toBe(AutoMergeOutcome::MergeRefused)
        ->and($decision->detail)->toBe('GitHub a répondu 409 : Head branch was modified. Review and try the merge again.');
});

it('records a decision once per commit', function (): void {
    $mockClient = gitHubWithPullRequest(['mergeable_state' => 'blocked']);

    mergeFixes($mockClient)->handle();
    mergeFixes($mockClient)->handle();

    expect(AutoMergeDecision::query()->count())->toBe(1);
});

describe('page', function (): void {
    it('is kept to administrators', function (): void {
        Queue::fake();
        $this->get(route('auto-merge.index'))->assertRedirect(route('login'));

        $salesperson = User::factory()->salesperson()->create();
        $this->actingAs($salesperson)->get(route('auto-merge.index'))->assertForbidden();
        $this->actingAs($salesperson)->post(route('auto-merge.check'))->assertForbidden();

        Queue::assertNothingPushed();
    });

    it('shows the 50 latest decisions, newest first', function (): void {
        AutoMergeDecision::factory()->count(51)->sequence(fn ($sequence) => ['created_at' => now()->subMinutes(100 - $sequence->index)])->create();
        $newest = AutoMergeDecision::query()->latest('created_at')->firstOrFail();

        $this->actingAs(User::factory()->administrator()->create())->get(route('auto-merge.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('AutoMerge/Index')
                ->has('decisions', 50)
                ->where('decisions.0.id', $newest->id)
                ->where('decisions.0.outcome_label', 'Fusionnée')
                ->where('running', false));
    });

    it('queues a check, once at a time', function (): void {
        Queue::fake();
        $admin = User::factory()->administrator()->create();

        $this->actingAs($admin)->post(route('auto-merge.check'))->assertRedirect(route('auto-merge.index'));
        $this->actingAs($admin)->post(route('auto-merge.check'))->assertRedirect(route('auto-merge.index'));

        Queue::assertPushed(MergeFixesInBackground::class, 1);
        $this->actingAs($admin)->get(route('auto-merge.index'))
            ->assertInertia(fn (Assert $page) => $page->where('running', true));
    });

    it('lets the page know when the check is over', function (): void {
        $this->app->instance(GitHubCredentials::class, new FakeGitHubCredentials);
        MockClient::global(pullRequestResponses(['mergeable_state' => 'blocked']));
        Cache::put(MergeFixesInBackground::RUNNING_KEY, true, 600);

        app()->call([new MergeFixesInBackground, 'handle']);

        expect(Cache::has(MergeFixesInBackground::RUNNING_KEY))->toBeFalse()
            ->and(AutoMergeDecision::query()->sole()->outcome)->toBe(AutoMergeOutcome::NotClean);
        MockClient::destroyGlobal();
    });
});

describe('command', function (): void {
    it('lists what a dry run would merge, without merging', function (): void {
        $this->app->instance(GitHubCredentials::class, new FakeGitHubCredentials);
        $mockClient = MockClient::global(pullRequestResponses());

        $this->artisan('github:merge-fixes', ['--dry-run' => true])
            ->expectsTable(['Dépôt', 'Pull request', 'Titre', 'Décision', 'Détail'], [
                ['suitecrm-core', '#42', 'fix(deps): bump david-grosskost/suitecrm-devkit from 0.39.0 to 0.39.1', 'À fusionner', 'david-grosskost/suitecrm-devkit 0.39.0 → 0.39.1'],
            ])
            ->expectsOutputToContain('Rien n’a été fusionné ni enregistré')
            ->assertSuccessful();

        $mockClient->assertNotSent(MergePullRequest::class);
        expect(AutoMergeDecision::query()->count())->toBe(0);
        MockClient::destroyGlobal();
    });

    it('runs every 15 minutes in production, never twice at once', function (): void {
        $events = array_values(array_filter(
            app(Schedule::class)->events(),
            fn (Event $event): bool => str_contains((string) $event->command, 'github:merge-fixes'),
        ));

        expect($events)->toHaveCount(1)
            ->and($events[0]->expression)->toBe('*/15 * * * *')
            ->and($events[0]->environments)->toBe(['production'])
            ->and($events[0]->withoutOverlapping)->toBeTrue();
    });
});
