<?php

namespace App\Http\Controllers;

use App\Actions\GitHub\ListMergeDecisions;
use App\Http\Resources\AutoMergeDecisionResource;
use App\Jobs\MergeFixesInBackground;
use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The automatic merge of Dependabot's fixes, for people with the
 * repositories.manage permission (administrators).
 */
final class AutoMergeController extends Controller
{
    /**
     * The latest decisions, and whether a check is running.
     */
    public function index(ListMergeDecisions $listDecisions, Cache $cache): Response
    {
        return Inertia::render('AutoMerge/Index', [
            'decisions' => fn () => AutoMergeDecisionResource::collection($listDecisions->handle()),
            'running' => fn (): bool => $cache->has(MergeFixesInBackground::RUNNING_KEY),
        ]);
    }

    /**
     * Queue a check: its decisions show on the page.
     */
    public function check(Cache $cache): RedirectResponse
    {
        if (! $cache->add(MergeFixesInBackground::RUNNING_KEY, true, MergeFixesInBackground::RUNNING_SECONDS)) {
            Inertia::flash('error', __('auto_merge.flash.already_running'));

            return to_route('auto-merge.index');
        }

        MergeFixesInBackground::dispatch();

        Inertia::flash('success', __('auto_merge.flash.queued'));

        return to_route('auto-merge.index');
    }
}
