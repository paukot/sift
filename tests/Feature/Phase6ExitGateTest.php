<?php

namespace Tests\Feature;

use App\Modules\Deduplication\Infrastructure\Models\JobClusterMemberRecord;
use App\Modules\Listings\Domain\ListingWorkMode;
use App\Modules\Listings\Infrastructure\Models\SourceListing;
use App\Modules\Matching\Application\ActivatePresetVersion;
use App\Modules\Matching\Application\CreatePreset;
use App\Modules\Summaries\Application\Contracts\AiSettingsRepository;
use App\Modules\Summaries\Infrastructure\Models\AiSummaryJobRecord;
use App\Modules\Summaries\Infrastructure\Models\AiSummaryRecord;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia;
use Tests\Support\SummaryFixtures;
use Tests\TestCase;

/**
 * Phase 6 exit gate (docs/10 section 9 & docs/12 section 7):
 * - Invalid schema output never appears as valid.
 * - Disabling Gemini changes no eligibility, score, deduplication or core feed
 *   behavior, and neither does a failing provider.
 * - Only feed vacancies from sources that permit AI are sent, once.
 *
 * Runs the real Gemini adapter over faked HTTP with the fake provider off.
 */
final class Phase6ExitGateTest extends TestCase
{
    use RefreshDatabase;
    use SummaryFixtures;

    private const URL = 'https://generativelanguage.googleapis.com/v1beta/models/gemini-gate:generateContent';

    /** @var list<string> */
    private array $sent = [];

    private int $status = 200;

    private ?string $answer = null;

    protected function setUp(): void
    {
        parent::setUp();

        config(['sift.fakes.gemini' => false, 'sift.ai.api_key' => 'gate-key', 'sift.ai.model' => 'gemini-gate']);
        Http::fake([self::URL => function (Request $request) {
            $this->sent[] = $request->data()['contents'][0]['parts'][0]['text'];

            return Http::response([
                'candidates' => [['finishReason' => 'STOP', 'content' => ['parts' => [['text' => $this->answer ?? $this->validAnswer()]]]]],
                'usageMetadata' => ['promptTokenCount' => 200, 'candidatesTokenCount' => 80],
            ], $this->status);
        }]);

        $this->assertSame(0, Artisan::call('taxonomy:sync'));
        $this->setUpSummaries();
        $this->actingAs($this->owner);

        $preset = app(CreatePreset::class)($this->owner->tenant_id, $this->owner->id, [
            'name' => 'PHP backend',
            'roles' => ['backend'],
            'skills' => ['requiredAny' => ['php'], 'preferred' => ['laravel']],
            'workModes' => ['remote', 'hybrid'],
            'eligibilityThreshold' => 50,
            'notificationThreshold' => 60,
            'unknownPolicies' => ['salary' => 'allow', 'seniority' => 'allow', 'workMode' => 'allow', 'contract' => 'allow', 'location' => 'allow'],
        ]);
        app(ActivatePresetVersion::class)($preset->presetId, $preset->id);

        $this->offer('in-feed', ListingWorkMode::Remote, 'Laravel billing team.');
        $this->offer('not-matching', ListingWorkMode::Onsite, 'Onsite maintenance work.');
    }

    public function test_ai_adds_summaries_for_feed_vacancies_and_changes_nothing_else(): void
    {
        app(AiSettingsRepository::class)->setEnabled($this->owner->id, false);
        $this->sweep();
        $this->assertSame([], $this->sent);
        $before = $this->coreState();

        app(AiSettingsRepository::class)->setEnabled($this->owner->id, true);
        $this->sweep();
        $this->sweep();

        $this->assertCount(1, $this->sent, 'Only the vacancy in the feed is sent, and only once.');
        $this->assertStringContainsString('Laravel billing team.', $this->sent[0]);
        $this->assertSame(1, AiSummaryRecord::query()->count());
        $this->assertSame($before, $this->coreState());
    }

    public function test_a_failing_provider_leaves_the_feed_and_the_vacancy_page_working(): void
    {
        $before = $this->coreState();
        $this->status = 500;

        $this->sweep();

        $this->assertSame($before, $this->coreState());
        $this->get(route('feed.index'))->assertOk();
        $this->assertVacancyShows('pending');
    }

    public function test_schema_invalid_output_is_never_shown_as_a_summary(): void
    {
        $this->answer = '{"summary":"Great job, apply now","confidence":"high"}';

        $this->sweep();

        $this->assertSame(0, AiSummaryRecord::query()->count());
        $this->assertSame('invalid_output', AiSummaryJobRecord::query()->sole()->error_code);
        $this->assertVacancyShows('failed');
    }

    private function assertVacancyShows(string $state): void
    {
        $listingId = SourceListing::query()->where('external_id', 'in-feed')->sole()->id;
        $cluster = JobClusterMemberRecord::query()->where('source_listing_id', $listingId)->sole()->cluster_id;

        $this->get(route('clusters.show', $cluster))->assertInertia(fn (AssertableInertia $page) => $page
            ->where('members.0.ai.state', $state)
            ->where('members.0.ai.summary', null));
    }

    /**
     * Everything AI must not touch: evaluations, clusters and the feed.
     *
     * @return array<string, mixed>
     */
    private function coreState(): array
    {
        return [
            'evaluations' => DB::table('match_evaluations')->orderBy('id')->get()->map(static fn (object $row): array => (array) $row)->all(),
            'members' => DB::table('job_cluster_members')->orderBy('id')->get()->map(static fn (object $row): array => (array) $row)->all(),
            'feed' => DB::table('cluster_feed_items')->orderBy('id')->get()->map(static fn (object $row): array => (array) $row)->all(),
        ];
    }

    private function sweep(): void
    {
        $this->assertSame(0, Artisan::call('summaries:dispatch'));
    }

    private function offer(string $externalId, ListingWorkMode $workMode, string $description): void
    {
        $title = 'Developer '.$externalId;

        $this->describedListing([
            'externalId' => $externalId,
            'canonicalUrl' => 'https://jobs.example.test/offers/'.$externalId,
            'title' => $title,
            'normalizedTitle' => mb_strtolower($title),
            'workMode' => $workMode,
            'description' => $description,
        ]);
    }

    private function validAnswer(): string
    {
        return (string) json_encode([
            'schemaVersion' => 1, 'language' => 'en', 'summary' => 'A billing role.',
            'responsibilities' => [['text' => 'Billing', 'evidence' => ['paragraph:1']]],
            'mustHaveSkills' => [], 'niceToHaveSkills' => [], 'domain' => ['value' => null, 'evidence' => []],
            'teamContext' => [], 'languageRequirements' => [], 'workArrangement' => ['text' => null, 'evidence' => []],
            'compensationFacts' => [], 'recruitmentProcess' => [], 'benefits' => [],
            'concernsOrAmbiguities' => [], 'questionsToAsk' => [], 'unsupportedFields' => [], 'confidence' => 'medium',
        ]);
    }
}
