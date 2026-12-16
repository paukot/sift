<?php

namespace Database\Factories;

use App\Models\User;
use App\Modules\Deduplication\Domain\ListingPair;
use App\Modules\Deduplication\Domain\OverrideKind;
use App\Modules\Deduplication\Infrastructure\Models\DedupOverrideRecord;
use App\Modules\Listings\Infrastructure\Models\SourceListing;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * An active owner override on a listing pair.
 *
 * @extends Factory<DedupOverrideRecord>
 */
class DedupOverrideRecordFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'left_listing_id' => static fn (): string => SourceListing::factory()->create()->id,
            'right_listing_id' => static function (): string {
                $listing = SourceListing::factory()->make();
                $listing->id = (string) Str::uuid7(CarbonImmutable::now()->addSeconds(1));
                $listing->save();

                return $listing->id;
            },
            'kind' => OverrideKind::Different,
            'reason' => 'Different role responsibilities despite same employer.',
            'prior_evidence' => [],
            'superseded_at' => null,
            'created_at' => '2026-12-11 12:00:00+00',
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
