<?php

namespace App\Modules\Matching\Domain;

use DateTimeImmutable;

/**
 * The deterministic matcher and ranker (docs/06, sections 4 and 5), versions
 * MatchingVersions::MATCHER and ::RANKING. It is a pure function of the preset
 * configuration, the listing input and the evaluation time: no clock, no
 * database, no randomness, no Gemini. Eligibility (hard rules) and ranking
 * (components) are separate, but both are always computed, so a rejection is
 * explained by the same evidence as an acceptance.
 *
 * Fractions are integers in permille and points use half-up integer rounding;
 * the final score is the sum of the component points plus the fixed
 * adjustments, clamped to 0..100, so it always reconciles with its parts.
 *
 * A preset that does not consider salary (`considerSalary` false) gets a
 * neutral salary component with no rule that can fail or penalise, its salary
 * weight is shared by the other components, and completeness ignores salary.
 */
final class PresetEvaluator
{
    /**
     * The ages in whole days that end the freshness bands.
     */
    public const FRESHNESS_LIMIT_DAYS = [2, 7, 14, 30];

    /** Credit for an unknown value under the ALLOW policy: neutral, equal to a known value that only meets its floor. */
    private const UNKNOWN_ALLOWED = 700;

    /** Credit for an unknown value under the PENALIZE policy. */
    private const UNKNOWN_PENALIZED = 350;

    /** Points taken from the total of an agency listing under the PENALIZE agency policy. */
    private const AGENCY_PENALTY = 10;

    /** Weights of the skills component parts when the listing marks skills as required (ranking-2). */
    private const STACK_REQUIRED_WEIGHT = 600;

    private const STACK_PREFERRED_WEIGHT = 200;

    private const STACK_WEIGHT = 200;

    /** A stack fit from this permille up is a match; below it, a note. */
    private const STACK_MATCH_FROM = 700;

    public function evaluate(PresetConfiguration $preset, EvaluationInput $input, DateTimeImmutable $evaluatedAt): EvaluationResult
    {
        $weights = ($preset->considerSalary ? $preset->weights : $preset->weights->withoutComponent(PresetComponent::Salary))->normalized();
        $reasons = [];

        $reasons = array_merge($reasons, $this->sourceGate($preset, $input));
        $titleExclusion = $this->titleExclusion($preset, $input);
        $role = $this->role($preset, $input);
        $skills = $this->skills($preset, $input);
        $seniority = $this->seniority($preset, $input);
        $location = $this->location($preset, $input);
        $contract = $this->contract($preset, $input);
        $salary = $this->salary($preset, $input);
        $language = $this->languages($preset, $input);
        $employer = $this->employer($preset, $input);
        $age = $this->age($preset, $input, $evaluatedAt);
        $freshness = $this->freshness($input, $evaluatedAt);

        foreach ([$titleExclusion, $role, $skills, $seniority, $location, $contract, $salary, $language, $employer, $age, $freshness] as $assessment) {
            $reasons = array_merge($reasons, $assessment->reasons);
        }

        $agency = $this->agency($preset, $input);
        $reasons = array_merge($reasons, $agency['reasons']);

        $completenessPermille = intdiv($this->completeness($preset, $input) * $role->permille + 500, 1000);

        $permilleByComponent = [
            PresetComponent::Role->value => $role->permille,
            PresetComponent::Skills->value => $skills->permille,
            PresetComponent::Seniority->value => $seniority->permille,
            PresetComponent::Salary->value => $salary->permille,
            PresetComponent::Location->value => $location->permille,
            PresetComponent::Contract->value => $contract->permille,
            PresetComponent::Freshness->value => $freshness->permille,
            PresetComponent::Completeness->value => $completenessPermille,
        ];

        $components = [];
        $total = 0;

        foreach (PresetComponent::cases() as $component) {
            $max = $weights[$component->value];
            $permille = $permilleByComponent[$component->value];
            $points = ScoreComponent::pointsFor($max, $permille);
            $components[] = new ScoreComponent($component, $max, $permille, $points);
            $total += $points;
        }

        $adjustments = $agency['adjustments'];

        foreach ($adjustments as $adjustment) {
            $total += $adjustment->points;
        }

        $score = max(0, min(100, $total));
        $hardFailed = array_filter($reasons, static fn (Reason $reason): bool => $reason->isHardFailure()) !== [];

        if (! $hardFailed && $score < $preset->eligibilityThreshold) {
            $reasons[] = new Reason(ReasonCode::ScoreBelowThreshold, ReasonSeverity::HardFailure, null, [
                'score' => $score,
                'threshold' => $preset->eligibilityThreshold,
            ]);
            $hardFailed = true;
        }

        return new EvaluationResult(
            eligible: ! $hardFailed,
            score: $score,
            components: $components,
            adjustments: $adjustments,
            reasons: $reasons,
            matcherVersion: MatchingVersions::MATCHER,
            rankingVersion: MatchingVersions::RANKING,
        );
    }

