<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Deduplication\Infrastructure\Models\JobClusterRecord;
use App\Modules\Matching\Application\CreatePreset;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Tests\Support\RecordsListings;
use Tests\TestCase;

/**
 * The main navigation is a shared prop, and a page prop replaces a shared prop
 * of the same name. Pages keep their own `urls` for their own actions, so the
 * navigation lives under `nav`. This renders every kind of page and checks
 * that the navigation reaches each of them intact, which each page's own tests
 * cannot see because they look at the props of one page at a time.
 */
class SharedNavigationTest extends TestCase
{
    use RecordsListings, RefreshDatabase;

    private const NAV = [
        'dashboard' => '/',
        'sources' => '/operations/sources',
        'feed' => '/feed',
        'applications' => '/applications',
        'applicationKit' => '/applications/kit',
        'analytics' => '/analytics',
        'duplicates' => '/duplicates',
        'listings' => '/listings',
        'presets' => '/presets',
        'notifications' => '/notifications',
        'summaries' => '/summaries',
        'quarantine' => '/operations/quarantine',
        'settings' => '/settings',
        'blockedCompanies' => '/settings/blocked-companies',
        'people' => '/people',
        'account' => '/account',
        'logout' => '/logout',
        'login' => '/login',
    ];

    /**
     * @return array<string, string> page name => url
     */
    private function pages(): array
    {
        $this->assertSame(0, Artisan::call('taxonomy:sync'));
        $this->setUpListings();
        config(['sift.admin.email' => 'admin@sift.test']);
        $admin = User::factory()->admin()->create(['email' => 'admin@sift.test']);
        $this->actingAs($admin);

        $version = app(CreatePreset::class)($admin->tenant_id, $admin->id, [
            'name' => 'PHP backend',
            'roles' => ['backend'],
            'skills' => ['requiredAny' => ['php']],
            'unknownPolicies' => ['salary' => 'allow', 'seniority' => 'allow', 'workMode' => 'allow', 'contract' => 'allow', 'location' => 'allow'],
        ]);
        $this->record($this->newRun());
        $cluster = JobClusterRecord::query()->firstOrFail()->id;

        return [
            'dashboard' => route('dashboard'),
            'feed' => route('feed.index'),
            'applications' => route('applications.index'),
            'analytics' => route('analytics.index'),
            'duplicates' => route('duplicates.index'),
            'vacancy' => route('clusters.show', $cluster),
            'presets' => route('presets.index'),
            'new preset' => route('presets.create'),
            'preset' => route('presets.show', $version->presetId),
            'new version' => route('presets.versions.create', $version->presetId),
            'listings' => route('listings.index'),
            'notifications' => route('notifications.index'),
            'summaries' => route('summaries.index'),
            'sources' => route('operations.sources.index'),
            'quarantine' => route('operations.quarantine.index'),
            'settings' => route('settings.index'),
        ];
    }

    public function test_every_page_receives_the_complete_main_navigation(): void
    {
        foreach ($this->pages() as $name => $url) {
            $props = $this->get($url)->assertOk()->inertiaProps();

            $this->assertSame(self::NAV, $props['nav'] ?? null, $name);
        }
    }
}
