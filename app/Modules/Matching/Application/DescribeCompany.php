<?php

namespace App\Modules\Matching\Application;

use App\Modules\Listings\Application\Contracts\EmployerRepository;
use App\Modules\Listings\Application\EmployerNameNormalizer;
use App\Modules\Listings\Domain\EmployerLegalForm;
use App\Modules\Matching\Application\Contracts\CompanyActivityReader;
use App\Modules\Matching\Application\Data\CompanyApplication;
use App\Modules\Matching\Application\Data\CompanyView;
use App\Modules\Workflow\Application\Contracts\ExternalApplicationRepository;

/**
 * What the user should know about a company before applying: what else it has
 * open, how often it has posted this title, and whether they applied there
 * before, applications entered by hand included.
 */
final readonly class DescribeCompany
{
    private const OPEN_VACANCIES_SHOWN = 5;

    public function __construct(
        private CompanyActivityReader $activity,
        private EmployerRepository $employers,
        private EmployerNameNormalizer $names,
        private EmployerLegalForm $legalForm,
        private ExternalApplicationRepository $externalApplications,
    ) {}

    public function __invoke(string $userId, string $clusterId, string $employerId, string $normalizedTitle): CompanyView
    {
        $open = $this->activity->openVacancies($userId, $employerId, $clusterId, self::OPEN_VACANCIES_SHOWN);
        $applications = [
            ...$this->activity->applications($userId, $employerId, $clusterId),
            ...$this->enteredByHand($userId, $this->employers->find($employerId)?->matchName),
        ];

        usort($applications, static fn (CompanyApplication $a, CompanyApplication $b): int => $b->appliedOn <=> $a->appliedOn);

        return new CompanyView(
            openVacancies: $open['vacancies'],
            openCount: $open['total'],
            history: $this->activity->postingHistory($employerId, $normalizedTitle),
            applications: $applications,
        );
    }

    /**
     * @return list<CompanyApplication>
     */
    private function enteredByHand(string $userId, ?string $matchName): array
    {
        $applications = [];

        foreach ($this->externalApplications->allOfUser($userId) as $application) {
            if ($matchName !== null && $this->legalForm->matchName($this->names->normalize($application->details->company)) === $matchName) {
                $applications[] = new CompanyApplication(null, $application->details->title, $application->details->appliedOn, $application->details->status->value);
            }
        }

        return $applications;
    }
}