    /**
     * @return list<Reason>
     */
    private function sourceGate(PresetConfiguration $preset, EvaluationInput $input): array
    {
        if ($preset->sourceAllowlist === [] || in_array($input->sourceCode, $preset->sourceAllowlist, true)) {
            return [];
        }

        return [new Reason(ReasonCode::SourceNotAllowed, ReasonSeverity::HardFailure, null, ['source' => $input->sourceCode, 'allowed' => $preset->sourceAllowlist])];
    }

    private function titleExclusion(PresetConfiguration $preset, EvaluationInput $input): Assessment
    {
        $hits = array_values(array_filter($preset->titleExcludeAny, static fn (string $phrase): bool => TextFolder::containsPhrase($input->title, $phrase)));

        if ($hits === []) {
            return new Assessment(1000);
        }

        return new Assessment(1000, [new Reason(ReasonCode::TitleExcludedPhrase, ReasonSeverity::HardFailure, PresetComponent::Role, ['phrases' => $hits])]);
    }

    private function role(PresetConfiguration $preset, EvaluationInput $input): Assessment
    {
        $rolesConfigured = $preset->roles !== [];
        $titlesConfigured = $preset->titleIncludeAny !== [];

        if (! $rolesConfigured && ! $titlesConfigured) {
            return new Assessment(1000);
        }

        $roleMatch = $rolesConfigured && $input->roleCode !== null && in_array($input->roleCode, $preset->roles, true);
        $titleHits = array_values(array_filter($preset->titleIncludeAny, static fn (string $phrase): bool => TextFolder::containsPhrase($input->title, $phrase)));
        $titleMatch = $titleHits !== [];

        $reasons = [];

        if ($titleMatch) {
            $reasons[] = new Reason(ReasonCode::TitleRoleMatch, ReasonSeverity::Match, PresetComponent::Role, ['phrases' => $titleHits]);
        }

        if ($roleMatch) {
            $reasons[] = new Reason(ReasonCode::RoleMatch, ReasonSeverity::Match, PresetComponent::Role, ['role' => $input->roleCode]);
        }

        if (! $roleMatch && ! $titleMatch) {
            return new Assessment(0, [new Reason(ReasonCode::RoleMismatch, ReasonSeverity::HardFailure, PresetComponent::Role, [
                'role' => $input->roleCode,
                'wantedRoles' => $preset->roles,
            ])]);
        }

        $permille = match (true) {
            $rolesConfigured && $titlesConfigured => $roleMatch && $titleMatch ? 1000 : ($roleMatch ? 800 : 600),
            default => 1000,
        };

        return new Assessment($permille, $reasons);
    }

