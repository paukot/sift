<?php

namespace Tests\Support;

use App\Models\User;
use App\Modules\Listings\Application\Data\RecordedObservation;
use App\Modules\Sources\Application\Contracts\SourcePolicyRepository;
use App\Modules\Sources\Domain\SourcePermissions;
use App\Modules\Sources\Infrastructure\Models\SourcePolicyRecord;
use App\Modules\Summaries\Application\Contracts\AiSettingsRepository;
use App\Modules\Summaries\Infrastructure\Fake\FakeSummaryProvider;
use App\Modules\Summaries\Infrastructure\Models\AiSummaryJobRecord;

/**
 * A source whose policy permits AI, listings with a description on it, and an
 * owner who switched AI on. No real board permits AI, so these tests grant it
 * to a factory source. Uses RecordsListings; call setUpSummaries() in setUp().
 */
trait SummaryFixtures
{
    use RecordsListings;

    private const DESCRIPTION = "We build billing software in Laravel.\nYou will design APIs and review code.\nContact person: Jan Kowalski, jan.kowalski@acme.test\nQuestions? Call +48 600 700 800 or see https://acme.test/team.";

    protected User $owner;

    protected function setUpSummaries(): void
    {
        $this->setUpListings();
        $this->allowAi($this->source->id);
        config(['sift.owner.email' => 'owner@sift.test']);
        $this->owner = User::factory()->owner()->create(['email' => 'owner@sift.test']);
        app(AiSettingsRepository::class)->setEnabled($this->owner->id, true);
    }

    protected function allowAi(string $sourceId): void
    {
        SourcePolicyRecord::factory()->approved()->create([
            'source_id' => $sourceId,
            'store_description_allowed' => true,
            'third_party_ai_allowed' => true,
            'metadata_permissions' => array_fill_keys(['title', 'url', 'employer', 'location', 'salary', 'technologies'], 'allowed'),
        ]);
    }

    /**
     * Publishes the next policy version of the test source with these AI and
     * storage permissions.
     */
    protected function publishPolicy(bool $thirdPartyAi, bool $storeDescription = true, bool $displayDescription = false): void
    {
        $policies = app(SourcePolicyRepository::class);
        $open = $policies->effectivePolicy($this->source->code);
        $this->assertNotNull($open);
        $now = $this->clock->now()->toDateTimeImmutable();
        $current = $open->terms->permissions;

        $policies->closeOpenVersion($open, $now);
        $policies->insertNextVersion($this->source->code, $open->terms->withPermissions(new SourcePermissions(
            automatedAccess: $current->automatedAccess,
            storeDescription: $storeDescription,
            displayDescriptionLocally: $displayDescription,
            thirdPartyAi: $thirdPartyAi,
            metadata: $current->metadata,
        )), $now);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    protected function describedListing(array $overrides = []): RecordedObservation
    {
        $description = (string) ($overrides['description'] ?? self::DESCRIPTION);

        return $this->record($this->newRun(), [
            'description' => $description,
            'descriptionHash' => hash('sha256', $description),
            ...$overrides,
        ]);
    }

    protected function fakeProvider(): FakeSummaryProvider
    {
        return app(FakeSummaryProvider::class);
    }

    protected function onlyJob(): AiSummaryJobRecord
    {
        return AiSummaryJobRecord::query()->sole();
    }
}
