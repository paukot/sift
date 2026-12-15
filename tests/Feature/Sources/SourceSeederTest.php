<?php

namespace Tests\Feature\Sources;

use App\Modules\Sources\Application\Contracts\SourceHttpClientFactory;
use App\Modules\Sources\Application\GetEffectivePolicy;
use App\Modules\Sources\Application\PublishSourcePolicyVersion;
use App\Modules\Sources\Application\SetSourceEnabled;
use App\Modules\Sources\Domain\DenialReason;
use App\Modules\Sources\Domain\Failure\PolicyBlocked;
use App\Modules\Sources\Domain\SourcePolicy;
use App\Modules\Sources\Domain\SourcePolicyStatus;
use App\Modules\Sources\Infrastructure\Models\Source;
use App\Modules\Sources\Infrastructure\Models\SourcePolicyRecord;
use App\Shared\Clock\Clock;
use App\Shared\Http\HostResolver;
use Database\Seeders\SourceSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\FakeHostResolver;
use Tests\Support\FrozenClock;
use Tests\Support\PolicyFixtures;
use Tests\TestCase;

class SourceSeederTest extends TestCase
{
    use RefreshDatabase;

    private const REAL_BOARDS = ['no_fluff_jobs', 'just_join_it', 'the_protocol', 'bulldogjob', 'pracuj_pl'];

    protected function setUp(): void
    {
        parent::setUp();

        $this->app->instance(Clock::class, new FrozenClock('2026-12-11 12:00:00'));
        $this->app->instance(HostResolver::class, new FakeHostResolver);
    }

    /**
     * `db:seed` refuses to run in production, so these tests call the seeder directly.
     */
    private function runSeederDirectly(): void
    {
        $this->app->make(SourceSeeder::class)->setContainer($this->app)();
    }

    private function policyOf(string $code): SourcePolicy
    {
        $policy = $this->app->make(GetEffectivePolicy::class)($code);
        $this->assertNotNull($policy, $code.' has no effective policy');

        return $policy;
    }

    public function test_it_seeds_the_five_boards_disabled_and_under_review_plus_the_fake_source(): void
    {
        $this->seed(SourceSeeder::class);

        $this->assertSame(6, Source::query()->count());

        foreach (['pracuj_pl'] as $code) {
            $source = Source::query()->where('code', $code)->firstOrFail();
            $policy = $this->policyOf($code);

            $this->assertFalse($source->enabled, $code);
            $this->assertSame(SourcePolicyStatus::Reviewing, $source->policy_status, $code);
            $this->assertSame(1, $policy->version, $code);
            $this->assertSame(SourcePolicyStatus::Reviewing, $policy->terms->status, $code);
            $this->assertFalse($policy->terms->permissions->automatedAccess, $code);
            $this->assertSame('owner', $policy->terms->reviewer, $code);
            $this->assertNotNull($policy->terms->termsReviewedAt, $code);
            $this->assertSame('public_list_pages_deferred', $policy->terms->acquisitionMethod, $code);
            $this->assertFalse($policy->terms->permissions->storeDescription, $code);
            $this->assertFalse($policy->terms->permissions->thirdPartyAi, $code);
            $this->assertSame(0, $policy->terms->rawBodyRetentionDays, $code);
            $this->assertSame(2, $policy->terms->requestsPerMinute, $code);
            $this->assertSame(1, $policy->terms->maxConcurrency, $code);
            $this->assertFalse($policy->terms->permissions->allowsMetadata('title'), $code);
            $this->assertSame('Mon-Fri 08:00-18:00 Europe/Warsaw', $policy->terms->pollingWindow?->describe(), $code);
        }

        foreach (['just_join_it', 'no_fluff_jobs', 'bulldogjob', 'the_protocol'] as $restrictedCode) {
            $restrictedSource = Source::query()->where('code', $restrictedCode)->firstOrFail();
            $restrictedPolicy = $this->policyOf($restrictedCode);
            $this->assertFalse($restrictedSource->enabled, $restrictedCode);
            $this->assertSame(SourcePolicyStatus::Restricted, $restrictedSource->policy_status, $restrictedCode);
            $this->assertSame(SourcePolicyStatus::Restricted, $restrictedPolicy->terms->status, $restrictedCode);
            $this->assertTrue($restrictedPolicy->terms->permissions->automatedAccess, $restrictedCode);
            $this->assertSame('owner', $restrictedPolicy->terms->reviewer, $restrictedCode);
            $this->assertNotNull($restrictedPolicy->terms->termsReviewedAt, $restrictedCode);
            $this->assertFalse($restrictedPolicy->terms->permissions->storeDescription, $restrictedCode);
            $this->assertFalse($restrictedPolicy->terms->permissions->thirdPartyAi, $restrictedCode);
            $this->assertSame(0, $restrictedPolicy->terms->rawBodyRetentionDays, $restrictedCode);
            $this->assertSame(2, $restrictedPolicy->terms->requestsPerMinute, $restrictedCode);
            $this->assertSame(1, $restrictedPolicy->terms->maxConcurrency, $restrictedCode);
            $this->assertTrue($restrictedPolicy->terms->permissions->allowsMetadata('title'), $restrictedCode);
            $this->assertSame('Mon-Fri 08:00-18:00 Europe/Warsaw', $restrictedPolicy->terms->pollingWindow?->describe(), $restrictedCode);
        }

        $fake = Source::query()->where('code', 'fake_source')->firstOrFail();

        $this->assertNull($this->policyOf('fake_source')->terms->pollingWindow, 'The fake source is unrestricted.');
        $this->assertTrue($fake->enabled);
        $this->assertSame(SourcePolicyStatus::Approved, $fake->policy_status);
        $this->assertSame(['fake-source.test'], $this->policyOf('fake_source')->terms->allowedHosts);
    }

