<?php

namespace App\Http\Middleware;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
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
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $user = $request->user();
        $boardPermissions = $user && Schema::hasTable('permission_role')
            ? $user->boardPermissionKeys()
            : [];
        $canViewNotifications = in_array('notifications.view', $boardPermissions, true);

        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'auth' => [
                'user' => $user,
            ],
            'boardPermissions' => $boardPermissions,
            'unreadBoardNotifications' => $user && Schema::hasTable('notifications')
                ? $user->unreadNotifications()->count()
                : 0,
            'recentBoardNotifications' => $user && $canViewNotifications && Schema::hasTable('notifications')
                ? $user->notifications()
                    ->latest()
                    ->limit(5)
                    ->get(['id', 'data', 'read_at', 'created_at'])
                : [],
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
        ];
    }
}
