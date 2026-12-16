<?php

namespace Database\Factories;

use App\Modules\Deduplication\Domain\CandidateDecision;
use App\Modules\Deduplication\Domain\DeduplicationVersions;
use App\Modules\Deduplication\Domain\ListingPair;
use App\Modules\Deduplication\Infrastructure\Models\DedupCandidateRecord;
use App\Modules\Listings\Infrastructure\Models\SourceListing;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * A review-band candidate pair of source listings.
 *
 * @extends Factory<DedupCandidateRecord>
 */
class DedupCandidateRecordFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'left_listing_id' => static fn (): string => SourceListing::factory()->create()->id,
            'right_listing_id' => static function (): string {
                $listing = SourceListing::factory()->make();
                $listing->id = (string) Str::uuid7(CarbonImmutable::now()->addSeconds(1));
                $listing->save();

                return $listing->id;
            },
            'rule_version' => DeduplicationVersions::SIMILARITY,
            'input_hash' => hash('sha256', (string) Str::uuid7()),
            'score' => 80,
            'proposed_decision' => CandidateDecision::Review,
            'evidence' => [
                'version' => DeduplicationVersions::SIMILARITY,
                'total' => 80,
                'employer_compatible' => true,
                'agency_capped' => false,
                'signals' => [],
            ],
            'user_decision' => null,
            'decided_by_user_id' => null,
            'decided_at' => null,
        ];
    }

    public function forPair(string $firstListingId, string $secondListingId): static
    {
        $pair = ListingPair::of($firstListingId, $secondListingId);

        return $this->state([
            'left_listing_id' => $pair->leftListingId,
            'right_listing_id' => $pair->rightListingId,
        ]);
    }
}
