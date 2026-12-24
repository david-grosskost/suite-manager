<?php

namespace App\Policies;

use App\Enums\DemoFailure;
use App\Enums\DemoStatus;
use App\Enums\PermissionName;
use App\Models\Client;
use App\Models\Demo;
use App\Models\User;

/**
 * People see and act on their own demos (demos.view-own) or on all of them
 * (demos.view-all).
 */
final class DemoPolicy
{
    /**
     * See the demos list (Demo::visibleTo() keeps the ones they may see).
     */
    public function viewAny(User $actor): bool
    {
        return $actor->hasPermission([PermissionName::ViewOwnDemos, PermissionName::ViewAllDemos]);
    }

    /**
     * Follow a demo.
     */
    public function view(User $actor, Demo $demo): bool
    {
        return $actor->hasPermission(PermissionName::ViewAllDemos)
            || ($actor->hasPermission(PermissionName::ViewOwnDemos) && $demo->user_id === $actor->id);
    }

    /**
     * Create a demo for a prospect.
     */
    public function create(User $actor): bool
    {
        return $actor->hasPermission(PermissionName::CreateDemos);
    }

    /**
     * Launch again a creation that failed.
     */
    public function retry(User $actor, Demo $demo): bool
    {
        return $this->create($actor) && $this->view($actor, $demo)
            && $demo->status === DemoStatus::Failed && $demo->failure !== DemoFailure::Deletion;
    }

    /**
     * Pass a ready demo to production (« Passer en prod »): its client gets
     * a repository, then a production.
     */
    public function promote(User $actor, Demo $demo): bool
    {
        return $actor->hasPermission(PermissionName::CreateClients) && $this->view($actor, $demo)
            && $demo->status === DemoStatus::Ready
            // Once: a demo passed to production is a client's now.
            && $demo->promoted_at === null;
    }

    /**
     * Give the prospect of a ready demo a new single-use password: for the
     * people who create demos.
     */
    public function renewProspectPassword(User $actor, Demo $demo): bool
    {
        return $this->create($actor) && $this->view($actor, $demo) && $demo->status === DemoStatus::Ready;
    }

    /**
     * Add extensions to a ready demo (« Ajouter des extensions »): one run at
     * a time (a demo at work is not ready). Not once it goes to production:
     * « Passer en prod » takes its list when the client is initialized.
     */
    public function addExtensions(User $actor, Demo $demo): bool
    {
        return $actor->hasPermission(PermissionName::AddDemoExtensions) && $this->view($actor, $demo)
            && $this->isOpenToChanges($demo);
    }

    /**
     * Update a ready demo to a newer version of the core (« Mettre à jour »),
     * under the same conditions: one run at a time, not once it goes to
     * production.
     */
    public function update(User $actor, Demo $demo): bool
    {
        return $actor->hasPermission(PermissionName::UpdateDemos) && $this->view($actor, $demo)
            && $this->isOpenToChanges($demo);
    }

    /**
     * Launch again, with the same extensions, an addition that failed.
     */
    public function retryExtensions(User $actor, Demo $demo): bool
    {
        return $this->addExtensions($actor, $demo)
            && $demo->failure === DemoFailure::Extensions
            && $demo->pending_extensions !== null;
    }

    /**
     * Delete a demo and its data, once nothing else is at work on it. A
     * missing demo is already gone: it is only taken off the list (forget).
     */
    public function delete(User $actor, Demo $demo): bool
    {
        return $actor->hasPermission(PermissionName::DeleteDemos) && $this->view($actor, $demo)
            && ! $demo->isInProgress() && $demo->status !== DemoStatus::Missing;
    }

    /**
     * Take a missing demo off the list, with no workflow.
     */
    public function forget(User $actor, Demo $demo): bool
    {
        return $actor->hasPermission(PermissionName::DeleteDemos) && $this->view($actor, $demo)
            && $demo->status === DemoStatus::Missing;
    }

    /**
     * The mailbox of a ready demo they see, with its password
     * (demos.mailbox): the salesperson hands it to the prospect.
     */
    public function viewMailbox(User $actor, Demo $demo): bool
    {
        return $actor->hasPermission(PermissionName::ViewDemoMailbox)
            && $this->view($actor, $demo)
            && $demo->status === DemoStatus::Ready;
    }

    /**
     * Open the phpMyAdmin of a ready demo they see (demos.open-database).
     */
    public function openDatabase(User $actor, Demo $demo): bool
    {
        return $actor->hasPermission(PermissionName::OpenDemoDatabase)
            && $this->view($actor, $demo)
            && $demo->status === DemoStatus::Ready;
    }

    /**
     * « Installer en local »: the command copying a ready demo they see to
     * their own computer (local-install).
     */
    public function installLocally(User $actor, Demo $demo): bool
    {
        return $actor->hasPermission(PermissionName::LocalInstall)
            && $this->view($actor, $demo)
            && $demo->status === DemoStatus::Ready;
    }

    /**
     * Open the run on GitHub: for the people who see every demo.
     */
    public function viewRun(User $actor, Demo $demo): bool
    {
        return $actor->hasPermission(PermissionName::ViewAllDemos);
    }

    /**
     * Whether nothing is at work on the demo, and « Passer en prod » not begun.
     */
    private function isOpenToChanges(Demo $demo): bool
    {
        return $demo->status === DemoStatus::Ready
            && $demo->promoted_at === null
            && ! Client::query()->where('demo_id', $demo->id)->exists();
    }
}