    private function skills(PresetConfiguration $preset, EvaluationInput $input): Assessment
    {
        $skills = $preset->skills;
        $reasons = [];

        foreach ($skills->excludedRequiredSkills as $code) {
            foreach ($input->terms as $term) {
                if (! $term->covers($code)) {
                    continue;
                }

                if ($term->level === TermLevel::Required) {
                    $reasons[] = new Reason(ReasonCode::ExcludedSkillRequired, ReasonSeverity::HardFailure, PresetComponent::Skills, ['skill' => $code, 'listingTerm' => $term->code]);
                    break;
                }

                if ($term->level === TermLevel::Mentioned) {
                    $reasons[] = new Reason(ReasonCode::ExcludedSkillMentioned, ReasonSeverity::Note, PresetComponent::Skills, ['skill' => $code, 'listingTerm' => $term->code]);
                    break;
                }
            }
        }

        $coveredRequired = 0;
        $totalRequired = count($skills->requiredAll) + ($skills->requiredAny === [] ? 0 : 1);

        foreach ($skills->requiredAll as $code) {
            $level = $this->strongestLevel($input->terms, $code);

            if ($level !== null && $level->satisfiesRequirement()) {
                $coveredRequired++;
                $reasons[] = new Reason(ReasonCode::RequiredSkillMatch, ReasonSeverity::Match, PresetComponent::Skills, ['skill' => $code, 'level' => $level->value]);

                continue;
            }

            $reasons[] = $this->missingRequired($code, $level, 'requiredAll', [$code]);
        }

        if ($skills->requiredAny !== []) {
            $matched = [];
            $optionalOnly = [];

            foreach ($skills->requiredAny as $code) {
                $level = $this->strongestLevel($input->terms, $code);

                if ($level === null) {
                    continue;
                }

                if ($level->satisfiesRequirement()) {
                    $matched[] = ['skill' => $code, 'level' => $level->value];
                } else {
                    $optionalOnly[] = $code;
                }
            }

            if ($matched !== []) {
                $coveredRequired++;

                foreach ($matched as $match) {
                    $reasons[] = new Reason(ReasonCode::RequiredSkillMatch, ReasonSeverity::Match, PresetComponent::Skills, $match);
                }
            } else {
                $reasons[] = new Reason(ReasonCode::RequiredSkillMissing, ReasonSeverity::HardFailure, PresetComponent::Skills, ['group' => 'requiredAny', 'wanted' => $skills->requiredAny]);
            }

            if ($optionalOnly !== []) {
                $reasons[] = new Reason(ReasonCode::RequiredSkillOptionalOnly, ReasonSeverity::Note, PresetComponent::Skills, ['skills' => $optionalOnly]);
            }
        }

        $requiredPermille = $totalRequired === 0 ? null : $this->ratio($coveredRequired, $totalRequired);

        $preferredPermille = null;

        if ($skills->preferred !== []) {
            $covered = [];
            $missing = [];

            foreach ($skills->preferred as $code) {
                $level = $this->strongestLevel($input->terms, $code);

                if ($level !== null) {
                    $covered[] = $code;
                } else {
                    $missing[] = $code;
                }
            }

            $preferredPermille = $this->ratio(count($covered), count($skills->preferred));
            $reasons[] = new Reason(ReasonCode::PreferredSkillMatch, ReasonSeverity::Match, PresetComponent::Skills, ['covered' => $covered, 'missing' => $missing]);
        }

        $stack = $this->stackFit($skills, $input);

        if ($stack !== null) {
            $reasons[] = $stack['reason'];

            return new Assessment($this->weightedPermille([
                [$requiredPermille, self::STACK_REQUIRED_WEIGHT],
                [$preferredPermille, self::STACK_PREFERRED_WEIGHT],
                [$stack['permille'], self::STACK_WEIGHT],
            ]), $reasons);
        }

        $fit = match (true) {
            $requiredPermille !== null && $preferredPermille !== null => intdiv($requiredPermille * 700 + $preferredPermille * 300 + 500, 1000),
            $requiredPermille !== null => $requiredPermille,
            $preferredPermille !== null => $preferredPermille,
            default => 1000,
        };

        return new Assessment($fit, $reasons);
    }

