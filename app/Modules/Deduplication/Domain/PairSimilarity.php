<?php

namespace App\Modules\Deduplication\Domain;

/**
 * Pure, versioned cross-source pair similarity scorer (`similarity-3`, docs/06 section 8).
 * Uses integer arithmetic only, reads no database, clock or random source, and
 * treats missing evidence as unknown (0 points), never agreement.
 *
 * `similarity-2` adds two rules for metadata-only boards, which never share a
 * description fingerprint and therefore cap a pair at 80 points: a strong
 * identity match merges automatically regardless of score, and the review bar
 * shrinks with the points the missing fingerprint takes out of reach.
 * `similarity-3` treats employers that differ only by legal form as one
 * employer, with the same weight as one employer record.
 */
final readonly class PairSimilarity
{
    private const MAXIMUM_SCORE = 100;

    /**
     * @var list<string>
     */
    private const AGENCY_TOKENS = [
        'recruitment', 'recruiting', 'recruiter', 'staffing', 'talent',
        'headhunter', 'headhunting', 'agencja', 'rekrutacja', 'doradztwo',
        'outsourcing', 'hr',
    ];

    public function __construct(
        private DedupTextNormalizer $text = new DedupTextNormalizer,
    ) {}

    public function score(
        SimilarityListingInput $first,
        SimilarityListingInput $second,
        SimilarityConfig $config = new SimilarityConfig,
    ): SimilarityResult {
        [$left, $right] = strcmp($first->listingId, $second->listingId) <= 0
            ? [$first, $second]
            : [$second, $first];

        [$employerSignal, $employerCompatibility] = $this->scoreEmployer($left, $right);
        $titleSignal = $this->scoreTitleRole($left, $right);
        $fingerprintSignal = $this->scoreDescriptionFingerprint($left, $right);
        $locationSignal = $this->scoreLocationWorkMode($left, $right);
        $salarySignal = $this->scoreSalaryContract($left, $right);
        $publicationSignal = $this->scorePublicationProximity($left, $right, $config);

        $signals = [
            $employerSignal,
            $titleSignal,
            $fingerprintSignal,
            $locationSignal,
            $salarySignal,
            $publicationSignal,
        ];

        $totalScore = 0;

        foreach ($signals as $signal) {
            $totalScore += $signal->score;
        }

        $agencyCapped = $this->isAgencyLike($left) || $this->isAgencyLike($right);

        $strongIdentity = ! $agencyCapped
            && $this->isStrongIdentity($left, $right, $employerSignal, $titleSignal, $locationSignal, $salarySignal);

        $reachableScore = self::MAXIMUM_SCORE - ($fingerprintSignal->unknown ? $fingerprintSignal->maxScore : 0);

        if ($strongIdentity || ($totalScore >= $config->autoThreshold && $employerCompatibility->isCompatible() && ! $agencyCapped)) {
            $decision = CandidateDecision::Automatic;
        } elseif ($totalScore * self::MAXIMUM_SCORE >= $config->reviewThreshold * $reachableScore) {
            $decision = CandidateDecision::Review;
        } else {
            $decision = CandidateDecision::Separate;
        }

        return new SimilarityResult(
            ruleVersion: DeduplicationVersions::SIMILARITY,
            score: $totalScore,
            decision: $decision,
            employerCompatibility: $employerCompatibility,
            agencyCapped: $agencyCapped,
            signals: $signals,
            matchKind: $strongIdentity ? SimilarityResult::STRONG_IDENTITY : null,
        );
    }

    /**
     * One employer (the same record, or names that differ only by legal form), one identical title, and nothing that contradicts
     * them. Unknown location or salary evidence does not contradict.
     */
    private function isStrongIdentity(
        SimilarityListingInput $left,
        SimilarityListingInput $right,
        SimilaritySignal $employer,
        SimilaritySignal $title,
        SimilaritySignal $location,
        SimilaritySignal $salary,
    ): bool {
        $seniorityConflicts = $left->seniorityTermId !== null
            && $right->seniorityTermId !== null
            && $left->seniorityTermId !== $right->seniorityTermId;

        return in_array($employer->detail['matchKind'] ?? null, ['same_employer_id', 'same_match_name'], true)
            && ($title->detail['matchKind'] ?? null) === 'exact_normalized_title'
            && ! in_array($location->status, ['mismatch', 'conflict'], true)
            && $salary->status !== 'mismatch'
            && ! $seniorityConflicts;
    }

    /**
     * @return array{0: SimilaritySignal, 1: EmployerCompatibility}
     */
    private function scoreEmployer(SimilarityListingInput $left, SimilarityListingInput $right): array
    {
        $max = SimilaritySignalCode::EmployerIdentity->maxScore();
        $leftName = $this->normalizedEmployer($left);
        $rightName = $this->normalizedEmployer($right);
        $leftAliases = $this->normalizedList($left->employerAliases);
        $rightAliases = $this->normalizedList($right->employerAliases);

        if ($left->employerId !== null && $right->employerId !== null && $left->employerId === $right->employerId) {
            return [
                new SimilaritySignal(
                    code: SimilaritySignalCode::EmployerIdentity,
                    score: $max,
                    maxScore: $max,
                    unknown: false,
                    status: 'matched',
                    detail: ['matchKind' => 'same_employer_id'],
                ),
                EmployerCompatibility::Exact,
            ];
        }

        if ($leftName !== '' && $rightName !== '' && $leftName === $rightName) {
            return [
                new SimilaritySignal(
                    code: SimilaritySignalCode::EmployerIdentity,
                    score: $max,
                    maxScore: $max,
                    unknown: false,
                    status: 'matched',
                    detail: ['matchKind' => 'same_normalized_name'],
                ),
                EmployerCompatibility::Exact,
            ];
        }

        if ($left->employerMatchName !== null && $left->employerMatchName !== '' && $left->employerMatchName === $right->employerMatchName) {
            return [
                new SimilaritySignal(
                    code: SimilaritySignalCode::EmployerIdentity,
                    score: $max,
                    maxScore: $max,
                    unknown: false,
                    status: 'matched',
                    detail: ['matchKind' => 'same_match_name'],
                ),
                EmployerCompatibility::Exact,
            ];
        }

        $aliasMatched = ($leftName !== '' && in_array($leftName, $rightAliases, true))
            || ($rightName !== '' && in_array($rightName, $leftAliases, true))
            || array_intersect($leftAliases, $rightAliases) !== [];

        if ($aliasMatched) {
            return [
                new SimilaritySignal(
                    code: SimilaritySignalCode::EmployerIdentity,
                    score: 25,
                    maxScore: $max,
                    unknown: false,
                    status: 'matched',
                    detail: ['matchKind' => 'alias_match'],
                ),
                EmployerCompatibility::Alias,
            ];
        }

        if ($leftName !== '' && $rightName !== '') {
            return [
                new SimilaritySignal(
                    code: SimilaritySignalCode::EmployerIdentity,
                    score: 0,
                    maxScore: $max,
                    unknown: false,
                    status: 'mismatch',
                    detail: ['matchKind' => 'different_employers'],
                ),
                EmployerCompatibility::Conflict,
            ];
        }

        return [
            new SimilaritySignal(
                code: SimilaritySignalCode::EmployerIdentity,
                score: 0,
                maxScore: $max,
                unknown: true,
                status: 'unknown',
                detail: ['matchKind' => 'missing_employer'],
            ),
            EmployerCompatibility::Unknown,
        ];
    }

    private function scoreTitleRole(SimilarityListingInput $left, SimilarityListingInput $right): SimilaritySignal
    {
        $max = SimilaritySignalCode::TitleRole->maxScore();
        $leftTitle = $this->normalizedTitle($left);
        $rightTitle = $this->normalizedTitle($right);

        if ($leftTitle === '' && $rightTitle === '' && $left->roleTermId === null && $right->roleTermId === null) {
            return new SimilaritySignal(
                code: SimilaritySignalCode::TitleRole,
                score: 0,
                maxScore: $max,
                unknown: true,
                status: 'unknown',
                detail: ['matchKind' => 'missing_title_and_role'],
            );
        }

        if ($leftTitle !== '' && $rightTitle !== '' && $leftTitle === $rightTitle) {
            return new SimilaritySignal(
                code: SimilaritySignalCode::TitleRole,
                score: $max,
                maxScore: $max,
                unknown: false,
                status: 'matched',
                detail: ['matchKind' => 'exact_normalized_title'],
            );
        }

        $leftTokens = $this->uniqueTokens($leftTitle);
        $rightTokens = $this->uniqueTokens($rightTitle);
        $tokenScore = 0;

        if ($leftTokens !== [] && $rightTokens !== []) {
            $intersection = count(array_intersect($leftTokens, $rightTokens));
            $union = count(array_unique(array_merge($leftTokens, $rightTokens)));
            $tokenScore = intdiv(15 * $intersection, $union);
        }

        $roleScore = ($left->roleTermId !== null && $left->roleTermId === $right->roleTermId) ? 7 : 0;
        $seniorityScore = ($left->seniorityTermId !== null && $left->seniorityTermId === $right->seniorityTermId) ? 3 : 0;
        $score = min($max, $tokenScore + $roleScore + $seniorityScore);

        $status = $score >= 18 ? 'matched' : ($score > 0 ? 'partial' : 'mismatch');

        return new SimilaritySignal(
            code: SimilaritySignalCode::TitleRole,
            score: $score,
            maxScore: $max,
            unknown: false,
            status: $status,
            detail: [
                'roleMatched' => $roleScore > 0,
                'seniorityMatched' => $seniorityScore > 0,
                'tokenScore' => $tokenScore,
            ],
        );
    }

    private function scoreDescriptionFingerprint(SimilarityListingInput $left, SimilarityListingInput $right): SimilaritySignal
    {
        $max = SimilaritySignalCode::DescriptionFingerprint->maxScore();
        $leftFp = $left->descriptionHash === null ? '' : strtolower(trim($left->descriptionHash));
        $rightFp = $right->descriptionHash === null ? '' : strtolower(trim($right->descriptionHash));

        if ($leftFp === '' || $rightFp === '') {
            return new SimilaritySignal(
                code: SimilaritySignalCode::DescriptionFingerprint,
                score: 0,
                maxScore: $max,
                unknown: true,
                status: 'unknown',
                detail: ['reason' => 'missing_fingerprint'],
            );
        }

        if ($leftFp === $rightFp) {
            return new SimilaritySignal(
                code: SimilaritySignalCode::DescriptionFingerprint,
                score: $max,
                maxScore: $max,
                unknown: false,
                status: 'matched',
                detail: ['reason' => 'exact_fingerprint_match'],
            );
        }

        return new SimilaritySignal(
            code: SimilaritySignalCode::DescriptionFingerprint,
            score: 0,
            maxScore: $max,
            unknown: false,
            status: 'mismatch',
            detail: ['reason' => 'fingerprint_mismatch'],
        );
    }

    private function scoreLocationWorkMode(SimilarityListingInput $left, SimilarityListingInput $right): SimilaritySignal
    {
        $max = SimilaritySignalCode::LocationWorkMode->maxScore();
        $leftCities = $this->normalizedList($left->cities);
        $rightCities = $this->normalizedList($right->cities);
        $leftRemote = $left->workMode === 'remote' || $left->hasRemoteLocation;
        $rightRemote = $right->workMode === 'remote' || $right->hasRemoteLocation;

        if (($left->workMode === 'remote' && $right->workMode === 'onsite')
            || ($left->workMode === 'onsite' && $right->workMode === 'remote')) {
            return new SimilaritySignal(
                code: SimilaritySignalCode::LocationWorkMode,
                score: 0,
                maxScore: $max,
                unknown: false,
                status: 'conflict',
                detail: ['conflict' => 'remote_vs_onsite'],
            );
        }

        if (array_intersect($leftCities, $rightCities) !== []) {
            return new SimilaritySignal(
                code: SimilaritySignalCode::LocationWorkMode,
                score: $max,
                maxScore: $max,
                unknown: false,
                status: 'matched',
                detail: ['matchKind' => 'shared_city'],
            );
        }

        if ($leftRemote && $rightRemote) {
            return new SimilaritySignal(
                code: SimilaritySignalCode::LocationWorkMode,
                score: $max,
                maxScore: $max,
                unknown: false,
                status: 'matched',
                detail: ['matchKind' => 'both_remote'],
            );
        }

        if ($leftCities !== [] && $rightCities !== []) {
            return new SimilaritySignal(
                code: SimilaritySignalCode::LocationWorkMode,
                score: 0,
                maxScore: $max,
                unknown: false,
                status: 'mismatch',
                detail: ['matchKind' => 'different_cities'],
            );
        }

        if ($left->workMode !== null && $right->workMode !== null) {
            return new SimilaritySignal(
                code: SimilaritySignalCode::LocationWorkMode,
                score: 5,
                maxScore: $max,
                unknown: false,
                status: 'partial',
                detail: ['matchKind' => 'compatible_work_mode'],
            );
        }

        return new SimilaritySignal(
            code: SimilaritySignalCode::LocationWorkMode,
            score: 0,
            maxScore: $max,
            unknown: true,
            status: 'unknown',
            detail: ['matchKind' => 'insufficient_location_data'],
        );
    }

    private function scoreSalaryContract(SimilarityListingInput $left, SimilarityListingInput $right): SimilaritySignal
    {
        $max = SimilaritySignalCode::SalaryContract->maxScore();
        $comparablePairs = 0;
        $bestScore = 0;
        $bestStatus = 'unknown';

        foreach ($left->salaries as $salA) {
            $boundsA = $this->salaryBounds($salA);

            if ($boundsA === null) {
                continue;
            }

            foreach ($right->salaries as $salB) {
                $boundsB = $this->salaryBounds($salB);

                if ($boundsB === null || ! $this->comparableSalary($salA, $salB)) {
                    continue;
                }

                $comparablePairs++;
                [$aMin, $aMax] = $boundsA;
                [$bMin, $bMax] = $boundsB;

                if (max($aMin, $bMin) <= min($aMax, $bMax)) {
                    $bestScore = $max;
                    $bestStatus = 'matched';
                    break 2;
                }

                $gap = max($aMin, $bMin) - min($aMax, $bMax);
                $ref = max($aMax, $bMax);

                if ($ref > 0 && ($gap * 100) <= ($ref * 15)) {
                    if ($bestScore < 5) {
                        $bestScore = 5;
                        $bestStatus = 'partial';
                    }
                } elseif ($bestStatus === 'unknown') {
                    $bestStatus = 'mismatch';
                }
            }
        }

        if ($comparablePairs === 0) {
            return new SimilaritySignal(
                code: SimilaritySignalCode::SalaryContract,
                score: 0,
                maxScore: $max,
                unknown: true,
                status: 'unknown',
                detail: ['comparablePairs' => 0],
            );
        }

        return new SimilaritySignal(
            code: SimilaritySignalCode::SalaryContract,
            score: $bestScore,
            maxScore: $max,
            unknown: false,
            status: $bestStatus,
            detail: ['comparablePairs' => $comparablePairs],
        );
    }

    private function scorePublicationProximity(
        SimilarityListingInput $left,
        SimilarityListingInput $right,
        SimilarityConfig $config,
    ): SimilaritySignal {
        $max = SimilaritySignalCode::PublicationProximity->maxScore();

        if ($left->publishedTimestamp === null || $right->publishedTimestamp === null) {
            return new SimilaritySignal(
                code: SimilaritySignalCode::PublicationProximity,
                score: 0,
                maxScore: $max,
                unknown: true,
                status: 'unknown',
                detail: ['diffDays' => null],
            );
        }

        $diffSeconds = abs($left->publishedTimestamp - $right->publishedTimestamp);
        $diffDays = intdiv($diffSeconds, 86400);

        if ($diffSeconds <= 3 * 86400) {
            return new SimilaritySignal(
                code: SimilaritySignalCode::PublicationProximity,
                score: $max,
                maxScore: $max,
                unknown: false,
                status: 'matched',
                detail: ['diffDays' => $diffDays],
            );
        }

        if ($diffSeconds <= max(1, $config->publicationWindowDays) * 86400) {
            return new SimilaritySignal(
                code: SimilaritySignalCode::PublicationProximity,
                score: 3,
                maxScore: $max,
                unknown: false,
                status: 'partial',
                detail: ['diffDays' => $diffDays],
            );
        }

        return new SimilaritySignal(
            code: SimilaritySignalCode::PublicationProximity,
            score: 0,
            maxScore: $max,
            unknown: false,
            status: 'mismatch',
            detail: ['diffDays' => $diffDays],
        );
    }

    private function isAgencyLike(SimilarityListingInput $input): bool
    {
        if ($input->employerIsAgency === true) {
            return true;
        }

        if ($input->employerIsAgency === false) {
            return false;
        }

        $name = $this->normalizedEmployer($input);

        if ($name === '') {
            return false;
        }

        $tokens = $this->uniqueTokens($name);

        return array_intersect($tokens, self::AGENCY_TOKENS) !== [];
    }

    private function normalizedEmployer(SimilarityListingInput $input): string
    {
        $raw = $input->employerNormalizedName ?? $input->employerName ?? '';

        return $this->text->normalize($raw);
    }

    private function normalizedTitle(SimilarityListingInput $input): string
    {
        $raw = $input->normalizedTitle ?? $input->title;

        return $this->text->normalize($raw);
    }

    /**
     * @param  list<string>  $values
     * @return list<string>
     */
    private function normalizedList(array $values): array
    {
        $unique = [];

        foreach ($values as $value) {
            $normalized = $this->text->normalize($value);

            if ($normalized !== '') {
                $unique[$normalized] = true;
            }
        }

        $list = array_keys($unique);
        sort($list);

        return $list;
    }

    /**
     * @return list<string>
     */
    private function uniqueTokens(string $normalized): array
    {
        $tokens = $this->text->tokens($normalized);
        $list = array_values(array_unique($tokens));
        sort($list);

        return $list;
    }

    private function comparableSalary(SimilaritySalaryInput $a, SimilaritySalaryInput $b): bool
    {
        return strtoupper(trim($a->currency)) === strtoupper(trim($b->currency))
            && strtolower(trim($a->period)) === strtolower(trim($b->period))
            && strtolower(trim($a->taxBasis)) === strtolower(trim($b->taxBasis))
            && $a->contractTermId === $b->contractTermId;
    }

    /**
     * @return array{0: int, 1: int}|null
     */
    private function salaryBounds(SimilaritySalaryInput $salary): ?array
    {
        if ($salary->minMinor === null && $salary->maxMinor === null) {
            return null;
        }

        if ($salary->minMinor === null) {
            $bound = $salary->maxMinor;

            return [$bound, $bound];
        }

        if ($salary->maxMinor === null) {
            return [$salary->minMinor, $salary->minMinor];
        }

        return $salary->minMinor <= $salary->maxMinor
            ? [$salary->minMinor, $salary->maxMinor]
            : [$salary->maxMinor, $salary->minMinor];
    }
}
