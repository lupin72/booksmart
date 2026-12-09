<?php

namespace App\Http\Middleware;

use App\Identity\Read\WorkspaceMemberships;
use App\Identity\Read\WorkspaceSummary;
use App\Identity\Registration;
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
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $user = $request->user();
        $workspaces = $user instanceof User ? app(WorkspaceMemberships::class)->of($user) : [];

        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'auth' => [
                'user' => $request->user(),
            ],
            'canRegister' => fn () => app(Registration::class)->isOpen(),
            'workspaces' => $workspaces,
            'currentWorkspace' => array_find($workspaces, fn (WorkspaceSummary $workspace) => $workspace->current),
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
            'broadcasting' => $this->broadcasting($request),
        ];
    }

    /**
     * Where the browser listens for live updates (Reverb), or null when the
     * installation does not broadcast and pages poll instead.
     *
     * @return array{key: string, host: string, port: int, scheme: string}|null
     */
    private function broadcasting(Request $request): ?array
    {
        if (config('broadcasting.default') !== 'reverb') {
            return null;
        }

        $host = config('broadcasting.connections.reverb.browser.host');

        return [
            'key' => config()->string('broadcasting.connections.reverb.key'),
            'host' => is_string($host) && $host !== '' ? $host : $request->getHost(),
            'port' => config()->integer('broadcasting.connections.reverb.browser.port'),
            'scheme' => config()->string('broadcasting.connections.reverb.browser.scheme'),
        ];
    }
}
