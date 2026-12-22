<?php

namespace App\Actions\Demos;

use App\Actions\GitHub\GetWorkflowRunProgress;
use App\Enums\DemoFailure;
use App\Enums\DemoStage;
use App\Enums\DemoStageStatus;
use App\Enums\DemoStatus;
use App\Http\Integrations\GitHub\Data\Repository;
use App\Http\Integrations\GitHub\Data\WorkflowJob;
use App\Http\Integrations\GitHub\Data\WorkflowRun;
use App\Models\Demo;
use Illuminate\Support\Str;

/**
 * Reads where the creation, the new configuration, the added extensions, the
 * update or the deletion of a demo stand on GitHub and records it. A demo whose deletion
 * succeeded is forgotten. At the end of a creation, ready or failed, its
 * creator gets a push notification; at the end of added extensions or of
 * an update, the person who asked for it.
 */
final class RefreshDemoProgress
{
    public function __construct(
        private readonly GetWorkflowRunProgress $getProgress,
        private readonly RemoveLogo $removeLogo,
        private readonly NotifyDemoFinished $notifyDemoFinished,
        private readonly NotifyDemoExtensionsAdded $notifyExtensionsAdded,
        private readonly NotifyDemoUpdated $notifyDemoUpdated,
    ) {}

    public function handle(Demo $demo, int $runId): void
    {
        $progress = $this->getProgress->handle(
            Repository::ofPlatform(config()->string('demos.repository')),
            $runId,
        );

        if ($demo->status === DemoStatus::Deleting) {
            $this->recordDeletion($demo, $progress->run);

            return;
        }

        if ($demo->status === DemoStatus::AddingExtensions) {
            $this->recordExtensions($demo, $progress->run);

            return;
        }

        if ($demo->status === DemoStatus::Updating) {
            $this->recordUpdate($demo, $progress->run);

            return;
        }

        // A new configuration runs the configure stage only: the others stay as
        // the creation left them.
        $demo->stages = [...($demo->stages ?? []), ...$this->stages($progress->jobs)];
        $wasCreating = $demo->status === DemoStatus::Creating;

        if ($progress->run->isCompleted()) {
            $succeeded = $progress->run->succeeded();

            if ($demo->status === DemoStatus::Configuring) {
                // The demo is there either way: only the password is in doubt.
                $demo->status = DemoStatus::Ready;
                $demo->failure = $succeeded ? null : DemoFailure::Configuration;
            } else {
                $demo->status = $succeeded ? DemoStatus::Ready : DemoStatus::Failed;
                $demo->failure = $succeeded ? null : DemoFailure::Workflow;
            }
        }

        $demo->save();

        if ($wasCreating && $demo->status !== DemoStatus::Creating) {
            $this->notifyDemoFinished->handle($demo);
        }
    }

    private function recordDeletion(Demo $demo, WorkflowRun $run): void
    {
        if (! $run->isCompleted()) {
            return;
        }

        if ($run->succeeded()) {
            $demo->delete();
            $this->removeLogo->handle($demo);
        } else {
            $demo->update(['status' => DemoStatus::Failed, 'failure' => DemoFailure::Deletion]);
        }
    }

    /**
     * The demo is ready either way. Only once the run succeeded do the
     * extensions join its list; a failure keeps them to launch again.
     */
    private function recordExtensions(Demo $demo, WorkflowRun $run): void
    {
        if (! $run->isCompleted()) {
            return;
        }

        $succeeded = $run->succeeded();

        if ($succeeded) {
            $demo->addExtensions($demo->pending_extensions ?? []);
        }

        $demo->update([
            'status' => DemoStatus::Ready,
            'failure' => $succeeded ? null : DemoFailure::Extensions,
            'pending_extensions' => $succeeded ? null : $demo->pending_extensions,
        ]);

        $this->notifyExtensionsAdded->handle($demo, $succeeded);
    }

    /**
     * The demo is ready either way: in its new version, or put back in its
     * former one by the workflow.
     */
    private function recordUpdate(Demo $demo, WorkflowRun $run): void
    {
        if (! $run->isCompleted()) {
            return;
        }

        $succeeded = $run->succeeded();

        $demo->update([
            'status' => DemoStatus::Ready,
            'failure' => $succeeded ? null : DemoFailure::Update,
            'core_version' => $succeeded ? $demo->pending_version : $demo->core_version,
            'pending_version' => $succeeded ? null : $demo->pending_version,
        ]);

        $this->notifyDemoUpdated->handle($demo, $succeeded);
    }

    /**
     * The state of each stage GitHub has reached. A job that calls a reusable
     * workflow is named "deploy / deploy": its own name comes first.
     *
     * @param  list<WorkflowJob>  $jobs
     * @return array<string, array{status: string, started_at: string|null, completed_at: string|null}>
     */
    private function stages(array $jobs): array
    {
        $stages = [];

        foreach ($jobs as $job) {
            $stage = DemoStage::tryFrom(Str::before($job->name, ' / '));

            if ($stage !== null) {
                $stages[$stage->value] = [
                    'status' => DemoStageStatus::ofJob($job)->value,
                    'started_at' => $job->startedAt?->toIso8601String(),
                    'completed_at' => $job->completedAt?->toIso8601String(),
                ];
            }
        }

        return $stages;
    }
}