    /**
     * How much of the stack the listing REQUIRES the preset knows (ranking-2):
     * the share of the listing's required skills covered by any skill the
     * preset names (required, preferred or neutral). Null when the listing
     * marks no skill as required or the preset names none, so such listings
     * keep the ranking-1 formula.
     *
     * @return array{permille: int, reason: Reason}|null
     */
    private function stackFit(PresetSkills $skills, EvaluationInput $input): ?array
    {
        $known = [...$skills->requiredAll, ...$skills->requiredAny, ...$skills->preferred, ...$skills->neutral];
        $covered = [];
        $uncovered = [];

        foreach ($input->terms as $term) {
            if ($term->level !== TermLevel::Required) {
                continue;
            }

            $isKnown = array_filter($known, static fn (string $code): bool => $term->covers($code)) !== [];

            if ($isKnown) {
                $covered[$term->code] = true;
            } else {
                $uncovered[$term->code] = true;
            }
        }

        if ($known === [] || ($covered === [] && $uncovered === [])) {
            return null;
        }

        $coveredCodes = array_keys($covered);
        $uncoveredCodes = array_keys(array_diff_key($uncovered, $covered));
        sort($coveredCodes, SORT_STRING);
        sort($uncoveredCodes, SORT_STRING);
        $permille = $this->ratio(count($coveredCodes), count($coveredCodes) + count($uncoveredCodes));

        return [
            'permille' => $permille,
            'reason' => new Reason(
                ReasonCode::StackFit,
                $permille >= self::STACK_MATCH_FROM ? ReasonSeverity::Match : ReasonSeverity::Note,
                PresetComponent::Skills,
                ['covered' => $coveredCodes, 'uncovered' => $uncoveredCodes],
            ),
        ];
    }

    /**
     * The weighted mean of the parts that are present, rounded half up.
     *
     * @param  list<array{?int, int}>  $parts  permille (null when absent) and weight
     */
    private function weightedPermille(array $parts): int
    {
        $sum = 0;
        $weight = 0;

        foreach ($parts as [$permille, $partWeight]) {
            if ($permille !== null) {
                $sum += $permille * $partWeight;
                $weight += $partWeight;
            }
        }

        return $weight === 0 ? 1000 : intdiv($sum * 2 + $weight, 2 * $weight);
    }

    /**
     * @param  list<string>  $wanted
     */
    private function missingRequired(string $code, ?TermLevel $level, string $group, array $wanted): Reason
    {
        return new Reason(ReasonCode::RequiredSkillMissing, ReasonSeverity::HardFailure, PresetComponent::Skills, [
            'group' => $group,
            'wanted' => $wanted,
            'listingLevel' => $level?->value,
        ]);
    }

    /**
     * The strongest level of a term that covers the preset code, ignoring
     * exclusions, or null when the listing has no such term.
     *
     * @param  list<InputTerm>  $terms
     */
    private function strongestLevel(array $terms, string $code): ?TermLevel
    {
        $best = null;

        foreach ($terms as $term) {
            if (! $term->covers($code) || ! $term->level->isPresent()) {
                continue;
            }

            if ($best === null || $term->level->strength() > $best->strength()) {
                $best = $term->level;
            }
        }

        return $best;
    }

    private function seniority(PresetConfiguration $preset, EvaluationInput $input): Assessment
    {
        if ($preset->seniority === []) {
            return new Assessment(1000);
        }

        $levels = $input->allSeniorityCodes();

        if ($levels === []) {
            return $this->unknown($preset->unknownPolicies->seniority, PresetComponent::Seniority, ReasonCode::SeniorityUnknownAllowed, ReasonCode::SeniorityUnknownPenalized, ReasonCode::SeniorityUnknownRejected);
        }

        foreach ($levels as $level) {
            if (in_array($level, $preset->seniority, true)) {
                return new Assessment(1000, [new Reason(ReasonCode::SeniorityMatch, ReasonSeverity::Match, PresetComponent::Seniority, ['seniority' => $level])]);
            }
        }

        return new Assessment(0, [new Reason(ReasonCode::SeniorityMismatch, ReasonSeverity::HardFailure, PresetComponent::Seniority, [
            'seniority' => implode(', ', $levels),
            'wanted' => $preset->seniority,
        ])]);
    }

