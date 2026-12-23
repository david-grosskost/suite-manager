<?php

namespace App\Http\Middleware;

use App\Enums\PermissionName;
use App\Models\Demo;
use App\Models\User;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default: the signed-in user and
     * what they may do (the sidebar shows only what they can open).
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $user = $request->user();

        return [
            ...parent::share($request),
            // Shown at the bottom of the menu (config/app.php, release-please).
            'version' => config('app.version'),
            'auth' => [
                'user' => $user instanceof User ? [
                    'name' => $user->name,
                    'email' => $user->email,
                    'role' => $user->role()?->label(),
                ] : null,
                'can' => [
                    'view_demos' => $user instanceof User && $user->can('viewAny', Demo::class),
                    'view_clients' => $user instanceof User && $user->hasPermission(PermissionName::ViewClients),
                    'create_demos' => $user instanceof User && $user->hasPermission(PermissionName::CreateDemos),
                    'manage_users' => $user instanceof User && $user->hasPermission(PermissionName::ManageUsers),
                    'manage_servers' => $user instanceof User && $user->hasPermission(PermissionName::ManageServers),
                    'view_monitoring' => $user instanceof User && $user->hasPermission(PermissionName::ViewMonitoring),
                    'manage_extensions' => $user instanceof User && $user->hasPermission(PermissionName::ManageExtensions),
                    'manage_repositories' => $user instanceof User && $user->hasPermission(PermissionName::ManageRepositories),
                    'manage_sales_account' => $user instanceof User && $user->hasPermission(PermissionName::ManageSalesAccount),
                ],
            ],
        ];
    }
}
