<?php

namespace Database\Factories;

use App\Modules\Sources\Domain\SourcePolicyStatus;
use App\Modules\Sources\Infrastructure\Models\Source;
use App\Modules\Sources\Infrastructure\Models\SourcePolicyRecord;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Builds an open version 1 in REVIEWING with every permission denied. Use
 * approved() for a policy that allows requests to `factory-source.test`.
 *
 * @extends Factory<SourcePolicyRecord>
 */
class SourcePolicyRecordFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'source_id' => Source::factory(),
            'version' => 1,
            'status' => SourcePolicyStatus::Reviewing,
            'acquisition_method' => 'manual_url_capture',
            'automated_access_allowed' => false,
            'store_raw_body_allowed' => false,
            'store_description_allowed' => false,
            'display_description_allowed' => false,
            'third_party_ai_allowed' => false,
            'metadata_permissions' => ['title' => 'pending_review', 'url' => 'pending_review'],
            'allowed_hosts' => ['factory-source.test'],
            'allowed_paths' => [],
            'forbidden_paths' => ['/api/'],
            'robots_signals' => [],
            'requests_per_minute' => 2,
            'max_concurrency' => 1,
            'raw_retention_days' => 0,
            'normalized_retention_days' => 730,
            'attribution' => ['link_back_required' => true, 'show_source_name' => true],
            'robots_reviewed_at' => '2026-12-11 00:00:00+00',
            'terms_reviewed_at' => null,
            'next_review_at' => '2027-03-11 00:00:00+00',
            'reviewer' => null,
            'decision_notes' => null,
            'polling_window' => null,
            'effective_from' => '2026-12-11 00:00:00+00',
            'effective_to' => null,
        ];
    }

    public function approved(): static
    {
        return $this->state([
            'status' => SourcePolicyStatus::Approved,
            'acquisition_method' => 'sitemap_discovery',
            'automated_access_allowed' => true,
            'allowed_paths' => [['host' => 'factory-source.test', 'path' => '/jobs/*']],
        ]);
    }

    public function version(int $version): static
    {
        return $this->state(['version' => $version]);
    }

    public function closedAt(DateTimeInterface|string $closedAt): static
    {
        return $this->state(['effective_to' => $closedAt]);
    }
}