    private function location(PresetConfiguration $preset, EvaluationInput $input): Assessment
    {
        $parts = [];
        $reasons = [];

        if ($preset->workModes !== []) {
            $mode = $this->workMode($preset, $input);
            $parts[] = $mode->permille;
            $reasons = array_merge($reasons, $mode->reasons);
        }

        if ($preset->countries !== []) {
            $country = $this->country($preset, $input);
            $parts[] = $country->permille;
            $reasons = array_merge($reasons, $country->reasons);
        }

        if ($parts === []) {
            return new Assessment(1000);
        }

        return new Assessment(intdiv(array_sum($parts) * 2 + count($parts), 2 * count($parts)), $reasons);
    }

    private function workMode(PresetConfiguration $preset, EvaluationInput $input): Assessment
    {
        $modes = $input->allWorkModes();

        if ($modes === []) {
            return $this->unknown($preset->unknownPolicies->workMode, PresetComponent::Location, ReasonCode::WorkModeUnknownAllowed, ReasonCode::WorkModeUnknownPenalized, ReasonCode::WorkModeUnknownRejected);
        }

        $matched = null;

        foreach ($modes as $mode) {
            if (in_array($mode, $preset->workModes, true)) {
                $matched = $mode;

                break;
            }
        }

        if ($matched === null) {
            return new Assessment(0, [new Reason(ReasonCode::WorkModeMismatch, ReasonSeverity::HardFailure, PresetComponent::Location, [
                'workMode' => implode(', ', $modes),
                'wanted' => $preset->workModes,
            ])]);
        }

        $reasons = [new Reason(ReasonCode::WorkModeMatch, ReasonSeverity::Match, PresetComponent::Location, ['workMode' => $matched])];

        if ($matched !== 'hybrid' || $preset->maxOfficeDaysPerWeek === null) {
            return new Assessment(1000, $reasons);
        }

        if ($input->officeDaysPerWeek === null) {
            $office = $this->unknown($preset->unknownPolicies->officeFrequency, PresetComponent::Location, ReasonCode::OfficeFrequencyUnknownAllowed, ReasonCode::OfficeFrequencyUnknownPenalized, ReasonCode::OfficeFrequencyUnknownRejected);

            return new Assessment($office->permille, array_merge($reasons, $office->reasons));
        }

        if ($input->officeDaysPerWeek > $preset->maxOfficeDaysPerWeek) {
            return new Assessment(0, array_merge($reasons, [new Reason(ReasonCode::OfficeFrequencyTooHigh, ReasonSeverity::HardFailure, PresetComponent::Location, [
                'officeDaysPerWeek' => $input->officeDaysPerWeek,
                'maximum' => $preset->maxOfficeDaysPerWeek,
            ])]));
        }

        return new Assessment(1000, array_merge($reasons, [new Reason(ReasonCode::OfficeFrequencyOk, ReasonSeverity::Match, PresetComponent::Location, [
            'officeDaysPerWeek' => $input->officeDaysPerWeek,
            'maximum' => $preset->maxOfficeDaysPerWeek,
        ])]));
    }

    private function country(PresetConfiguration $preset, EvaluationInput $input): Assessment
    {
        $countries = [];

        foreach ($input->locations as $location) {
            if ($location->countryCode !== null) {
                $countries[] = strtoupper($location->countryCode);
            }
        }

        $countries = array_values(array_unique($countries));
        sort($countries, SORT_STRING);

        if ($countries === []) {
            return $this->unknown($preset->unknownPolicies->location, PresetComponent::Location, ReasonCode::LocationUnknownAllowed, ReasonCode::LocationUnknownPenalized, ReasonCode::LocationUnknownRejected);
        }

        $shared = array_values(array_intersect($countries, $preset->countries));

        if ($shared !== []) {
            return new Assessment(1000, [new Reason(ReasonCode::CountryMatch, ReasonSeverity::Match, PresetComponent::Location, ['countries' => $shared])]);
        }

        return new Assessment(0, [new Reason(ReasonCode::CountryMismatch, ReasonSeverity::HardFailure, PresetComponent::Location, [
            'countries' => $countries,
            'wanted' => $preset->countries,
        ])]);
    }

