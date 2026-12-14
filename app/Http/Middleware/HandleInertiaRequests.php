<?php

namespace App\Http\Middleware;

use App\Services\RegistrationService;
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
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'auth' => [
                'user' => $request->user(),
                'role' => $request->user()?->role?->name,
            ],
            'pending_registrations_count' => $this->pendingRegistrationsCount($request),
            'notifications' => fn () => $request->user()
                ? $request->user()->notifications()->latest()->take(5)->get()
                : [],
            'unread_notifications_count' => fn () => $request->user()
                ? $request->user()->unreadNotifications()->count()
                : 0,
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
            'flash' => fn () => [
                'success' => session('success'),
                'error' => session('error'),
            ],
        ];
    }

    /**
     * The number of pending registrations visible to the current user,
     * shared so the sidebar can display a badge. Guests and employees
     * never see a count.
     */
    private function pendingRegistrationsCount(Request $request): int
    {
        $user = $request->user();

        if ($user === null || (! $user->isSuperAdmin() && ! $user->isAdmin())) {
            return 0;
        }

        return app(RegistrationService::class)->pendingCount($user);
    }
}
