<?php

namespace Tests\Feature\Analytics;

use App\Models\User;
use App\Modules\Matching\Application\ActivatePresetVersion;
use App\Modules\Matching\Application\CreatePreset;
use App\Modules\Sources\Domain\SourcePolicyStatus;
use App\Modules\Sources\Infrastructure\Models\SourcePolicyRecord;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\AnalyticsFixtures;
use Tests\TestCase;

/**
 * Exports of docs/08, section 9: they respect source policies and never carry a
 * description or a private note.
 */
final class ExportTest extends TestCase
{
    use AnalyticsFixtures;
    use RefreshDatabase;

    private string $presetId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpMarket();
        $preset = app(CreatePreset::class)($this->owner->tenant_id, $this->owner->id, [
            'name' => 'PHP backend',
            'roles' => ['backend'],
            'skills' => ['requiredAny' => ['php']],
            'eligibilityThreshold' => 40,
            'notificationThreshold' => 40,
            'unknownPolicies' => ['salary' => 'allow', 'seniority' => 'allow', 'workMode' => 'allow', 'contract' => 'allow', 'location' => 'allow'],
        ]);
        app(ActivatePresetVersion::class)($preset->presetId, $preset->id);
        $this->presetId = $preset->presetId;
    }

    public function test_a_chart_downloads_as_csv_or_json_with_its_filters(): void
    {
        $this->recordMarket();
        $this->buildFacts();
        $address = ['section' => 'overview', 'chart' => 'deduplication', 'from' => '2026-12-10', 'to' => '2026-12-20'];

        $csv = $this->get(route('analytics.export', $address))->assertOk();
        $csv->assertHeader('Content-Disposition', 'attachment; filename="sift-deduplication-vacancy-2026-12-10-2026-12-20.csv"');
        $this->assertSame("Measure,Value\n\"Active source listings\",3\n\"Active vacancies\",2\n\"Listings per vacancy\",1.5\n", $csv->getContent());

        $this->get(route('analytics.export', [...$address, 'format' => 'json']))
            ->assertOk()
            ->assertJsonPath('filters.from', '2026-12-10')
            ->assertJsonPath('context.basisLabel', 'vacancies')
            ->assertJsonPath('chart.rows.1.value', 2);

        $this->get(route('analytics.export', [...$address, 'chart' => 'nope']))->assertNotFound();
    }

    public function test_the_feed_export_holds_only_what_each_source_policy_allows(): void
    {
        SourcePolicyRecord::query()->where('source_id', $this->boardB->id)->update([
            'metadata_permissions' => json_encode(['title' => 'allowed', 'url' => 'allowed']),
        ]);
        $this->posting('open', $this->source, '2026-12-11', ['externalId' => 'open', 'title' => '=cmd|calc', 'description' => 'Secret description.', 'descriptionHash' => hash('sha256', 'x')]);
        $this->posting('narrow', $this->boardB, '2026-12-11', ['externalId' => 'narrow', 'title' => 'Go Developer', 'normalizedTitle' => 'go developer']);
        $cluster = DB::table('job_cluster_members')->where('source_listing_id', $this->listings['open'])->value('cluster_id');
        $this->post(route('workflow.notes.store', $cluster), ['body' => 'Private note.'])->assertSessionHasNoErrors();

        $rows = array_column($this->get(route('feed.export', ['format' => 'json']))->assertOk()->json(), null, 'source');

        $this->assertSame(['=cmd|calc', 'Acme Sp. z o.o.', 28000], [$rows['Board A']['title'], $rows['Board A']['employer'], $rows['Board A']['salary_up_to']]);
        $this->assertSame([null, null, null], [$rows['Board B']['employer'], $rows['Board B']['salary_up_to'], $rows['Board B']['technologies']]);
        $this->assertStringContainsString('/offers/narrow', $rows['Board B']['url']);

        $csv = (string) $this->get(route('feed.export', ['format' => 'csv']))->assertOk()->getContent();
        $this->assertStringContainsString("'=cmd|calc", $csv);
        $this->assertStringNotContainsString('Secret description.', $csv);
        $this->assertStringNotContainsString('Private note.', $csv);

        // The filters of the address apply to the download too.
        $this->assertCount(1, $this->get(route('feed.export', ['format' => 'json', 'source' => 'board_b']))->json());
    }

    public function test_a_revoked_source_is_left_out_of_the_feed_export(): void
    {
        $this->posting('open', $this->source, '2026-12-11', ['externalId' => 'open']);
        SourcePolicyRecord::query()->where('source_id', $this->source->id)->update(['status' => SourcePolicyStatus::Revoked->value]);

        $this->assertSame([], $this->get(route('feed.export', ['format' => 'json']))->assertOk()->json());
    }

    public function test_a_preset_downloads_as_json_for_its_owner_only(): void
    {
        $this->get(route('presets.export', $this->presetId))
            ->assertOk()
            ->assertJsonPath('name', 'PHP backend')
            ->assertJsonPath('version', 1)
            ->assertJsonPath('configuration.notificationThreshold', 40);

        $stranger = User::factory()->create();
        config(['sift.owner.email' => $stranger->email]);

        $this->actingAs($stranger)->get(route('presets.export', $this->presetId))->assertNotFound();
    }

    public function test_guests_get_no_downloads(): void
    {
        auth()->logout();

        $this->get(route('feed.export'))->assertRedirect(route('login'));
        $this->get(route('analytics.export', ['chart' => 'active']))->assertRedirect(route('login'));
        $this->get(route('analytics.index'))->assertRedirect(route('login'));
    }
}