    private function contract(PresetConfiguration $preset, EvaluationInput $input): Assessment
    {
        if ($preset->contracts === []) {
            return new Assessment(1000);
        }

        $contracts = $input->contractCodes;

        foreach ($input->salaries as $salary) {
            if ($salary->contractCode !== null) {
                $contracts[] = $salary->contractCode;
            }
        }

        $contracts = array_values(array_unique($contracts));
        sort($contracts, SORT_STRING);

        if ($contracts === []) {
            return $this->unknown($preset->unknownPolicies->contract, PresetComponent::Contract, ReasonCode::ContractUnknownAllowed, ReasonCode::ContractUnknownPenalized, ReasonCode::ContractUnknownRejected);
        }

        $shared = array_values(array_intersect($contracts, $preset->contracts));

        if ($shared !== []) {
            return new Assessment(1000, [new Reason(ReasonCode::ContractMatch, ReasonSeverity::Match, PresetComponent::Contract, ['contracts' => $shared])]);
        }

        return new Assessment(0, [new Reason(ReasonCode::ContractMismatch, ReasonSeverity::HardFailure, PresetComponent::Contract, [
            'contracts' => $contracts,
            'wanted' => $preset->contracts,
        ])]);
    }

    /**
     * Compares advertised ranges only with a floor of the SAME currency, period,
     * tax basis and contract (docs/06, section 5). With several comparable
     * floors the listing needs to meet only one, because a listing may offer
     * B2B and employment and be right for either.
     */
    private function salary(PresetConfiguration $preset, EvaluationInput $input): Assessment
    {
        if (! $preset->considerSalary) {
            return new Assessment(1000, [new Reason(ReasonCode::SalaryNotConsidered, ReasonSeverity::Note, PresetComponent::Salary)]);
        }

        if ($input->salaries === []) {
            return $this->unknown($preset->unknownPolicies->salary, PresetComponent::Salary, ReasonCode::SalaryUnknownAllowed, ReasonCode::SalaryUnknownPenalized, ReasonCode::SalaryUnknownRejected);
        }

        if ($preset->salaryFloors === []) {
            return new Assessment(1000, [new Reason(ReasonCode::SalaryKnownNoFloor, ReasonSeverity::Match, PresetComponent::Salary, ['ranges' => count($input->salaries)])]);
        }

        $comparable = 0;
        $best = null;
        $bestEvidence = [];
        $lowest = [];

        $converts = $preset->convertsSalaryPeriods();

        foreach ($preset->salaryFloors as $floor) {
            foreach ($input->salaries as $range) {
                if ($range->currency !== $floor->currency || $range->taxBasis !== $floor->taxBasis || $range->contractCode !== $floor->contract) {
                    continue;
                }

                $converted = $range->period !== $floor->period;

                if ($converted && ! ($converts && SalaryPeriodConversion::isConvertible($range->period) && SalaryPeriodConversion::isConvertible($floor->period))) {
                    continue;
                }

                $comparable++;
                $upper = $range->upperBoundMinor();
                $evidence = [
                    'floor' => $floor->amount,
                    'currency' => $floor->currency,
                    'period' => $floor->period,
                    'taxBasis' => $floor->taxBasis,
                    'contract' => $floor->contract,
                    'listingUpperMinor' => $upper,
                ];
                $floorMinor = $floor->amount * 100;

                if ($converted) {
                    $floorMinor = (int) SalaryPeriodConversion::monthlyMinor($floorMinor, $floor->period);
                    $upper = (int) SalaryPeriodConversion::monthlyMinor($upper, $range->period);
                    $evidence += [
                        'converted' => true,
                        'fromPeriod' => $range->period,
                        'factor' => SalaryPeriodConversion::factor($range->period),
                        'listingMonthlyMinor' => $upper,
                        'floorMonthlyMinor' => $floorMinor,
                    ];
                }

                if ($upper < $floorMinor) {
                    $lowest = $lowest === [] ? $evidence : $lowest;

                    continue;
                }

                $permille = $this->salaryBand($upper, $floorMinor);

                if ($best === null || $permille > $best) {
                    $best = $permille;
                    $bestEvidence = $evidence;
                }
            }
        }

        if ($comparable === 0) {
            $policy = $preset->unknownPolicies->salary;

            if ($policy === UnknownPolicy::Reject) {
                return new Assessment(0, [new Reason(ReasonCode::SalaryIncomparable, ReasonSeverity::HardFailure, PresetComponent::Salary, ['policy' => $policy->value])]);
            }

            return new Assessment(
                $policy === UnknownPolicy::Allow ? self::UNKNOWN_ALLOWED : self::UNKNOWN_PENALIZED,
                [new Reason(ReasonCode::SalaryIncomparable, $policy === UnknownPolicy::Allow ? ReasonSeverity::Note : ReasonSeverity::Penalty, PresetComponent::Salary, ['policy' => $policy->value])],
            );
        }

        if ($best === null) {
            return new Assessment(0, [new Reason(ReasonCode::SalaryBelowMinimum, ReasonSeverity::HardFailure, PresetComponent::Salary, $lowest)]);
        }

        return new Assessment($best, [new Reason(ReasonCode::SalaryComparableAboveMinimum, ReasonSeverity::Match, PresetComponent::Salary, $bestEvidence)]);
    }

