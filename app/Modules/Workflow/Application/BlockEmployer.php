<?php

namespace App\Modules\Workflow\Application;

use App\Modules\Listings\Application\Contracts\EmployerRepository;
use App\Modules\Listings\Application\EmployerNameNormalizer;
use App\Modules\Listings\Domain\EmployerLegalForm;
use App\Modules\Workflow\Application\Contracts\BlockedEmployers;
use App\Modules\Workflow\Application\Data\BlockedEmployer;
use App\Shared\Clock\Clock;

/**
 * Blocks a company, chosen either as a stored employer or typed as a name. A
 * blocked company is still collected and evaluated; it is only left out of
 * what the user sees and is notified about.
 */
final readonly class BlockEmployer
{
    public function __construct(
        private BlockedEmployers $blocked,
        private EmployerRepository $employers,
        private EmployerNameNormalizer $normalizer,
        private EmployerLegalForm $legalForm,
        private Clock $clock,
    ) {}

    /**
     * @throws WorkflowItemNotFound when the employer id is not a stored employer
     * @throws WorkflowRejected when the name carries no identity
     */
    public function __invoke(string $tenantId, string $userId, ?string $employerId, ?string $name, ?string $reason): BlockedEmployer
    {
        if ($employerId !== null) {
            $employer = $this->employers->find($employerId) ?? throw new WorkflowItemNotFound("Employer {$employerId} was not found.");
            $normalizedName = $employer->normalizedName;
        } else {
            $normalizedName = $this->normalizer->normalize((string) $name);

            if ($normalizedName === '') {
                throw new WorkflowRejected('Enter a company name with at least one letter or digit.');
            }

            $employer = $this->employers->findByNormalizedName($normalizedName);
        }

        $reason = $reason === null || trim($reason) === '' ? null : trim($reason);

        return $this->blocked->block(
            tenantId: $tenantId,
            userId: $userId,
            employerId: $employer?->id,
            normalizedName: $normalizedName,
            matchName: $this->legalForm->matchName($normalizedName),
            displayName: $employer->name ?? trim((string) $name),
            reason: $reason,
            at: $this->clock->now()->toDateTimeImmutable(),
        );
    }
}