    public function test_the_seeded_policies_carry_the_phase_zero_values(): void
    {
        $this->seed(SourceSeeder::class);

        $noFluff = $this->policyOf('no_fluff_jobs')->terms;
        $this->assertSame('/pl/php', $noFluff->allowedPaths[0]->path);
        $this->assertContains('/api/', $noFluff->forbiddenPaths);
        $this->assertSame('public_list_pages', $noFluff->acquisitionMethod);

        $justJoin = $this->policyOf('just_join_it')->terms;
        $this->assertSame(['justjoin.it', 'public.justjoin.com'], $justJoin->allowedHosts);
        $this->assertSame('/job-offer/*', $justJoin->allowedPaths[2]->path);
        $this->assertSame('public.justjoin.com', $justJoin->allowedPaths[3]->host);
        $this->assertContains('/oferty-pracy/*,*', $justJoin->forbiddenPaths);

        $theProtocol = $this->policyOf('the_protocol')->terms;
        $this->assertSame(['/_next/'], $theProtocol->forbiddenPaths);
        $this->assertSame('reference', $theProtocol->robotsSignals['content_signal']['use'] ?? null);

        $pracuj = $this->policyOf('pracuj_pl')->terms;
        $this->assertSame('/SiteMaps/CurrentOffers/*', $pracuj->allowedPaths[0]->path);
        $this->assertSame('www.pracuj.pl', $pracuj->allowedHosts[0]);

        $this->assertSame('/companies/jobs/s/skills,PHP', $this->policyOf('bulldogjob')->terms->allowedPaths[0]->path);
        $this->assertSame('2027-03-11', $pracuj->nextReviewAt?->format('Y-m-d'));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function realBoards(): array
    {
        return array_combine(self::REAL_BOARDS, array_map(fn (string $code): array => [$code], self::REAL_BOARDS));
    }

    #[DataProvider('realBoards')]
    public function test_a_policy_enforced_request_to_a_real_board_is_denied_with_zero_http_requests(string $code): void
    {
        Http::fake();
        $this->seed(SourceSeeder::class);
        $source = Source::query()->where('code', $code)->firstOrFail();
        $client = $this->app->make(SourceHttpClientFactory::class)->forSource($code);

        $urls = [$source->base_url, $source->base_url.'/'];

        foreach ($this->policyOf($code)->terms->allowedPaths as $allowedPath) {
            $urls[] = 'https://'.$allowedPath->host.str_replace('*', 'x', $allowedPath->path);
        }

        foreach ($urls as $url) {
            try {
                $client->get($url);
                $this->fail('The request to '.$url.' should have been denied.');
            } catch (PolicyBlocked $failure) {
                $expected = in_array($code, ['just_join_it', 'no_fluff_jobs', 'bulldogjob', 'the_protocol'], true)
                    ? DenialReason::SourceDisabled
                    : DenialReason::StatusNotApproved;
                $this->assertSame($expected, $failure->reason, $url);
            }
        }

        Http::assertNothingSent();
    }

    public function test_the_seeded_fake_source_can_be_requested_and_stopped_with_the_kill_switch(): void
    {
        Http::fake(['fake-source.test/*' => Http::response('ok', 200, ['Content-Type' => 'text/plain'])]);
        $this->seed(SourceSeeder::class);
        $client = $this->app->make(SourceHttpClientFactory::class)->forSource('fake_source');

        $this->assertSame(200, $client->get('https://fake-source.test/jobs/fake-001')->status);

        $this->app->make(SetSourceEnabled::class)('fake_source', false);

        try {
            $client->get('https://fake-source.test/jobs/fake-001');
            $this->fail('The disabled source should be blocked.');
        } catch (PolicyBlocked $failure) {
            $this->assertSame(DenialReason::SourceDisabled, $failure->reason);
        }

        Http::assertSentCount(1);
    }

    public function test_seeding_twice_creates_no_new_sources_or_policy_versions(): void
    {
        $this->seed(SourceSeeder::class);
        $this->seed(SourceSeeder::class);

        $this->assertSame(6, Source::query()->count());
        $this->assertSame(6, SourcePolicyRecord::query()->count());
        $this->assertSame(6, SourcePolicyRecord::query()->whereNull('effective_to')->count());
    }

    public function test_reseeding_does_not_change_the_kill_switch(): void
    {
        $this->seed(SourceSeeder::class);
        $this->app->make(SetSourceEnabled::class)('fake_source', false);

        $this->seed(SourceSeeder::class);

        $this->assertFalse(Source::query()->where('code', 'fake_source')->firstOrFail()->enabled);
    }

    public function test_in_local_and_testing_reseeding_publishes_a_new_version_when_the_values_changed(): void
    {
        $this->seed(SourceSeeder::class);
        $this->app->make(PublishSourcePolicyVersion::class)('pracuj_pl', PolicyFixtures::terms(decisionNotes: 'owner edit'));
        $this->assertSame(2, $this->policyOf('pracuj_pl')->version);

        $this->seed(SourceSeeder::class);

        $this->assertSame(3, $this->policyOf('pracuj_pl')->version);
        $this->assertSame(SourcePolicyStatus::Reviewing, $this->policyOf('pracuj_pl')->terms->status);
        $this->assertSame(1, SourcePolicyRecord::query()->whereHas('source', fn ($query) => $query->where('code', 'pracuj_pl'))->whereNull('effective_to')->count());
    }

    public function test_outside_local_and_testing_there_is_no_fake_source_and_a_reviewed_policy_is_kept(): void
    {
        $this->app['env'] = 'production';
        $this->runSeederDirectly();

        $this->assertSame(5, Source::query()->count());
        $this->assertFalse(Source::query()->where('code', 'fake_source')->exists());

        $reviewed = PolicyFixtures::terms(decisionNotes: 'owner approved');
        $this->app->make(PublishSourcePolicyVersion::class)('pracuj_pl', $reviewed);

        $this->runSeederDirectly();

        $policy = $this->policyOf('pracuj_pl');
        $this->assertSame(2, $policy->version);
        $this->assertTrue($policy->terms->equals($reviewed));
    }
}