    /**
     * Fixed bands above the floor: at the floor 700, from +10% 850, from +25%
     * 950, from +50% 1000.
     */
    private function salaryBand(int $upperMinor, int $floorMinor): int
    {
        return match (true) {
            $upperMinor * 100 >= $floorMinor * 150 => 1000,
            $upperMinor * 100 >= $floorMinor * 125 => 950,
            $upperMinor * 100 >= $floorMinor * 110 => 850,
            default => 700,
        };
    }

    private function languages(PresetConfiguration $preset, EvaluationInput $input): Assessment
    {
        if ($preset->requiredLanguages === []) {
            return new Assessment(1000);
        }

        $missing = array_values(array_diff($preset->requiredLanguages, $input->languageCodes));

        if ($missing === []) {
            return new Assessment(1000, [new Reason(ReasonCode::LanguageMatch, ReasonSeverity::Match, null, ['languages' => $preset->requiredLanguages])]);
        }

        return new Assessment(1000, [new Reason(ReasonCode::RequiredLanguageMissing, ReasonSeverity::HardFailure, null, ['missing' => $missing])]);
    }

    private function employer(PresetConfiguration $preset, EvaluationInput $input): Assessment
    {
        $name = $input->employerName;

        if ($name !== null) {
            foreach ($preset->employerBlock as $blocked) {
                if (TextFolder::sameName($name, $blocked)) {
                    return new Assessment(1000, [new Reason(ReasonCode::EmployerBlocked, ReasonSeverity::HardFailure, null, ['employer' => $name])]);
                }
            }
        }

        if ($preset->employerAllow === []) {
            return new Assessment(1000);
        }

        foreach ($preset->employerAllow as $allowed) {
            if ($name !== null && TextFolder::sameName($name, $allowed)) {
                return new Assessment(1000);
            }
        }

        return new Assessment(1000, [new Reason(ReasonCode::EmployerNotAllowed, ReasonSeverity::HardFailure, null, ['employer' => $name])]);
    }

    /**
     * @return array{reasons: list<Reason>, adjustments: list<ScoreAdjustment>}
     */
    private function agency(PresetConfiguration $preset, EvaluationInput $input): array
    {
        if ($input->isAgency !== true || $preset->agencyPolicy === AgencyPolicy::Allow) {
            return ['reasons' => [], 'adjustments' => []];
        }

        if ($preset->agencyPolicy === AgencyPolicy::Reject) {
            return ['reasons' => [new Reason(ReasonCode::AgencyRejected, ReasonSeverity::HardFailure, null, ['employer' => $input->employerName])], 'adjustments' => []];
        }

        return [
            'reasons' => [new Reason(ReasonCode::AgencyPenalized, ReasonSeverity::Penalty, null, ['employer' => $input->employerName, 'points' => -self::AGENCY_PENALTY])],
            'adjustments' => [new ScoreAdjustment(ReasonCode::AgencyPenalized, -self::AGENCY_PENALTY)],
        ];
    }

