<?php

namespace App\Modules\Summaries\Application;

use App\Modules\Sources\Application\Contracts\SourceCatalog;
use App\Modules\Sources\Application\Data\SourceOverview;
use App\Modules\Sources\Domain\SourcePolicy;
use App\Modules\Sources\Domain\SourcePolicyStatus;
use App\Shared\Clock\Clock;

/**
 * Which sources currently permit third-party AI processing (docs/02, section
 * 7). All of these must hold on the open policy version: it is approved or
 * restricted, its review has not lapsed, it allows storing the description and
 * it separately allows third-party AI. Storing never implies AI use.
 */
final readonly class SummaryAvailability
{
    public function __construct(
        private SourceCatalog $sources,
        private Clock $clock,
    ) {}

    public function permits(?SourcePolicy $policy): bool
    {
        return $this->refusal($policy) === null;
    }

    /**
     * The first condition the policy fails, in words for the admin, or null
     * when it permits AI processing.
     */
    public function refusal(?SourcePolicy $policy): ?string
    {
        if ($policy === null) {
            return 'No policy has been recorded.';
        }

        $terms = $policy->terms;

        return match (true) {
            ! $terms->permissions->thirdPartyAi => 'The policy does not permit third-party AI.',
            ! $terms->permissions->storeDescription => 'The policy does not permit storing descriptions.',
            ! in_array($terms->status, [SourcePolicyStatus::Approved, SourcePolicyStatus::Restricted], true) => "The policy status is {$terms->status->value}.",
            $terms->isReviewExpired($this->clock->now()) => 'The policy review has lapsed.',
            default => null,
        };
    }

    /**
     * @return array<string, SourceOverview> every source, by id
     */
    public function sourcesById(): array
    {
        $byId = [];

        foreach ($this->sources->all() as $source) {
            $byId[$source->id] = $source;
        }

        return $byId;
    }

    /**
     * @return array<string, int> open policy version by source id, permitted sources only
     */
    public function permittedPolicyVersions(): array
    {
        $versions = [];

        foreach ($this->sourcesById() as $id => $source) {
            if ($source->policy !== null && $this->permits($source->policy)) {
                $versions[$id] = $source->policy->version;
            }
        }

        return $versions;
    }
}
