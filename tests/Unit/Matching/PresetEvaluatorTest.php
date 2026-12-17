<?php

namespace Tests\Unit\Matching;

use App\Modules\Matching\Domain\EvaluationInput;
use App\Modules\Matching\Domain\EvaluationResult;
use App\Modules\Matching\Domain\InputLocation;
use App\Modules\Matching\Domain\InputSalary;
use App\Modules\Matching\Domain\InputTerm;
use App\Modules\Matching\Domain\MatchingVersions;
use App\Modules\Matching\Domain\PresetComponent;
use App\Modules\Matching\Domain\PresetConfigurationParser;
use App\Modules\Matching\Domain\PresetEvaluator;
use App\Modules\Matching\Domain\Reason;
use App\Modules\Matching\Domain\ReasonCode;
use App\Modules\Matching\Domain\ReasonSeverity;
use App\Modules\Matching\Domain\ScoreComponent;
use App\Modules\Matching\Domain\TermLevel;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class PresetEvaluatorTest extends TestCase
{
    private const NOW = '2026-12-15 12:00:00';

    /**
     * The PHP / Laravel preset of docs/06 section 2 with a B2B floor.
     *
     * @return array<string, mixed>
     */
    private static function presetDocument(): array
    {
        return [
            'name' => 'PHP / Laravel Poland Remote',
            'roles' => ['backend', 'fullstack'],
            'titleIncludeAny' => ['PHP', 'Laravel', 'Backend Developer'],
            'titleExcludeAny' => ['WordPress', 'Magento', 'Drupal'],
            'skills' => [
                'requiredAny' => ['php', 'laravel'],
                'preferred' => ['postgresql', 'redis'],
                'excludedRequiredSkills' => ['wordpress'],
            ],
            'seniority' => ['mid', 'senior'],
            'workModes' => ['remote', 'hybrid'],
            'countries' => ['PL'],
            'maxOfficeDaysPerWeek' => 1,
            'contracts' => ['b2b', 'employment'],
            'salaryFloors' => [['amount' => 20000, 'currency' => 'PLN', 'period' => 'month', 'taxBasis' => 'net_plus_vat', 'contract' => 'b2b']],
            'unknownPolicies' => self::policies(),
        ];
    }

    /**
     * @param  array<string, string>  $overrides
     * @return array<string, string>
     */
    private static function policies(array $overrides = []): array
    {
        return array_replace(['salary' => 'penalize', 'seniority' => 'allow', 'workMode' => 'reject', 'contract' => 'reject', 'location' => 'allow'], $overrides);
    }

    /**
     * @return array<string, mixed>
     */
    private static function baseInput(): array
    {
        return [
            'sourceCode' => 'just_join_it',
            'title' => 'Senior PHP Developer',
            'roleCode' => 'backend',
            'seniorityCode' => 'senior',
            'workMode' => 'remote',
            'officeDaysPerWeek' => null,
            'locations' => [new InputLocation('PL', true)],
            'contractCodes' => ['b2b'],
            'salaries' => [new InputSalary(2200000, 2700000, 'PLN', 'month', 'net_plus_vat', 'b2b')],
            'terms' => [
                new InputTerm('php', TermLevel::Required),
                new InputTerm('laravel', TermLevel::Required),
                new InputTerm('postgresql', TermLevel::Required),
                new InputTerm('redis', TermLevel::Optional),
            ],
            'languageCodes' => [],
            'employerName' => 'Acme',
            'isAgency' => false,
            'publishedAt' => new DateTimeImmutable('2026-12-14 12:00:00'),
            'firstSeenAt' => new DateTimeImmutable('2026-12-14 13:00:00'),
        ];
    }

    /**
     * @param  array<string, mixed>  $presetOverrides
     * @param  array<string, mixed>  $inputOverrides
     */
    private function evaluate(array $presetOverrides = [], array $inputOverrides = [], string $at = self::NOW): EvaluationResult
    {
        $preset = (new PresetConfigurationParser)->parse(array_replace(self::presetDocument(), $presetOverrides));
        $input = new EvaluationInput(...array_replace(self::baseInput(), $inputOverrides));

        return (new PresetEvaluator)->evaluate($preset, $input, new DateTimeImmutable($at));
    }

    private function reason(EvaluationResult $result, ReasonCode $code): Reason
    {
        foreach ($result->reasons as $reason) {
            if ($reason->code === $code) {
                return $reason;
            }
        }

        $this->fail("No {$code->value} reason.");
    }

    /**
     * @return list<string>
     */
    private function codes(EvaluationResult $result): array
    {
        return array_map(static fn ($reason): string => $reason->code->value, $result->reasons);
    }

    /**
     * @return list<string>
     */
    private function hardCodes(EvaluationResult $result): array
    {
        return array_map(static fn ($reason): string => $reason->code->value, $result->hardFailures());
    }

    private function component(EvaluationResult $result, PresetComponent $component): ScoreComponent
    {
        foreach ($result->components as $candidate) {
            if ($candidate->component === $component) {
                return $candidate;
            }
        }

        $this->fail("No {$component->value} component.");
    }

    public function test_the_worked_example_of_the_documentation_is_eligible_and_fully_explained(): void
    {
        $result = $this->evaluate();

        $this->assertTrue($result->eligible);
        $this->assertSame([], $result->hardFailures());
        $this->assertSame(MatchingVersions::MATCHER, $result->matcherVersion);
        $this->assertSame(MatchingVersions::RANKING, $result->rankingVersion);

        $points = [];

        foreach ($result->components as $component) {
            $points[$component->component->value] = $component->points;
        }

        // Salary: 27 000 against a 20 000 floor is +35%, band 950: 15 x 0.95 rounds half up to 14.
        $this->assertSame(['role' => 25, 'skills' => 25, 'seniority' => 10, 'salary' => 14, 'location' => 10, 'contract' => 5, 'freshness' => 5, 'completeness' => 5], $points);
        $this->assertSame(99, $result->score);

        foreach ([ReasonCode::TitleRoleMatch, ReasonCode::RoleMatch, ReasonCode::RequiredSkillMatch, ReasonCode::SalaryComparableAboveMinimum, ReasonCode::CountryMatch, ReasonCode::FreshnessFromPublication] as $expected) {
            $this->assertContains($expected->value, $this->codes($result));
        }
    }

    public function test_the_same_input_gives_byte_identical_json_and_the_input_order_does_not_matter(): void
    {
        $first = $this->evaluate()->canonicalJson();

        $shuffled = $this->evaluate([], [
            'terms' => array_reverse(self::baseInput()['terms']),
            'locations' => [new InputLocation('PL', true), new InputLocation(null, true)],
        ])->canonicalJson();
        $withExtraNoise = $this->evaluate([], ['locations' => [new InputLocation(null, true), new InputLocation('PL', true)]])->canonicalJson();

        $this->assertSame($first, $this->evaluate()->canonicalJson());
        $this->assertSame($first, $shuffled);
        $this->assertSame($first, $withExtraNoise);
    }

    public function test_the_evaluation_time_is_the_only_clock_the_result_depends_on(): void
    {
        $now = $this->evaluate()->canonicalJson();
        $later = $this->evaluate([], [], '2027-01-20 12:00:00')->canonicalJson();

        $this->assertNotSame($now, $later);
        $this->assertSame($later, $this->evaluate([], [], '2027-01-20 12:00:00')->canonicalJson());
    }

    public function test_equivalent_weights_normalise_to_the_same_result(): void
    {
        $doubled = ['role' => 50, 'skills' => 50, 'seniority' => 20, 'salary' => 30, 'location' => 20, 'contract' => 10, 'freshness' => 10, 'completeness' => 10];

        $this->assertSame($this->evaluate()->canonicalJson(), $this->evaluate(['weights' => $doubled])->canonicalJson());
    }

    /**
     * Every case: [preset overrides, input overrides, expected reason code, eligible].
     *
     * @return array<string, array{array<string, mixed>, array<string, mixed>, ReasonCode, bool}>
     */
    public static function scenarios(): array
    {
        $unknownPolicy = static fn (string $field, string $policy): array => ['unknownPolicies' => self::policies([$field => $policy])];
        $salaryOf = static fn (int $min, int $max, string $basis = 'net_plus_vat', ?string $contract = 'b2b', string $period = 'month', string $currency = 'PLN'): array => [
            new InputSalary($min, $max, $currency, $period, $basis, $contract),
        ];

        $cases = [
            // Hard failures.
            'source outside the allowlist' => [['sourceAllowlist' => ['bulldogjob']], [], ReasonCode::SourceNotAllowed, false],
            'excluded title phrase' => [[], ['title' => 'WordPress / PHP Developer'], ReasonCode::TitleExcludedPhrase, false],
            'role and title both miss' => [[], ['title' => 'Manual Tester', 'roleCode' => 'qa'], ReasonCode::RoleMismatch, false],
            'no required skill covered' => [[], ['terms' => [new InputTerm('java', TermLevel::Required)]], ReasonCode::RequiredSkillMissing, false],
            'a required-all skill is missing' => [['skills' => ['requiredAll' => ['php', 'docker'], 'excludedRequiredSkills' => ['wordpress']]], [], ReasonCode::RequiredSkillMissing, false],
            'an excluded skill is required' => [[], ['terms' => [new InputTerm('php', TermLevel::Required), new InputTerm('wordpress', TermLevel::Required)]], ReasonCode::ExcludedSkillRequired, false],
            'seniority outside the set' => [[], ['seniorityCode' => 'junior'], ReasonCode::SeniorityMismatch, false],
            'work mode outside the set' => [[], ['workMode' => 'onsite'], ReasonCode::WorkModeMismatch, false],
            'too many office days' => [[], ['workMode' => 'hybrid', 'officeDaysPerWeek' => 3], ReasonCode::OfficeFrequencyTooHigh, false],
            'country outside the set' => [[], ['locations' => [new InputLocation('DE', false)]], ReasonCode::CountryMismatch, false],
            'contract outside the set' => [[], ['contractCodes' => ['mandate'], 'salaries' => []], ReasonCode::ContractMismatch, false],
            'salary below a comparable floor' => [[], ['salaries' => $salaryOf(1500000, 1800000)], ReasonCode::SalaryBelowMinimum, false],
            'required language missing' => [['requiredLanguages' => ['english']], [], ReasonCode::RequiredLanguageMissing, false],
            'blocked employer' => [['employerBlock' => ['acme']], [], ReasonCode::EmployerBlocked, false],
            'employer not on the allow list' => [['employerAllow' => ['Globex']], [], ReasonCode::EmployerNotAllowed, false],
            'agency rejected' => [['agencyPolicy' => 'reject'], ['isAgency' => true], ReasonCode::AgencyRejected, false],
            'listing too old' => [['maxListingAgeDays' => 5], ['publishedAt' => new DateTimeImmutable('2026-12-01 12:00:00')], ReasonCode::ListingTooOld, false],
            'score below the threshold' => [['eligibilityThreshold' => 100, 'notificationThreshold' => 100], [], ReasonCode::ScoreBelowThreshold, false],

            // Unknown values, rejected.
            'unknown seniority rejected' => [$unknownPolicy('seniority', 'reject'), ['seniorityCode' => null], ReasonCode::SeniorityUnknownRejected, false],
            'unknown work mode rejected' => [[], ['workMode' => null], ReasonCode::WorkModeUnknownRejected, false],
            'unknown office days rejected' => [$unknownPolicy('officeFrequency', 'reject'), ['workMode' => 'hybrid', 'officeDaysPerWeek' => null], ReasonCode::OfficeFrequencyUnknownRejected, false],
            'unknown location rejected' => [$unknownPolicy('location', 'reject'), ['locations' => []], ReasonCode::LocationUnknownRejected, false],
            'unknown contract rejected' => [[], ['contractCodes' => [], 'salaries' => []], ReasonCode::ContractUnknownRejected, false],
            'unknown salary rejected' => [$unknownPolicy('salary', 'reject'), ['salaries' => []], ReasonCode::SalaryUnknownRejected, false],
            'incomparable salary rejected' => [$unknownPolicy('salary', 'reject'), ['salaries' => $salaryOf(1800000, 2500000, 'gross', 'employment')], ReasonCode::SalaryIncomparable, false],

            // Unknown values, allowed and penalised.
            'unknown seniority allowed' => [[], ['seniorityCode' => null], ReasonCode::SeniorityUnknownAllowed, true],
            'unknown seniority penalized' => [$unknownPolicy('seniority', 'penalize'), ['seniorityCode' => null], ReasonCode::SeniorityUnknownPenalized, true],
            'unknown work mode allowed' => [$unknownPolicy('workMode', 'allow'), ['workMode' => null], ReasonCode::WorkModeUnknownAllowed, true],
            'unknown work mode penalized' => [$unknownPolicy('workMode', 'penalize'), ['workMode' => null], ReasonCode::WorkModeUnknownPenalized, true],
            'unknown office days allowed' => [$unknownPolicy('officeFrequency', 'allow'), ['workMode' => 'hybrid', 'officeDaysPerWeek' => null], ReasonCode::OfficeFrequencyUnknownAllowed, true],
            'unknown office days penalized' => [$unknownPolicy('officeFrequency', 'penalize'), ['workMode' => 'hybrid', 'officeDaysPerWeek' => null], ReasonCode::OfficeFrequencyUnknownPenalized, true],
            'unknown location allowed' => [[], ['locations' => []], ReasonCode::LocationUnknownAllowed, true],
            'unknown location penalized' => [$unknownPolicy('location', 'penalize'), ['locations' => []], ReasonCode::LocationUnknownPenalized, true],
            'unknown contract allowed' => [$unknownPolicy('contract', 'allow'), ['contractCodes' => [], 'salaries' => []], ReasonCode::ContractUnknownAllowed, true],
            'unknown contract penalized' => [$unknownPolicy('contract', 'penalize'), ['contractCodes' => [], 'salaries' => []], ReasonCode::ContractUnknownPenalized, true],
            'unknown salary allowed' => [$unknownPolicy('salary', 'allow'), ['salaries' => []], ReasonCode::SalaryUnknownAllowed, true],
            'unknown salary penalized' => [[], ['salaries' => []], ReasonCode::SalaryUnknownPenalized, true],
            'incomparable salary allowed' => [$unknownPolicy('salary', 'allow'), ['salaries' => $salaryOf(1800000, 2500000, 'gross', 'employment')], ReasonCode::SalaryIncomparable, true],
            'incomparable salary penalized' => [[], ['salaries' => $salaryOf(1800000, 2500000, 'gross', 'employment')], ReasonCode::SalaryIncomparable, true],

            // Matches and notes.
            'office days within the limit' => [[], ['workMode' => 'hybrid', 'officeDaysPerWeek' => 1], ReasonCode::OfficeFrequencyOk, true],
            'language present' => [['requiredLanguages' => ['english']], ['languageCodes' => ['english']], ReasonCode::LanguageMatch, true],
            'salary known without a floor' => [['salaryFloors' => []], [], ReasonCode::SalaryKnownNoFloor, true],
            'excluded skill only mentioned' => [[], ['terms' => [new InputTerm('php', TermLevel::Required), new InputTerm('wordpress', TermLevel::Mentioned)]], ReasonCode::ExcludedSkillMentioned, true],
            'skill that is only optional' => [[], ['terms' => [new InputTerm('php', TermLevel::Required), new InputTerm('laravel', TermLevel::Optional)]], ReasonCode::RequiredSkillOptionalOnly, true],
            'agency penalised' => [['agencyPolicy' => 'penalize'], ['isAgency' => true], ReasonCode::AgencyPenalized, true],
            'freshness from first sighting' => [[], ['publishedAt' => null], ReasonCode::FreshnessFromFirstSeen, true],
            'title only match' => [[], ['roleCode' => null], ReasonCode::TitleRoleMatch, true],
            'stack mostly unknown to the preset' => [[], ['terms' => [new InputTerm('php', TermLevel::Required), new InputTerm('java', TermLevel::Required)]], ReasonCode::StackFit, true],
            'salary not considered' => [['considerSalary' => false], ['salaries' => []], ReasonCode::SalaryNotConsidered, true],
        ];

        return array_map(static fn (array $case): array => $case, $cases);
    }

    /**
     * @param  array<string, mixed>  $presetOverrides
     * @param  array<string, mixed>  $inputOverrides
     */
    #[DataProvider('scenarios')]
    public function test_each_rule_produces_its_stable_reason_code(array $presetOverrides, array $inputOverrides, ReasonCode $expected, bool $eligible): void
    {
        $result = $this->evaluate($presetOverrides, $inputOverrides);

        $this->assertContains($expected->value, $this->codes($result));
        $this->assertSame($eligible, $result->eligible, implode(',', $this->hardCodes($result)));

        if (! $eligible) {
            $this->assertContains($expected->value, $this->hardCodes($result));
        }
    }

    public function test_every_reason_code_is_produced_by_some_scenario(): void
    {
        $seen = [];

        foreach (self::scenarios() as [$presetOverrides, $inputOverrides]) {
            foreach ($this->codes($this->evaluate($presetOverrides, $inputOverrides)) as $code) {
                $seen[$code] = true;
            }
        }

        $worked = $this->codes($this->evaluate());

        foreach ($worked as $code) {
            $seen[$code] = true;
        }

        $all = array_map(static fn (ReasonCode $code): string => $code->value, ReasonCode::cases());
        $missing = array_values(array_diff($all, array_keys($seen)));

        $this->assertSame([], $missing, 'Reason codes with no scenario: '.implode(', ', $missing));
    }

    public function test_components_and_adjustments_reconcile_with_the_score_in_every_scenario(): void
    {
        foreach (array_merge([[[], []]], array_map(static fn (array $case): array => [$case[0], $case[1]], self::scenarios())) as [$presetOverrides, $inputOverrides]) {
            $result = $this->evaluate($presetOverrides, $inputOverrides);
            $sum = array_sum(array_map(static fn (ScoreComponent $component): int => $component->points, $result->components))
                + array_sum(array_map(static fn ($adjustment): int => $adjustment->points, $result->adjustments));

            $this->assertSame(max(0, min(100, $sum)), $result->score);
            $this->assertCount(8, $result->components);
            $this->assertSame(100, array_sum(array_map(static fn (ScoreComponent $component): int => $component->maxPoints, $result->components)));

            foreach ($result->components as $component) {
                $this->assertSame(ScoreComponent::pointsFor($component->maxPoints, $component->permille), $component->points);
                $this->assertGreaterThanOrEqual(0, $component->points);
                $this->assertLessThanOrEqual($component->maxPoints, $component->points);
            }
        }
    }

    public function test_an_ineligible_result_is_still_explained_by_every_reason(): void
    {
        $result = $this->evaluate([], ['title' => 'WordPress Developer', 'seniorityCode' => 'junior']);

        $this->assertFalse($result->eligible);
        $this->assertEqualsCanonicalizing([ReasonCode::TitleExcludedPhrase->value, ReasonCode::SeniorityMismatch->value], $this->hardCodes($result));
        $this->assertContains(ReasonCode::SalaryComparableAboveMinimum->value, $this->codes($result));
    }

    public function test_unknown_values_earn_the_documented_fractions(): void
    {
        $seniority = fn (string $policy) => $this->component($this->evaluate(['unknownPolicies' => self::policies(['seniority' => $policy])], ['seniorityCode' => null]), PresetComponent::Seniority);

        $this->assertSame(700, $seniority('allow')->permille);
        $this->assertSame(350, $seniority('penalize')->permille);
        $this->assertSame(0, $seniority('reject')->permille);

        $salary = $this->evaluate([], ['salaries' => []]);

        $this->assertSame(350, $this->component($salary, PresetComponent::Salary)->permille);
    }

    public function test_a_listing_open_to_several_levels_matches_when_any_level_is_wanted(): void
    {
        $result = $this->evaluate(['seniority' => ['senior']], ['seniorityCode' => 'mid', 'seniorityCodes' => ['mid', 'senior']]);

        $this->assertTrue($result->eligible);
        $this->assertContains(ReasonCode::SeniorityMatch->value, $this->codes($result));
        $this->assertSame(1000, $this->component($result, PresetComponent::Seniority)->permille);

        $mismatch = $this->evaluate(['seniority' => ['lead']], ['seniorityCode' => 'mid', 'seniorityCodes' => ['mid', 'senior']]);
        $this->assertFalse($mismatch->eligible);
        $this->assertContains(ReasonCode::SeniorityMismatch->value, $this->hardCodes($mismatch));
    }

    public function test_a_listing_offering_several_work_modes_matches_when_any_mode_is_wanted(): void
    {
        $result = $this->evaluate(['workModes' => ['hybrid']], ['workMode' => 'remote', 'workModes' => ['remote', 'hybrid'], 'officeDaysPerWeek' => 1]);

        $this->assertTrue($result->eligible);
        $this->assertContains(ReasonCode::WorkModeMatch->value, $this->codes($result));

        // The office-day limit applies to the hybrid mode it matched.
        $tooManyDays = $this->evaluate(['workModes' => ['hybrid']], ['workMode' => 'remote', 'workModes' => ['remote', 'hybrid'], 'officeDaysPerWeek' => 3]);
        $this->assertContains(ReasonCode::OfficeFrequencyTooHigh->value, $this->hardCodes($tooManyDays));

        // A remote match ignores the office days of the hybrid alternative.
        $remote = $this->evaluate(['workModes' => ['remote']], ['workMode' => 'remote', 'workModes' => ['remote', 'hybrid'], 'officeDaysPerWeek' => 3]);
        $this->assertTrue($remote->eligible);

        $mismatch = $this->evaluate(['workModes' => ['remote']], ['workMode' => 'hybrid', 'workModes' => ['hybrid', 'onsite']]);
        $this->assertContains(ReasonCode::WorkModeMismatch->value, $this->hardCodes($mismatch));
    }

    public function test_the_location_component_averages_the_work_mode_and_the_country(): void
    {
        $unknownCountry = $this->evaluate([], ['locations' => []]);

        $this->assertSame(850, $this->component($unknownCountry, PresetComponent::Location)->permille);
        $this->assertSame(1000, $this->component($this->evaluate(['countries' => []], ['locations' => []]), PresetComponent::Location)->permille);
    }

    /**
     * @return array<string, array{int, int}>
     */
    public static function salaryBands(): array
    {
        return [
            'exactly at the floor' => [2000000, 700],
            'just below +10%' => [2199999, 700],
            '+10%' => [2200000, 850],
            '+25%' => [2500000, 950],
            '+49%' => [2979999, 950],
            '+50%' => [3000000, 1000],
            'far above' => [9000000, 1000],
        ];
    }

    #[DataProvider('salaryBands')]
    public function test_the_salary_component_uses_fixed_bands_above_the_floor(int $upperMinor, int $permille): void
    {
        $result = $this->evaluate([], ['salaries' => [new InputSalary(1000000, $upperMinor, 'PLN', 'month', 'net_plus_vat', 'b2b')]]);

        $this->assertSame($permille, $this->component($result, PresetComponent::Salary)->permille);
        $this->assertTrue($result->eligible);
    }

    public function test_an_open_ended_range_is_compared_by_its_lower_bound(): void
    {
        $meets = $this->evaluate([], ['salaries' => [new InputSalary(2100000, null, 'PLN', 'month', 'net_plus_vat', 'b2b')]]);
        $short = $this->evaluate([], ['salaries' => [new InputSalary(1900000, null, 'PLN', 'month', 'net_plus_vat', 'b2b')]]);

        $this->assertTrue($meets->eligible);
        $this->assertContains(ReasonCode::SalaryBelowMinimum->value, $this->hardCodes($short));
    }

    public function test_b2b_net_plus_vat_is_never_compared_with_employment_gross(): void
    {
        $gross = new InputSalary(2500000, 3000000, 'PLN', 'month', 'gross', 'employment');
        $result = $this->evaluate([], ['salaries' => [$gross], 'contractCodes' => ['employment']]);

        $this->assertContains(ReasonCode::SalaryIncomparable->value, $this->codes($result));
        $this->assertNotContains(ReasonCode::SalaryComparableAboveMinimum->value, $this->codes($result));
        $this->assertNotContains(ReasonCode::SalaryBelowMinimum->value, $this->codes($result));
    }

    public function test_currency_and_period_must_match_too(): void
    {
        foreach ([
            new InputSalary(100, 200, 'EUR', 'month', 'net_plus_vat', 'b2b'),
            new InputSalary(100, 200, 'PLN', 'hour', 'net_plus_vat', 'b2b'),
            new InputSalary(100, 200, 'PLN', 'year', 'net_plus_vat', 'b2b'),
        ] as $salary) {
            $result = $this->evaluate([], ['salaries' => [$salary]]);

            $this->assertContains(ReasonCode::SalaryIncomparable->value, $this->codes($result));
            $this->assertNotContains(ReasonCode::SalaryBelowMinimum->value, $this->codes($result));
        }
    }

    public function test_with_several_floors_meeting_one_comparable_floor_is_enough(): void
    {
        $floors = [
            ['amount' => 20000, 'currency' => 'PLN', 'period' => 'month', 'taxBasis' => 'net_plus_vat', 'contract' => 'b2b'],
            ['amount' => 16000, 'currency' => 'PLN', 'period' => 'month', 'taxBasis' => 'gross', 'contract' => 'employment'],
        ];
        $b2bLow = new InputSalary(1500000, 1800000, 'PLN', 'month', 'net_plus_vat', 'b2b');
        $employmentOk = new InputSalary(1700000, 2000000, 'PLN', 'month', 'gross', 'employment');

        $either = $this->evaluate(['salaryFloors' => $floors], ['salaries' => [$b2bLow, $employmentOk]]);
        $both = $this->evaluate(['salaryFloors' => $floors], ['salaries' => [$b2bLow, new InputSalary(1000000, 1200000, 'PLN', 'month', 'gross', 'employment')]]);

        $this->assertContains(ReasonCode::SalaryComparableAboveMinimum->value, $this->codes($either));
        $this->assertNotContains(ReasonCode::SalaryBelowMinimum->value, $this->hardCodes($either));
        $this->assertContains(ReasonCode::SalaryBelowMinimum->value, $this->hardCodes($both));
    }

    public function test_php_8_covers_a_required_php_term_through_its_parent(): void
    {
        $result = $this->evaluate([], ['terms' => [new InputTerm('php-8', TermLevel::Required, ['php'])]]);

        $this->assertTrue($result->eligible);
        $this->assertContains(ReasonCode::RequiredSkillMatch->value, $this->codes($result));

        $withoutParent = $this->evaluate([], ['terms' => [new InputTerm('php-8', TermLevel::Required, [])]]);

        $this->assertContains(ReasonCode::RequiredSkillMissing->value, $this->hardCodes($withoutParent));
    }

    public function test_a_child_framework_covers_its_parent_language(): void
    {
        $result = $this->evaluate(['skills' => ['requiredAll' => ['php'], 'excludedRequiredSkills' => ['wordpress']]], ['terms' => [new InputTerm('laravel', TermLevel::Required, ['php'])]]);

        $this->assertTrue($result->eligible);
    }

    /**
     * @return array<string, array{TermLevel, bool}>
     */
    public static function playwrightLevels(): array
    {
        return [
            'required' => [TermLevel::Required, true],
            'mentioned in the stack' => [TermLevel::Mentioned, true],
            'preferred' => [TermLevel::Preferred, false],
            'optional' => [TermLevel::Optional, false],
            'explicitly excluded' => [TermLevel::Excluded, false],
        ];
    }

    #[DataProvider('playwrightLevels')]
    public function test_required_playwright_experience_is_told_apart_from_optional(TermLevel $level, bool $eligible): void
    {
        $result = $this->evaluate(
            [
                'roles' => ['qa'],
                'titleIncludeAny' => ['QA Automation'],
                'titleExcludeAny' => [],
                'skills' => ['requiredAny' => ['playwright'], 'preferred' => ['typescript']],
            ],
            ['title' => 'QA Automation Engineer', 'roleCode' => 'qa', 'terms' => [new InputTerm('playwright', $level), new InputTerm('typescript', TermLevel::Preferred)]],
        );

        $this->assertSame($eligible, $result->eligible, implode(',', $this->hardCodes($result)));

        if (! $eligible && $level !== TermLevel::Excluded) {
            $this->assertContains(ReasonCode::RequiredSkillOptionalOnly->value, $this->codes($result));
            $this->assertContains(ReasonCode::RequiredSkillMissing->value, $this->hardCodes($result), 'A nice-to-have skill does not meet a required group.');
        }
    }

    public function test_a_stored_schema_1_preset_penalizes_unknown_office_days_instead_of_rejecting(): void
    {
        // Schema 1 presets reused the work mode policy (here: reject) for
        // office days; the upgrade on parse gives them their own `penalize`.
        $result = $this->evaluate(['schemaVersion' => 1], ['workMode' => 'hybrid', 'officeDaysPerWeek' => null]);

        $this->assertTrue($result->eligible, implode(',', $this->hardCodes($result)));
        $this->assertContains(ReasonCode::OfficeFrequencyUnknownPenalized->value, $this->codes($result));
        $this->assertNotContains(ReasonCode::OfficeFrequencyUnknownRejected->value, $this->codes($result));
    }

    public function test_known_office_days_within_the_maximum_match(): void
    {
        $result = $this->evaluate([], ['workMode' => 'hybrid', 'officeDaysPerWeek' => 1]);

        $this->assertTrue($result->eligible);
        $this->assertContains(ReasonCode::OfficeFrequencyOk->value, $this->codes($result));
    }

    public function test_wordpress_only_roles_are_told_apart_from_php_backend_roles(): void
    {
        $backend = $this->evaluate();
        $wordpressTitle = $this->evaluate([], ['title' => 'WordPress Developer (PHP)']);
        $wordpressStack = $this->evaluate([], ['terms' => [new InputTerm('php', TermLevel::Required), new InputTerm('wordpress', TermLevel::Required)]]);

        $this->assertTrue($backend->eligible);
        $this->assertContains(ReasonCode::TitleExcludedPhrase->value, $this->hardCodes($wordpressTitle));
        $this->assertContains(ReasonCode::ExcludedSkillRequired->value, $this->hardCodes($wordpressStack));
    }

    public function test_a_title_phrase_matches_whole_words_only(): void
    {
        $result = $this->evaluate(['roles' => [], 'titleIncludeAny' => ['Go'], 'skills' => ['preferred' => ['redis']]], ['title' => 'Django Developer', 'roleCode' => null]);

        $this->assertContains(ReasonCode::RoleMismatch->value, $this->hardCodes($result));
    }

    public function test_role_fit_is_graded_by_how_much_evidence_there_is(): void
    {
        $both = $this->evaluate();
        $roleOnly = $this->evaluate([], ['title' => 'Senior Engineer']);
        $titleOnly = $this->evaluate([], ['roleCode' => null]);

        $this->assertSame(1000, $this->component($both, PresetComponent::Role)->permille);
        $this->assertSame(800, $this->component($roleOnly, PresetComponent::Role)->permille);
        $this->assertSame(600, $this->component($titleOnly, PresetComponent::Role)->permille);
    }

    public function test_the_skill_fit_weights_required_preferred_and_stack_coverage(): void
    {
        $preferredHalf = $this->evaluate([], ['terms' => [new InputTerm('php', TermLevel::Required), new InputTerm('redis', TermLevel::Preferred)]]);
        $preferredNone = $this->evaluate([], ['terms' => [new InputTerm('php', TermLevel::Required)]]);

        // The listing requires only php, which the preset knows: stack 1.0.
        // 0.6 x 1.0 + 0.2 x 0.5 + 0.2 x 1.0 = 0.90 and 0.6 x 1.0 + 0.2 x 0 + 0.2 x 1.0 = 0.80.
        $this->assertSame(900, $this->component($preferredHalf, PresetComponent::Skills)->permille);
        $this->assertSame(800, $this->component($preferredNone, PresetComponent::Skills)->permille);
    }

    public function test_an_excluded_term_does_not_count_as_coverage(): void
    {
        $result = $this->evaluate([], ['terms' => [new InputTerm('php', TermLevel::Required), new InputTerm('redis', TermLevel::Excluded)]]);

        $this->assertSame(900 - 100, $this->component($result, PresetComponent::Skills)->permille);
    }

    /**
     * Skills = 0.6 x required + 0.2 x preferred + 0.2 x stack; the preset
     * requires php or laravel and prefers postgresql and redis.
     *
     * @return array<string, array{list<InputTerm>, int, list<string>, list<string>, ReasonSeverity}>
     */
    public static function stackFits(): array
    {
        return [
            'every required skill known' => [
                [new InputTerm('php', TermLevel::Required), new InputTerm('laravel', TermLevel::Required), new InputTerm('postgresql', TermLevel::Required)],
                900, ['laravel', 'php', 'postgresql'], [], ReasonSeverity::Match,
            ],
            'two of three known' => [
                [new InputTerm('php', TermLevel::Required), new InputTerm('redis', TermLevel::Required), new InputTerm('java', TermLevel::Required)],
                833, ['php', 'redis'], ['java'], ReasonSeverity::Note,
            ],
            'one of four known' => [
                [new InputTerm('php', TermLevel::Required), new InputTerm('java', TermLevel::Required), new InputTerm('kotlin', TermLevel::Required), new InputTerm('scala', TermLevel::Required)],
                650, ['php'], ['java', 'kotlin', 'scala'], ReasonSeverity::Note,
            ],
        ];
    }

    /**
     * @param  list<InputTerm>  $terms
     * @param  list<string>  $covered
     * @param  list<string>  $uncovered
     */
    #[DataProvider('stackFits')]
    public function test_stack_fit_is_the_share_of_the_listings_required_skills_the_preset_knows(array $terms, int $skillsPermille, array $covered, array $uncovered, ReasonSeverity $severity): void
    {
        $result = $this->evaluate([], ['terms' => $terms]);
        $stack = $this->reason($result, ReasonCode::StackFit);

        $this->assertSame(['covered' => $covered, 'uncovered' => $uncovered], $stack->evidence);
        $this->assertSame($severity, $stack->severity);
        $this->assertSame($skillsPermille, $this->component($result, PresetComponent::Skills)->permille);
    }

    public function test_a_neutral_preset_skill_counts_as_known_stack_but_not_as_preferred(): void
    {
        $result = $this->evaluate(
            ['skills' => ['requiredAny' => ['php'], 'neutral' => ['docker']]],
            ['terms' => [new InputTerm('php', TermLevel::Required), new InputTerm('docker', TermLevel::Required)]],
        );

        $this->assertSame(['covered' => ['docker', 'php'], 'uncovered' => []], $this->reason($result, ReasonCode::StackFit)->evidence);
        // No preferred group: 0.6 x 1.0 + 0.2 x 1.0 over 0.8 = 1.0.
        $this->assertSame(1000, $this->component($result, PresetComponent::Skills)->permille);
    }

    public function test_a_listing_without_required_skills_keeps_the_ranking_1_skill_formula(): void
    {
        $result = $this->evaluate([], ['terms' => [new InputTerm('php', TermLevel::Mentioned), new InputTerm('redis', TermLevel::Optional)]]);

        $this->assertNotContains(ReasonCode::StackFit->value, $this->codes($result));
        // 0.7 x 1.0 + 0.3 x 0.5 = 0.85, as before ranking-2.
        $this->assertSame(850, $this->component($result, PresetComponent::Skills)->permille);
    }

    public function test_a_preset_that_does_not_consider_salary_never_fails_or_penalises_on_pay(): void
    {
        $belowFloor = $this->evaluate(['considerSalary' => false], ['salaries' => [new InputSalary(100000, 200000, 'PLN', 'month', 'net_plus_vat', 'b2b')]]);
        $unknown = $this->evaluate(['considerSalary' => false, 'unknownPolicies' => self::policies(['salary' => 'reject'])], ['salaries' => []]);

        foreach ([$belowFloor, $unknown] as $result) {
            $this->assertTrue($result->eligible, implode(',', $this->hardCodes($result)));
            $this->assertSame([ReasonCode::SalaryNotConsidered->value], array_values(array_filter($this->codes($result), static fn (string $code): bool => str_starts_with($code, 'SALARY_'))));
            $this->assertSame(ReasonSeverity::Note, $this->reason($result, ReasonCode::SalaryNotConsidered)->severity);

            $salary = $this->component($result, PresetComponent::Salary);
            $this->assertSame(0, $salary->maxPoints);
            $this->assertSame(0, $salary->points);
            $this->assertSame(100, array_sum(array_map(static fn (ScoreComponent $component): int => $component->maxPoints, $result->components)));
        }
    }

    public function test_leaving_salary_out_shares_its_weight_and_drops_it_from_completeness(): void
    {
        $considered = $this->evaluate([], ['salaries' => []]);
        $ignored = $this->evaluate(['considerSalary' => false], ['salaries' => []]);

        $this->assertSame(15, $this->component($considered, PresetComponent::Salary)->maxPoints);
        $this->assertGreaterThan($this->component($considered, PresetComponent::Role)->maxPoints, $this->component($ignored, PresetComponent::Role)->maxPoints);
        // Without salary the listing states every field the preset asks about.
        $this->assertLessThan(1000, $this->component($considered, PresetComponent::Completeness)->permille);
        $this->assertSame(1000, $this->component($ignored, PresetComponent::Completeness)->permille);
    }

    /**
     * @return array<string, array{InputSalary, string, bool}>
     */
    public static function periodConversions(): array
    {
        // The floor is 20 000 PLN a month, net + VAT, B2B.
        return [
            'an hourly rate above the floor' => [new InputSalary(12000, 15000, 'PLN', 'hour', 'net_plus_vat', 'b2b'), 'SALARY_COMPARABLE_ABOVE_MINIMUM', true],
            'an hourly rate below the floor' => [new InputSalary(8000, 11000, 'PLN', 'hour', 'net_plus_vat', 'b2b'), 'SALARY_BELOW_MINIMUM', false],
            'a daily rate above the floor' => [new InputSalary(100000, 120000, 'PLN', 'day', 'net_plus_vat', 'b2b'), 'SALARY_COMPARABLE_ABOVE_MINIMUM', true],
            'a yearly amount above the floor' => [new InputSalary(24000000, 30000000, 'PLN', 'year', 'net_plus_vat', 'b2b'), 'SALARY_COMPARABLE_ABOVE_MINIMUM', true],
            'an unknown period is never converted' => [new InputSalary(12000, 15000, 'PLN', 'unknown', 'net_plus_vat', 'b2b'), 'SALARY_INCOMPARABLE', true],
        ];
    }

    #[DataProvider('periodConversions')]
    public function test_period_conversion_compares_other_periods_as_monthly(InputSalary $salary, string $expected, bool $eligible): void
    {
        $result = $this->evaluate(['salaryConversion' => 'period'], ['salaries' => [$salary]]);

        $this->assertContains($expected, $this->codes($result));
        $this->assertSame($eligible, $result->eligible, implode(',', $this->hardCodes($result)));
    }

    public function test_converted_salary_evidence_states_the_factor_and_the_monthly_amounts(): void
    {
        $result = $this->evaluate(['salaryConversion' => 'period'], ['salaries' => [new InputSalary(12000, 15000, 'PLN', 'hour', 'net_plus_vat', 'b2b')]]);
        $evidence = $this->reason($result, ReasonCode::SalaryComparableAboveMinimum)->evidence;

        $this->assertTrue($evidence['converted']);
        $this->assertSame('hour', $evidence['fromPeriod']);
        $this->assertSame('168', $evidence['factor']);
        $this->assertSame(15000 * 168, $evidence['listingMonthlyMinor']);
        $this->assertSame(2000000, $evidence['floorMonthlyMinor']);
        // 25 200 against 20 000 a month is 26% above the floor.
        $this->assertSame(950, $this->component($result, PresetComponent::Salary)->permille);
    }

    public function test_without_period_conversion_an_hourly_rate_stays_incomparable_with_a_monthly_floor(): void
    {
        $result = $this->evaluate([], ['salaries' => [new InputSalary(12000, 15000, 'PLN', 'hour', 'net_plus_vat', 'b2b')]]);

        $this->assertContains(ReasonCode::SalaryIncomparable->value, $this->codes($result));
        $this->assertArrayNotHasKey('converted', $this->reason($result, ReasonCode::SalaryIncomparable)->evidence);
    }

    /**
     * @return array<string, array{string, int, string}>
     */
    public static function freshnessBands(): array
    {
        return [
            'same day' => ['2026-12-15 11:00:00', 1000, 'published'],
            'two days' => ['2026-12-13 12:00:00', 1000, 'published'],
            'just over two days' => ['2026-12-12 11:59:59', 750, 'published'],
            'seven days' => ['2026-12-08 12:00:00', 750, 'published'],
            'eight days' => ['2026-12-07 12:00:00', 500, 'published'],
            'fourteen days' => ['2026-12-01 12:00:00', 500, 'published'],
            'fifteen days' => ['2026-11-30 12:00:00', 250, 'published'],
            'thirty days' => ['2026-11-15 12:00:00', 250, 'published'],
            'thirty one days' => ['2026-11-14 12:00:00', 0, 'published'],
            'published in the future' => ['2026-12-20 12:00:00', 1000, 'published'],
        ];
    }

    #[DataProvider('freshnessBands')]
    public function test_freshness_uses_fixed_bands_on_whole_days(string $publishedAt, int $permille, string $basis): void
    {
        $result = $this->evaluate([], ['publishedAt' => new DateTimeImmutable($publishedAt)]);

        $this->assertSame($permille, $this->component($result, PresetComponent::Freshness)->permille);
        $this->assertContains(ReasonCode::FreshnessFromPublication->value, $this->codes($result));
    }

    public function test_freshness_falls_back_to_the_first_sighting_and_says_so(): void
    {
        $result = $this->evaluate([], ['publishedAt' => null, 'firstSeenAt' => new DateTimeImmutable('2026-12-01 12:00:00')]);

        $this->assertSame(500, $this->component($result, PresetComponent::Freshness)->permille);
        $this->assertContains(ReasonCode::FreshnessFromFirstSeen->value, $this->codes($result));
        $this->assertNotContains(ReasonCode::FreshnessFromPublication->value, $this->codes($result));
    }

    public function test_the_age_limit_is_inclusive_in_whole_days(): void
    {
        $atLimit = $this->evaluate(['maxListingAgeDays' => 5], ['publishedAt' => new DateTimeImmutable('2026-12-10 12:00:00')]);
        $over = $this->evaluate(['maxListingAgeDays' => 5], ['publishedAt' => new DateTimeImmutable('2026-12-09 12:00:00')]);

        $this->assertTrue($atLimit->eligible);
        $this->assertContains(ReasonCode::ListingTooOld->value, $this->hardCodes($over));
    }

    public function test_the_agency_penalty_is_a_visible_adjustment_that_reconciles(): void
    {
        $plain = $this->evaluate();
        $agency = $this->evaluate(['agencyPolicy' => 'penalize'], ['isAgency' => true]);
        $unknown = $this->evaluate(['agencyPolicy' => 'penalize'], ['isAgency' => null]);

        $this->assertSame($plain->score - 10, $agency->score);
        $this->assertCount(1, $agency->adjustments);
        $this->assertSame(-10, $agency->adjustments[0]->points);
        $this->assertSame($plain->canonicalJson(), $unknown->canonicalJson());
    }

    public function test_completeness_cannot_compensate_for_a_poor_role_fit(): void
    {
        $result = $this->evaluate([], ['title' => 'Manual Tester', 'roleCode' => 'qa']);

        $this->assertSame(0, $this->component($result, PresetComponent::Role)->permille);
        $this->assertSame(0, $this->component($result, PresetComponent::Completeness)->permille);
    }

    public function test_completeness_counts_only_the_fields_the_preset_cares_about(): void
    {
        $sparse = $this->evaluate([], ['publishedAt' => null, 'seniorityCode' => null, 'salaries' => []]);
        $focused = $this->evaluate(['seniority' => [], 'countries' => [], 'contracts' => [], 'workModes' => []], ['publishedAt' => null, 'seniorityCode' => null, 'salaries' => []]);

        // Relevant: salary, published, role, seniority, workMode, country, contract, skills; known: role, workMode, country, contract, skills.
        $this->assertSame(625, $this->component($sparse, PresetComponent::Completeness)->permille);
        // Relevant: salary, published, role, skills; known: role, skills.
        $this->assertSame(500, $this->component($focused, PresetComponent::Completeness)->permille);
    }

    public function test_the_notification_threshold_does_not_change_eligibility(): void
    {
        $this->assertSame($this->evaluate(['notificationThreshold' => 75])->canonicalJson(), $this->evaluate(['notificationThreshold' => 99])->canonicalJson());
    }

    public function test_unknown_values_are_never_a_silent_match(): void
    {
        $result = $this->evaluate([], ['seniorityCode' => null, 'locations' => [], 'salaries' => [], 'contractCodes' => ['b2b'], 'workMode' => 'remote']);

        foreach ([ReasonCode::SeniorityUnknownAllowed, ReasonCode::LocationUnknownAllowed, ReasonCode::SalaryUnknownPenalized] as $code) {
            $this->assertContains($code->value, $this->codes($result));
        }

        $this->assertNotContains(ReasonCode::SeniorityMatch->value, $this->codes($result));
        $this->assertNotContains(ReasonCode::CountryMatch->value, $this->codes($result));
    }

    public function test_hard_failures_are_marked_as_such_in_the_serialised_result(): void
    {
        $decoded = json_decode($this->evaluate([], ['seniorityCode' => 'junior'])->canonicalJson(), true, flags: JSON_THROW_ON_ERROR);

        $this->assertFalse($decoded['eligible']);
        $this->assertContains(ReasonSeverity::HardFailure->value, array_column($decoded['reasons'], 'severity'));
        $this->assertSame('SENIORITY_MISMATCH', $decoded['reasons'][array_search('hard_failure', array_column($decoded['reasons'], 'severity'), true)]['code']);
    }
}