    private function age(PresetConfiguration $preset, EvaluationInput $input, DateTimeImmutable $evaluatedAt): Assessment
    {
        if ($preset->maxListingAgeDays === null) {
            return new Assessment(1000);
        }

        $days = $this->ageInDays($input->publishedAt ?? $input->firstSeenAt, $evaluatedAt);

        if ($days <= $preset->maxListingAgeDays) {
            return new Assessment(1000);
        }

        return new Assessment(1000, [new Reason(ReasonCode::ListingTooOld, ReasonSeverity::HardFailure, PresetComponent::Freshness, ['ageDays' => $days, 'maximum' => $preset->maxListingAgeDays])]);
    }

    /**
     * Fixed bands on whole days since the source publication time, or since the
     * first sighting when the source gives none (and the reason says so).
     */
    private function freshness(EvaluationInput $input, DateTimeImmutable $evaluatedAt): Assessment
    {
        $fromPublication = $input->publishedAt !== null;
        $days = $this->ageInDays($input->publishedAt ?? $input->firstSeenAt, $evaluatedAt);

        $permille = match (true) {
            $days <= self::FRESHNESS_LIMIT_DAYS[0] => 1000,
            $days <= self::FRESHNESS_LIMIT_DAYS[1] => 750,
            $days <= self::FRESHNESS_LIMIT_DAYS[2] => 500,
            $days <= self::FRESHNESS_LIMIT_DAYS[3] => 250,
            default => 0,
        };

        return new Assessment($permille, [new Reason(
            $fromPublication ? ReasonCode::FreshnessFromPublication : ReasonCode::FreshnessFromFirstSeen,
            ReasonSeverity::Note,
            PresetComponent::Freshness,
            ['ageDays' => $days],
        )]);
    }

    private function ageInDays(DateTimeImmutable $since, DateTimeImmutable $until): int
    {
        return max(0, intdiv($until->getTimestamp() - $since->getTimestamp(), 86400));
    }

    /**
     * The share of preset-relevant fields the listing states, in permille.
     */
    private function completeness(PresetConfiguration $preset, EvaluationInput $input): int
    {
        $fields = [
            'published' => $input->publishedAt !== null,
        ];

        if ($preset->considerSalary) {
            $fields['salary'] = $input->salaries !== [];
        }

        if ($preset->roles !== [] || $preset->titleIncludeAny !== []) {
            $fields['role'] = $input->roleCode !== null;
        }

        if ($preset->seniority !== []) {
            $fields['seniority'] = $input->seniorityCode !== null;
        }

        if ($preset->workModes !== []) {
            $fields['workMode'] = $input->workMode !== null;
        }

        if ($preset->countries !== []) {
            $fields['country'] = array_filter($input->locations, static fn (InputLocation $location): bool => $location->countryCode !== null) !== [];
        }

        if ($preset->contracts !== []) {
            $fields['contract'] = $input->contractCodes !== [] || array_filter($input->salaries, static fn (InputSalary $salary): bool => $salary->contractCode !== null) !== [];
        }

        if ($preset->skills->allCodes() !== []) {
            $fields['skills'] = $input->terms !== [];
        }

        if ($preset->requiredLanguages !== []) {
            $fields['languages'] = $input->languageCodes !== [];
        }

        return $this->ratio(count(array_filter($fields)), count($fields));
    }

    private function unknown(UnknownPolicy $policy, PresetComponent $component, ReasonCode $allowed, ReasonCode $penalized, ReasonCode $rejected): Assessment
    {
        return match ($policy) {
            UnknownPolicy::Allow => new Assessment(self::UNKNOWN_ALLOWED, [new Reason($allowed, ReasonSeverity::Note, $component)]),
            UnknownPolicy::Penalize => new Assessment(self::UNKNOWN_PENALIZED, [new Reason($penalized, ReasonSeverity::Penalty, $component)]),
            UnknownPolicy::Reject => new Assessment(0, [new Reason($rejected, ReasonSeverity::HardFailure, $component)]),
        };
    }

    /**
     * A share in permille, rounded half up.
     */
    private function ratio(int $part, int $whole): int
    {
        return $whole === 0 ? 0 : intdiv($part * 1000 * 2 + $whole, 2 * $whole);
    }
}
