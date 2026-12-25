<?php

namespace App\Http\Middleware;

use App\Modules\Workflow\Application\ReadApplicationKit;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /** The pages that record an application or show the saved answers. */
    private const KIT_ROUTES = ['feed.*', 'clusters.*', 'applications.*', 'listings.show'];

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
     * Only the id, name, email, timezone and role of the signed-in user are exposed to the browser.
     * The role hides what the server would refuse anyway. The timezone lets pages show times in the user's zone. The urls come from the server's
     * named routes, so the frontend never hard-codes a path it could get wrong.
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
            'appName' => config('app.name'),
            'nav' => [
                'dashboard' => route('dashboard', absolute: false),
                'sources' => route('operations.sources.index', absolute: false),
                'feed' => route('feed.index', absolute: false),
                'applications' => route('applications.index', absolute: false),
                'applicationKit' => route('applications.kit.index', absolute: false),
                'analytics' => route('analytics.index', absolute: false),
                'duplicates' => route('duplicates.index', absolute: false),
                'listings' => route('listings.index', absolute: false),
                'presets' => route('presets.index', absolute: false),
                'notifications' => route('notifications.index', absolute: false),
                'summaries' => route('summaries.index', absolute: false),
                'quarantine' => route('operations.quarantine.index', absolute: false),
                'settings' => route('settings.index', absolute: false),
                'blockedCompanies' => route('settings.blocked-companies.index', absolute: false),
                'people' => route('people.index', absolute: false),
                'account' => route('account.show', absolute: false),
                'logout' => route('logout', absolute: false),
                'login' => route('login.store', absolute: false),
            ],
            'auth' => [
                'user' => $user === null ? null : [
                    'id' => $user->getKey(),
                    'name' => $user->name,
                    'email' => $user->email,
                    'timezone' => $user->timezone,
                    'isAdmin' => $user->isAdmin(),
                ],
            ],
            // The user's own CVs and answers, for the pages with an application form or copy buttons.
            'kit' => fn (): ?array => $user !== null && $request->routeIs(...self::KIT_ROUTES)
                ? app(ReadApplicationKit::class)((string) $user->getKey())->toArray()
                : null,
            'flash' => [
                'success' => fn (): mixed => $request->session()->get('success'),
                'error' => fn (): mixed => $request->session()->get('error'),
                // The vacancies whose last move can be taken back, and where to ask for it.
                'undo' => fn (): ?array => ($clusters = $request->session()->get('undo')) === null
                    ? null
                    : ['url' => route('workflow.undo', absolute: false), 'clusters' => $clusters],
            ],
        ];
    }
}
