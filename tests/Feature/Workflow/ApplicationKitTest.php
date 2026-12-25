<?php

namespace Tests\Feature\Workflow;

use App\Models\User;
use App\Modules\Deduplication\Application\MergeClusters;
use App\Modules\Deduplication\Domain\MergeOrigin;
use App\Modules\Deduplication\Infrastructure\Models\JobClusterRecord;
use App\Modules\Listings\Infrastructure\Models\SourceListing;
use App\Modules\Workflow\Application\ExportPersonalWorkflow;
use App\Modules\Workflow\Application\ManageCvs;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpFoundation\Response;
use Tests\Support\RecordsListings;
use Tests\TestCase;

/**
 * What the user applies with: CV versions, saved answers and their own copy of
 * each ad they applied to.
 */
class ApplicationKitTest extends TestCase
{
    use RecordsListings, RefreshDatabase;

    /** Bytes that are not valid UTF-8, as in any real PDF. */
    private const PDF = "%PDF-1.7\n\x00\xFF\xFE\\binary'\x80";

    private const PROSE = 'You will build the payments platform.';

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
        $this->setUpListings();
        CarbonImmutable::setTestNow($this->clock->now());
        $this->assertSame(0, Artisan::call('taxonomy:sync'));
        $this->user = User::factory()->create();
        $this->actingAs($this->user);
    }

    public function test_a_cv_comes_back_as_the_same_file_and_always_as_a_download(): void
    {
        $id = $this->cv('Backend', $this->pdf('Życiorys/2026 "final".pdf'));

        $response = $this->get(route('applications.kit.cvs.file', $id))->assertOk();

        $this->assertSame(self::PDF, $response->streamedContent());
        $response->assertHeader('Content-Type', 'application/pdf')->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertStringStartsWith('attachment;', (string) $response->headers->get('Content-Disposition'));
    }

    public function test_a_cv_needs_no_file(): void
    {
        $id = $this->cv('Paper version');

        $this->get(route('applications.kit.cvs.file', $id))->assertNotFound();
        $this->get(route('applications.kit.index'))->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Applications/Kit')->where('cvs.0.name', 'Paper version')->where('cvs.0.urls.file', null));
    }

    #[DataProvider('refusedFiles')]
    public function test_only_a_pdf_of_at_most_5_mb_is_stored(UploadedFile $file): void
    {
        $this->post(route('applications.kit.cvs.store'), ['name' => 'Backend', 'file' => $file]);

        $this->assertTrue(session()->has('errors') || session()->has('error'));
        $this->assertSame(0, DB::table('user_cvs')->count());
    }

    /**
     * @return array<string, array{UploadedFile}>
     */
    public static function refusedFiles(): array
    {
        return [
            'a web page named pdf' => [UploadedFile::fake()->createWithContent('cv.pdf', '<html><script>alert(1)</script></html>')],
            'a pdf type without pdf content' => [UploadedFile::fake()->create('cv.pdf', 10, 'application/pdf')],
            'too large' => [UploadedFile::fake()->create('cv.pdf', 5121, 'application/pdf')],
        ];
    }

    public function test_a_cv_that_was_sent_keeps_its_file_and_is_only_no_longer_offered(): void
    {
        $sent = $this->cv('Backend', $this->pdf());
        $unused = $this->cv('Old');
        $cluster = $this->vacancy('offer-1');
        $this->apply($cluster, ['cv_id' => $sent])->assertSessionHas('success');

        $this->put(route('applications.kit.cvs.update', $sent), ['name' => 'Backend 2026', 'file' => $this->pdf()])->assertSessionHas('error');
        $this->put(route('applications.kit.cvs.update', $sent), ['name' => 'Backend 2026'])->assertSessionHas('success');
        $this->delete(route('applications.kit.cvs.destroy', $sent));
        $this->delete(route('applications.kit.cvs.destroy', $unused));

        $this->assertSame(['Backend 2026'], DB::table('user_cvs')->pluck('name')->all());
        $this->assertSame([], $this->offered());
        $this->get(route('applications.kit.cvs.file', $sent))->assertOk();
        $this->get(route('clusters.show', $cluster))->assertInertia(fn (AssertableInertia $page) => $page->where('workflow.cv.name', 'Backend 2026'));

        $this->post(route('applications.kit.cvs.offer', $sent));
        $this->assertSame(['Backend 2026'], $this->offered());
    }

    public function test_the_number_of_cvs_is_limited(): void
    {
        for ($i = 0; $i < ManageCvs::MAX_CVS; $i++) {
            $this->cv("CV {$i}");
        }

        $this->post(route('applications.kit.cvs.store'), ['name' => 'One more'])->assertSessionHas('error');
        $this->assertSame(ManageCvs::MAX_CVS, DB::table('user_cvs')->count());
    }

    public function test_the_last_cv_used_is_proposed_for_the_next_application(): void
    {
        $backend = $this->cv('Backend');
        $lead = $this->cv('Lead');
        $this->get(route('applications.kit.index'))->assertInertia(fn (AssertableInertia $page) => $page->where('kit.defaultCvId', null));

        $this->apply($this->vacancy('offer-1'), ['cv_id' => $lead]);
        $this->clock->travelTo('2026-12-12 12:00:00');
        $this->post(route('applications.store'), $this->manual(['cv_id' => $backend]))->assertSessionHas('success');

        $this->get(route('applications.kit.index'))->assertInertia(fn (AssertableInertia $page) => $page->where('kit.defaultCvId', $backend));
    }

    public function test_the_cv_of_an_application_can_be_corrected_but_only_for_an_application(): void
    {
        $cv = $this->cv('Backend');
        $applied = $this->vacancy('offer-1');
        $untouched = $this->vacancy('offer-2');
        $this->apply($applied);

        $this->put(route('workflow.cv', $applied), ['cv_id' => $cv])->assertSessionHas('success');
        $this->put(route('workflow.cv', $untouched), ['cv_id' => $cv])->assertNotFound();
        $this->post(route('workflow.status', $untouched), ['status' => 'saved', 'cv_id' => $cv])->assertSessionHas('error');

        $this->assertSame([$applied => $cv], DB::table('user_job_states')->pluck('cv_id', 'cluster_id')->all());

        $this->put(route('workflow.cv', $applied), ['cv_id' => null]);
        $this->assertNull(DB::table('user_job_states')->value('cv_id'));
    }

    public function test_moving_an_application_on_keeps_its_cv(): void
    {
        $cv = $this->cv('Backend');
        $cluster = $this->vacancy('offer-1');
        $this->apply($cluster, ['cv_id' => $cv]);
        $this->post(route('applications.store'), $this->manual(['cv_id' => $cv]));
        $manual = (string) DB::table('user_external_applications')->value('id');

        $this->post(route('workflow.status', $cluster), ['status' => 'interviewing']);
        $this->put(route('workflow.follow-up', $cluster), ['follow_up_on' => '2026-12-20']);
        $this->post(route('applications.stage', $manual), ['status' => 'offer']);
        $this->put(route('applications.follow-up', $manual), ['follow_up_on' => '2026-12-20']);

        $this->assertSame($cv, DB::table('user_job_states')->value('cv_id'));
        $this->assertSame($cv, DB::table('user_external_applications')->value('cv_id'));
    }

    public function test_results_count_replies_and_interviews_an_application_reached_before_it_ended(): void
    {
        $backend = $this->cv('Backend');
        $lead = $this->cv('Lead');
        $this->cv('Never sent');

        $this->siftApplication('offer-1', $backend, []);
        $this->siftApplication('offer-2', $backend, ['rejected']);
        $this->siftApplication('offer-3', $backend, ['interviewing', 'rejected', 'archived']);
        $this->siftApplication('offer-4', null, ['interviewing']);
        $this->manualApplication($backend, ['interviewing', 'rejected']);
        $this->manualApplication($lead, ['interviewing', 'applied']);
        $this->manualApplication($lead, ['withdrawn']);

        $this->get(route('applications.index'))->assertInertia(fn (AssertableInertia $page) => $page->where('cvResults', [
            ['id' => $backend, 'name' => 'Backend', 'sent' => 4, 'replies' => 3, 'interviews' => 2],
            ['id' => $lead, 'name' => 'Lead', 'sent' => 2, 'replies' => 0, 'interviews' => 0],
        ]));
    }

    public function test_answers_are_saved_changed_and_deleted_and_reach_every_page(): void
    {
        $this->post(route('applications.kit.answers.store'), ['label' => 'Notice period', 'body' => "One month.\nFrom the 1st."])->assertSessionHas('success');
        $id = (string) DB::table('user_saved_answers')->value('id');

        $this->put(route('applications.kit.answers.update', $id), ['label' => 'Notice', 'body' => 'Two weeks.'])->assertSessionHas('success');
        $this->get(route('feed.index'))->assertInertia(fn (AssertableInertia $page) => $page
            ->where('kit.answers', [['id' => $id, 'label' => 'Notice', 'body' => 'Two weeks.']]));

        $this->post(route('applications.kit.answers.store'), ['label' => 'Empty', 'body' => '  '])->assertSessionHasErrors('body');
        $this->delete(route('applications.kit.answers.destroy', $id))->assertSessionHas('success');
        $this->assertSame(0, DB::table('user_saved_answers')->count());
    }

    public function test_applying_keeps_a_copy_of_the_ad_that_outlives_its_stored_text(): void
    {
        $cluster = $this->vacancy('offer-1');
        $this->apply($cluster);
        $this->assertSame(0, Artisan::call('sources:revoke', ['source' => $this->source->code, '--reason' => 'Terms changed', '--force' => true]));
        $this->clock->travelTo('2027-12-11 12:00:00');
        $this->assertSame(0, Artisan::call('retention:purge'));
        $this->assertSame(0, DB::table('listing_snapshots')->whereNotNull('description')->count());

        $this->get(route('clusters.show', $cluster))->assertInertia(fn (AssertableInertia $page) => $page
            ->where('keptAd.description', self::PROSE)
            ->where('keptAd.title', 'Senior PHP Developer')
            ->where('keptAd.company', 'Acme Sp. z o.o.')
            ->where('keptAd.externalUrl', 'https://jobs.example.test/offer-1')
            ->has('keptAd.salaries.0.formatted')
            ->has('keptAd.skills', 2)
            ->missing('workflow.keptAd'));
    }

    public function test_saving_a_vacancy_keeps_no_copy(): void
    {
        $this->post(route('workflow.status', $this->vacancy('offer-1')), ['status' => 'saved']);

        $this->assertSame(0, DB::table('user_kept_ads')->count());
    }

    public function test_earlier_applications_get_a_copy_once_and_only_while_the_text_is_there(): void
    {
        $cluster = $this->vacancy('offer-1');
        $expired = $this->vacancy('offer-2');
        $this->apply($cluster);
        $this->apply($expired);
        DB::table('user_kept_ads')->delete();
        DB::table('listing_snapshots')->where('source_listing_id', $this->listingId('offer-2'))->update(['description' => null]);

        Artisan::call('workflow:keep-ads');
        $this->assertStringContainsString('Kept 1 ads.', Artisan::output());
        $this->assertSame([$cluster => self::PROSE], DB::table('user_kept_ads')->pluck('description', 'cluster_id')->all());

        Artisan::call('workflow:keep-ads');
        $this->assertStringContainsString('Kept 0 ads.', Artisan::output());
    }

    public function test_a_merge_carries_the_cv_and_the_kept_ad_to_the_vacancy_that_stays(): void
    {
        $cv = $this->cv('Backend');
        $survivor = $this->vacancy('offer-1', ['title' => 'PHP Engineer', 'normalizedTitle' => 'php engineer']);
        $absorbed = $this->vacancy('offer-2');
        $this->post(route('workflow.status', $survivor), ['status' => 'saved']);
        $this->apply($absorbed, ['cv_id' => $cv]);

        app(MergeClusters::class)($survivor, $absorbed, MergeOrigin::Manual, 'Same job', $this->user->id);

        $this->assertSame([$survivor => $cv], DB::table('user_job_states')->pluck('cv_id', 'cluster_id')->all());
        $this->assertSame([$survivor => 'Senior PHP Developer'], DB::table('user_kept_ads')->pluck('title', 'cluster_id')->all());
    }

    public function test_the_personal_export_carries_the_kit(): void
    {
        $cv = $this->cv('Backend', $this->pdf());
        $this->post(route('applications.kit.answers.store'), ['label' => 'Rate', 'body' => 'Ask me']);
        $this->apply($this->vacancy('offer-1'), ['cv_id' => $cv]);

        $export = app(ExportPersonalWorkflow::class)($this->user->id);

        $this->assertSame($cv, $export['states'][0]['cvId']);
        $this->assertSame(['Backend'], array_column($export['cvs'], 'name'));
        $this->assertSame([['label' => 'Rate', 'body' => 'Ask me']], $export['answers']);
        $this->assertSame([self::PROSE], array_column($export['keptAds'], 'description'));
    }

    /**
     * @return list<string> the names of the CVs the application forms offer
     */
    private function offered(): array
    {
        /** @var array{props: array{kit: array{cvs: list<array{id: string, name: string}>}}} $page */
        $page = $this->get(route('applications.index'))->viewData('page');

        return array_column($page['props']['kit']['cvs'], 'name');
    }

    private function pdf(string $name = 'cv.pdf'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, self::PDF);
    }

    private function cv(string $name, ?UploadedFile $file = null): string
    {
        $this->post(route('applications.kit.cvs.store'), ['name' => $name, 'file' => $file])->assertSessionHas('success');

        return (string) DB::table('user_cvs')->where('name', $name)->value('id');
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function vacancy(string $externalId, array $overrides = []): string
    {
        $this->record($this->newRun(), [
            'externalId' => $externalId,
            'canonicalUrl' => "https://jobs.example.test/{$externalId}",
            'employerName' => $externalId === 'offer-1' ? 'Acme Sp. z o.o.' : "Employer of {$externalId}",
            'description' => self::PROSE,
            ...$overrides,
        ]);

        return JobClusterRecord::query()->where('representative_listing_id', $this->listingId($externalId))->sole()->id;
    }

    private function listingId(string $externalId): string
    {
        return SourceListing::query()->where('external_id', $externalId)->sole()->id;
    }

    /**
     * @param  array<string, mixed>  $fields
     * @return TestResponse<Response>
     */
    private function apply(string $clusterId, array $fields = []): TestResponse
    {
        return $this->post(route('workflow.status', $clusterId), ['status' => 'applied', ...$fields]);
    }

    /**
     * @param  list<string>  $stages  after Applied
     */
    private function siftApplication(string $externalId, ?string $cv, array $stages): void
    {
        $cluster = $this->vacancy($externalId);
        $this->apply($cluster, ['cv_id' => $cv]);

        foreach ($stages as $stage) {
            $this->post(route('workflow.status', $cluster), ['status' => $stage])->assertSessionHas('success');
        }
    }

    /**
     * @param  list<string>  $stages  after Applied
     */
    private function manualApplication(string $cv, array $stages): void
    {
        $this->post(route('applications.store'), $this->manual(['cv_id' => $cv]))->assertSessionHas('success');
        $id = (string) DB::table('user_external_applications')->orderByDesc('id')->value('id');

        foreach ($stages as $stage) {
            $this->post(route('applications.stage', $id), ['status' => $stage])->assertSessionHas('success');
        }
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function manual(array $overrides = []): array
    {
        return ['company' => 'Elsewhere', 'title' => 'Engineer', 'applied_on' => '2026-12-01', 'status' => 'applied', ...$overrides];
    }
}
