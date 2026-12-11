<?php

namespace App\Modules\Sources\Application;

use App\Modules\Sources\Application\Contracts\SourcePolicyRepository;
use App\Modules\Sources\Domain\SourcePolicy;
use App\Modules\Sources\Domain\SourcePolicyTerms;
use App\Modules\Sources\Domain\UnknownSource;
use App\Shared\Clock\Clock;
use DateTimeImmutable;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Publishes the next immutable policy version of a source: closes the open
 * version by setting its effective_to and inserts the next one, in a single
 * transaction. Publishing unchanged terms is a no-op that returns the open
 * version, so seeding can be repeated safely.
 */
final readonly class PublishSourcePolicyVersion
{
    public function __construct(
        private SourcePolicyRepository $policies,
        private Clock $clock,
    ) {}

    /**
     * @throws UnknownSource
     * @throws InvalidArgumentException When the new version would start before the open one.
     */
    public function __invoke(string $sourceCode, SourcePolicyTerms $terms, ?DateTimeImmutable $effectiveFrom = null): SourcePolicy
    {
        return DB::transaction(function () use ($sourceCode, $terms, $effectiveFrom): SourcePolicy {
            $open = $this->policies->lockOpenPolicy($sourceCode);

            if ($open !== null && $open->terms->equals($terms)) {
                return $open;
            }

            $startsAt = $effectiveFrom ?? $this->clock->now()->toDateTimeImmutable();

            if ($open !== null) {
                if ($startsAt < $open->effectiveFrom) {
                    throw new InvalidArgumentException('A new policy version cannot start before the version it replaces.');
                }

                $this->policies->closeOpenVersion($open, $startsAt);
            }

            return $this->policies->insertNextVersion($sourceCode, $terms, $startsAt);
        });
    }
}
