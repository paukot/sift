<?php

namespace Tests\Unit;

use App\Modules\Deduplication\Domain\CandidateDecision;
use App\Modules\Deduplication\Domain\DeduplicationVersions;
use App\Modules\Deduplication\Domain\EmployerCompatibility;
use App\Modules\Deduplication\Domain\PairSimilarity;
use App\Modules\Deduplication\Domain\SimilarityConfig;
use App\Modules\Deduplication\Domain\SimilarityListingInput;
use App\Modules\Deduplication\Domain\SimilaritySalaryInput;
use App\Modules\Deduplication\Domain\SimilaritySignal;
use App\Modules\Deduplication\Domain\SimilaritySignalCode;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class PairSimilarityTest extends TestCase
{
    public function test_symmetry_and_byte_identical_canonical_json(): void
    {
        $scorer = new PairSimilarity;

        $a = $this->listing(
            listingId: '01950000-0000-7000-8000-000000000001',
            employerName: 'Acme Software Sp. z o.o.',
            employerAliases: ['acme software'],
            title: 'Senior PHP Developer',
            roleTermId: 'role-backend',
            seniorityTermId: 'sen-senior',
            workMode: 'remote',
            cities: ['Warszawa'],
            descriptionHash: 'fp-123',
            salaries: [new SimilaritySalaryInput('PLN', 'month', 'net_plus_vat', 'b2b', 2_000_000, 2_500_000)],
            publishedTimestamp: 1797000000,
        );

        $b = $this->listing(
            listingId: '01950000-0000-7000-8000-000000000002',
            employerName: 'ACME SOFTWARE SP Z O.O.',
            employerAliases: [],
            title: 'Senior Laravel PHP Engineer',
            roleTermId: 'role-backend',
            seniorityTermId: 'sen-senior',
            workMode: 'hybrid',
            cities: ['Warsaw', 'Krakow'],
            descriptionHash: null,
            salaries: [new SimilaritySalaryInput('PLN', 'month', 'net_plus_vat', 'b2b', 2_200_000, 2_600_000)],
            publishedTimestamp: 1797000000 + 86400,
        );

        $ab = $scorer->score($a, $b);
        $ba = $scorer->score($b, $a);

        $this->assertSame($ab->score, $ba->score);
        $this->assertSame($ab->decision, $ba->decision);
        $this->assertSame($ab->canonicalJson(), $ba->canonicalJson());
        $this->assertSame(DeduplicationVersions::SIMILARITY, $ab->ruleVersion);
    }

    public function test_metadata_only_strong_identity_pair_merges_automatically_below_the_score_threshold(): void
    {
        $scorer = new PairSimilarity;

        $a = $this->listing(
            listingId: 'a',
            employerId: 'emp-1',
            employerName: 'Acme Corp',
            employerIsAgency: false,
            title: 'Senior PHP Developer',
            roleTermId: 'role-backend',
            seniorityTermId: 'sen-senior',
            workMode: 'remote',
            cities: ['Warszawa'],
            descriptionHash: null,
            salaries: [new SimilaritySalaryInput('PLN', 'month', 'net_plus_vat', 'b2b', 2_000_000, 2_500_000)],
            publishedTimestamp: 1797000000,
        );

        $b = $this->listing(
            listingId: 'b',
            employerId: 'emp-1',
            employerName: 'Acme Corp',
            employerIsAgency: false,
            title: 'Senior PHP Developer',
            roleTermId: 'role-backend',
            seniorityTermId: 'sen-senior',
            workMode: 'remote',
            cities: ['Warszawa'],
            descriptionHash: null,
            salaries: [new SimilaritySalaryInput('PLN', 'month', 'net_plus_vat', 'b2b', 2_000_000, 2_500_000)],
            publishedTimestamp: 1797000000,
        );

        $result = $scorer->score($a, $b);

        $this->assertSame(80, $result->score);
        $this->assertSame(CandidateDecision::Automatic, $result->decision);
        $this->assertSame('strong_identity', $result->matchKind);
        $this->assertSame(EmployerCompatibility::Exact, $result->employerCompatibility);

        $fpSignal = $this->signal($result->signals, SimilaritySignalCode::DescriptionFingerprint);
        $this->assertTrue($fpSignal->unknown);
        $this->assertSame(0, $fpSignal->score);
    }

    public function test_employers_that_differ_only_by_legal_form_are_a_strong_identity(): void
    {
        $rublon = $this->listing(
            listingId: 'a',
            employerId: 'emp-1',
            employerName: 'rublon',
            title: 'Starszy Programista PHP Laravel',
            cities: ['Zielona Góra'],
            employerMatchName: 'rublon',
        );
        $rublonLtd = $this->listing(
            listingId: 'b',
            employerId: 'emp-2',
            employerName: 'rublon sp z o.o',
            title: 'Starszy Programista PHP Laravel',
            employerMatchName: 'rublon',
        );
        $otherCity = $this->listing(
            listingId: 'c',
            employerId: 'emp-2',
            employerName: 'rublon sp z o.o',
            title: 'Starszy Programista PHP Laravel',
            cities: ['Gdańsk'],
            employerMatchName: 'rublon',
        );

        $result = (new PairSimilarity)->score($rublon, $rublonLtd);

        $this->assertSame(CandidateDecision::Automatic, $result->decision);
        $this->assertSame('strong_identity', $result->matchKind);
        $this->assertSame('same_match_name', $this->signal($result->signals, SimilaritySignalCode::EmployerIdentity)->detail['matchKind']);
        $this->assertNotSame(CandidateDecision::Automatic, (new PairSimilarity)->score($rublon, $otherCity)->decision);
    }

    public function test_agency_listings_are_capped_at_review_even_at_100_points(): void
    {
        $scorer = new PairSimilarity;

        $a = $this->listing(
            listingId: 'a',
            employerId: 'emp-agency',
            employerName: 'Talent Recruitment Sp. z o.o.',
            employerIsAgency: true,
            title: 'Senior PHP Developer',
            workMode: 'remote',
            descriptionHash: 'fp-same',
            salaries: [new SimilaritySalaryInput('PLN', 'month', 'gross', null, 2_000_000, 2_500_000)],
            publishedTimestamp: 1797000000,
        );

        $b = $this->listing(
            listingId: 'b',
            employerId: 'emp-agency',
            employerName: 'Talent Recruitment Sp. z o.o.',
            employerIsAgency: true,
            title: 'Senior PHP Developer',
            workMode: 'remote',
            descriptionHash: 'fp-same',
            salaries: [new SimilaritySalaryInput('PLN', 'month', 'gross', null, 2_000_000, 2_500_000)],
            publishedTimestamp: 1797000000,
        );

        $result = $scorer->score($a, $b);

        $this->assertSame(100, $result->score);
        $this->assertTrue($result->agencyCapped);
        $this->assertSame(CandidateDecision::Review, $result->decision);
    }

    public function test_different_employer_never_reaches_automatic_regardless_of_other_signals(): void
    {
        $scorer = new PairSimilarity;

        $a = $this->listing(
            listingId: 'a',
            employerId: 'emp-a',
            employerName: 'Alpha Systems',
            employerIsAgency: false,
            title: 'Senior PHP Developer',
            workMode: 'remote',
            descriptionHash: 'fp-same',
            salaries: [new SimilaritySalaryInput('PLN', 'month', 'net_plus_vat', 'b2b', 2_000_000, 2_500_000)],
            publishedTimestamp: 1797000000,
        );

        $b = $this->listing(
            listingId: 'b',
            employerId: 'emp-b',
            employerName: 'Beta Technologies',
            employerIsAgency: false,
            title: 'Senior PHP Developer',
            workMode: 'remote',
            descriptionHash: 'fp-same',
            salaries: [new SimilaritySalaryInput('PLN', 'month', 'net_plus_vat', 'b2b', 2_000_000, 2_500_000)],
            publishedTimestamp: 1797000000,
        );

        $result = $scorer->score($a, $b, new SimilarityConfig(autoThreshold: 60, reviewThreshold: 50));

        $this->assertSame(70, $result->score);
        $this->assertSame(EmployerCompatibility::Conflict, $result->employerCompatibility);
        $this->assertSame(CandidateDecision::Review, $result->decision);
    }

    public function test_unknown_heavy_pair_scores_zero_for_missing_fields_and_stays_separate(): void
    {
        $scorer = new PairSimilarity;

        $a = $this->listing(listingId: 'a', title: 'Developer');
        $b = $this->listing(listingId: 'b', title: 'Developer');

        $result = $scorer->score($a, $b);

        $this->assertSame(25, $result->score);
        $this->assertSame(CandidateDecision::Separate, $result->decision);
        $this->assertSame(EmployerCompatibility::Unknown, $result->employerCompatibility);
        $this->assertTrue($this->signal($result->signals, SimilaritySignalCode::EmployerIdentity)->unknown);
        $this->assertTrue($this->signal($result->signals, SimilaritySignalCode::DescriptionFingerprint)->unknown);
        $this->assertTrue($this->signal($result->signals, SimilaritySignalCode::LocationWorkMode)->unknown);
        $this->assertTrue($this->signal($result->signals, SimilaritySignalCode::SalaryContract)->unknown);
        $this->assertTrue($this->signal($result->signals, SimilaritySignalCode::PublicationProximity)->unknown);
    }

    public function test_work_mode_conflict_and_incomparable_salaries_are_handled_strictly(): void
    {
        $scorer = new PairSimilarity;

        $a = $this->listing(
            listingId: 'a',
            employerName: 'Acme Corp',
            title: 'Senior PHP Developer',
            workMode: 'remote',
            salaries: [new SimilaritySalaryInput('PLN', 'month', 'net_plus_vat', 'b2b', 2_000_000, 2_500_000)],
        );

        $b = $this->listing(
            listingId: 'b',
            employerName: 'Acme Corp',
            title: 'Senior PHP Developer',
            workMode: 'onsite',
            salaries: [new SimilaritySalaryInput('PLN', 'month', 'gross', 'uop', 2_000_000, 2_500_000)],
        );

        $result = $scorer->score($a, $b);

        $loc = $this->signal($result->signals, SimilaritySignalCode::LocationWorkMode);
        $sal = $this->signal($result->signals, SimilaritySignalCode::SalaryContract);

        $this->assertSame(0, $loc->score);
        $this->assertSame('conflict', $loc->status);
        $this->assertSame(0, $sal->score);
        $this->assertTrue($sal->unknown);
    }

    public function test_strong_identity_scoring_is_deterministic_and_symmetric(): void
    {
        $scorer = new PairSimilarity;
        $a = $this->sameOpening('a');
        $b = $this->sameOpening('b');

        $this->assertSame($scorer->score($a, $b)->canonicalJson(), $scorer->score($b, $a)->canonicalJson());
        $this->assertSame($scorer->score($a, $b)->canonicalJson(), (new PairSimilarity)->score($a, $b)->canonicalJson());
        $this->assertSame(CandidateDecision::Automatic, $scorer->score($a, $b)->decision);
        $this->assertSame(65, $scorer->score($a, $b)->score);
    }

    /**
     * @param  array<string, mixed>  $first
     * @param  array<string, mixed>  $second
     */
    #[DataProvider('notStrongIdentityProvider')]
    public function test_contradicting_or_weaker_evidence_is_not_merged_automatically(array $first, array $second, CandidateDecision $expected): void
    {
        $result = (new PairSimilarity)->score($this->sameOpening('a', $first), $this->sameOpening('b', $second));

        $this->assertNull($result->matchKind);
        $this->assertSame($expected, $result->decision);
    }

    /**
     * @return array<string, array{0: array<string, mixed>, 1: array<string, mixed>, 2: CandidateDecision}>
     */
    public static function notStrongIdentityProvider(): array
    {
        $salary = static fn (int $min, int $max): array => ['salaries' => [new SimilaritySalaryInput('PLN', 'month', 'net_plus_vat', 'b2b', $min, $max)]];

        return [
            'agency employer goes to review only' => [[], ['employerIsAgency' => true], CandidateDecision::Review],
            'different city stays separate' => [[], ['cities' => ['Krakow']], CandidateDecision::Separate],
            'remote against on-site stays separate' => [['workMode' => 'remote'], ['workMode' => 'onsite'], CandidateDecision::Separate],
            'conflicting seniority waits for the admin' => [['seniorityTermId' => 'senior'], ['seniorityTermId' => 'junior'], CandidateDecision::Review],
            'conflicting salary waits for the admin' => [$salary(2_000_000, 2_400_000), $salary(4_000_000, 4_500_000), CandidateDecision::Review],
            'another title is not an identity' => [[], ['title' => 'Senior PHP Engineer'], CandidateDecision::Separate],
            'an employer known only by name is not an identity' => [[], ['employerId' => null], CandidateDecision::Review],
        ];
    }

    public function test_an_unknown_description_lowers_the_review_bar_by_the_points_it_takes_away(): void
    {
        $scorer = new PairSimilarity;
        $byName = ['employerId' => null];

        $unknown = $scorer->score($this->sameOpening('a', $byName), $this->sameOpening('b', $byName));
        $differing = $scorer->score(
            $this->sameOpening('a', $byName + ['descriptionHash' => 'one']),
            $this->sameOpening('b', $byName + ['descriptionHash' => 'two']),
        );

        $this->assertSame([65, 65], [$unknown->score, $differing->score]);
        $this->assertSame(CandidateDecision::Review, $unknown->decision);
        $this->assertSame(CandidateDecision::Separate, $differing->decision);
    }

    /**
     * Two boards' copy of one vacancy as a metadata-only source states it: no
     * description, no salary and no publication date.
     *
     * @param  array<string, mixed>  $overrides
     */
    private function sameOpening(string $listingId, array $overrides = []): SimilarityListingInput
    {
        return $this->listingFromArray($listingId, $overrides + [
            'employerId' => 'e1',
            'employerName' => 'Acme',
            'title' => 'Senior PHP Developer',
            'workMode' => 'hybrid',
            'cities' => ['Warszawa'],
        ]);
    }

    /**
     * @param  array<string, mixed>  $overridesA
     * @param  array<string, mixed>  $overridesB
     */
    #[DataProvider('boundaryScoresProvider')]
    public function test_decision_boundaries(
        array $overridesA,
        array $overridesB,
        int $expectedScore,
        CandidateDecision $expectedDecision,
    ): void {
        $scorer = new PairSimilarity;

        $a = $this->listingFromArray('a', $overridesA);
        $b = $this->listingFromArray('b', $overridesB);

        $result = $scorer->score($a, $b);

        $this->assertSame($expectedScore, $result->score);
        $this->assertSame($expectedDecision, $result->decision);
    }

    /**
     * @return array<string, array{0: array<string, mixed>, 1: array<string, mixed>, 2: int, 3: CandidateDecision}>
     */
    public static function boundaryScoresProvider(): array
    {
        // Base matching: employer (30) + fp (20) + location (10) + salary (10) + pub (5) = 75
        // Title variants adjust the score around 74 / 75 / 89 / 90:
        return [
            'score 74 is separate' => [
                [
                    'employerId' => 'e1', 'employerName' => 'Acme', 'employerIsAgency' => false,
                    'title' => 'Alpha Beta Gamma', // 0 overlap with Delta Epsilon Zeta
                    'roleTermId' => 'r1', // +7
                    'seniorityTermId' => 's1', // +3 -> title_role = 10 -> total 30+10+20+10+0+4? Wait: let's hit exact 74:
                    'workMode' => 'remote',
                    'descriptionHash' => 'fp1',
                    'salaries' => [new SimilaritySalaryInput('PLN', 'month', 'net_plus_vat', 'b2b', 2_000_000, 2_400_000)], // +10? Wait: near salary = +5, pub <=14d = +3: 30+10+20+10+5+3=78. Without role(+7)/sen(+3), title=6 (15*2/5): 30+6+20+10+5+3=74!
                    'publishedTimestamp' => 1797000000,
                ],
                [
                    'employerId' => 'e1', 'employerName' => 'Acme', 'employerIsAgency' => false,
                    'title' => 'Alpha Beta Delta Epsilon', // intersection 2 (alpha,beta), union 5 -> intdiv(30,5)=6
                    'workMode' => 'remote',
                    'descriptionHash' => 'fp1',
                    'salaries' => [new SimilaritySalaryInput('PLN', 'month', 'net_plus_vat', 'b2b', 2_500_000, 2_700_000)], // gap 100k, ref 2700k, 100*100 <= 2700*15 => +5
                    'publishedTimestamp' => 1797000000 + (5 * 86400), // <=14d => +3
                ],
                74,
                CandidateDecision::Separate,
            ],
            'score 75 is review' => [
                [
                    'employerId' => 'e1', 'employerName' => 'Acme', 'employerIsAgency' => false,
                    'title' => 'Alpha Beta',
                    'workMode' => 'remote',
                    'descriptionHash' => 'fp1',
                    'salaries' => [new SimilaritySalaryInput('PLN', 'month', 'net_plus_vat', 'b2b', 2_000_000, 2_400_000)], // +10
                    'publishedTimestamp' => 1797000000, // +5
                ],
                [
                    'employerId' => 'e1', 'employerName' => 'Acme', 'employerIsAgency' => false,
                    'title' => 'Gamma Delta', // 0
                    'workMode' => 'remote', // +10
                    'descriptionHash' => 'fp1', // +20
                    'salaries' => [new SimilaritySalaryInput('PLN', 'month', 'net_plus_vat', 'b2b', 2_100_000, 2_500_000)], // +10
                    'publishedTimestamp' => 1797000000, // +5 -> 30+0+20+10+10+5=75
                ],
                75,
                CandidateDecision::Review,
            ],
            'score 89 is review' => [
                [
                    'employerId' => 'e1', 'employerName' => 'Acme', 'employerIsAgency' => false,
                    'title' => 'Alpha Beta Gamma', // +6 overlap with Alpha Beta Delta Epsilon +7 role +3 seniority = 16
                    'roleTermId' => 'r1',
                    'seniorityTermId' => 's1',
                    'workMode' => 'remote',
                    'descriptionHash' => 'fp1',
                    'salaries' => [new SimilaritySalaryInput('PLN', 'month', 'net_plus_vat', 'b2b', 2_000_000, 2_400_000)], // +10
                    'publishedTimestamp' => 1797000000, // +3 (5d) -> 30+16+20+10+10+3=89
                ],
                [
                    'employerId' => 'e1', 'employerName' => 'Acme', 'employerIsAgency' => false,
                    'title' => 'Alpha Beta Delta Epsilon',
                    'roleTermId' => 'r1',
                    'seniorityTermId' => 's1',
                    'workMode' => 'remote',
                    'descriptionHash' => 'fp1',
                    'salaries' => [new SimilaritySalaryInput('PLN', 'month', 'net_plus_vat', 'b2b', 2_100_000, 2_500_000)],
                    'publishedTimestamp' => 1797000000 + (5 * 86400),
                ],
                89,
                CandidateDecision::Review,
            ],
            'score 90 is automatic' => [
                [
                    'employerId' => 'e1', 'employerName' => 'Acme', 'employerIsAgency' => false,
                    'title' => 'Alpha Beta Gamma', // +7 (15*2/4=7) +7 role +3 sen = 17
                    'roleTermId' => 'r1',
                    'seniorityTermId' => 's1',
                    'workMode' => 'remote',
                    'descriptionHash' => 'fp1',
                    'salaries' => [new SimilaritySalaryInput('PLN', 'month', 'net_plus_vat', 'b2b', 2_000_000, 2_400_000)], // +10
                    'publishedTimestamp' => 1797000000, // +3 (5d) -> 30+17+20+10+10+3=90
                ],
                [
                    'employerId' => 'e1', 'employerName' => 'Acme', 'employerIsAgency' => false,
                    'title' => 'Alpha Beta Delta',
                    'roleTermId' => 'r1',
                    'seniorityTermId' => 's1',
                    'workMode' => 'remote',
                    'descriptionHash' => 'fp1',
                    'salaries' => [new SimilaritySalaryInput('PLN', 'month', 'net_plus_vat', 'b2b', 2_100_000, 2_500_000)],
                    'publishedTimestamp' => 1797000000 + (5 * 86400),
                ],
                90,
                CandidateDecision::Automatic,
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function listingFromArray(string $listingId, array $attributes): SimilarityListingInput
    {
        $aliases = array_values(array_filter(
            is_array($attributes['employerAliases'] ?? null) ? $attributes['employerAliases'] : [],
            static fn (mixed $v): bool => is_string($v),
        ));
        $cities = array_values(array_filter(
            is_array($attributes['cities'] ?? null) ? $attributes['cities'] : [],
            static fn (mixed $v): bool => is_string($v),
        ));
        $salaries = array_values(array_filter(
            is_array($attributes['salaries'] ?? null) ? $attributes['salaries'] : [],
            static fn (mixed $v): bool => $v instanceof SimilaritySalaryInput,
        ));

        return $this->listing(
            listingId: $listingId,
            employerId: is_string($attributes['employerId'] ?? null) ? $attributes['employerId'] : null,
            employerName: is_string($attributes['employerName'] ?? null) ? $attributes['employerName'] : null,
            employerAliases: $aliases,
            employerIsAgency: is_bool($attributes['employerIsAgency'] ?? null) ? $attributes['employerIsAgency'] : null,
            title: is_string($attributes['title'] ?? null) ? $attributes['title'] : 'Developer',
            roleTermId: is_string($attributes['roleTermId'] ?? null) ? $attributes['roleTermId'] : null,
            seniorityTermId: is_string($attributes['seniorityTermId'] ?? null) ? $attributes['seniorityTermId'] : null,
            workMode: is_string($attributes['workMode'] ?? null) ? $attributes['workMode'] : null,
            cities: $cities,
            descriptionHash: is_string($attributes['descriptionHash'] ?? null) ? $attributes['descriptionHash'] : null,
            salaries: $salaries,
            publishedTimestamp: is_int($attributes['publishedTimestamp'] ?? null) ? $attributes['publishedTimestamp'] : null,
        );
    }

    /**
     * @param  list<string>  $employerAliases
     * @param  list<string>  $cities
     * @param  list<SimilaritySalaryInput>  $salaries
     */
    private function listing(
        string $listingId,
        ?string $employerId = null,
        ?string $employerName = null,
        array $employerAliases = [],
        ?bool $employerIsAgency = null,
        string $title = 'Developer',
        ?string $roleTermId = null,
        ?string $seniorityTermId = null,
        ?string $workMode = null,
        array $cities = [],
        ?string $descriptionHash = null,
        array $salaries = [],
        ?int $publishedTimestamp = null,
        ?string $employerMatchName = null,
    ): SimilarityListingInput {
        return new SimilarityListingInput(
            listingId: $listingId,
            employerId: $employerId,
            employerName: $employerName,
            employerNormalizedName: null,
            employerAliases: $employerAliases,
            employerDomain: null,
            employerIsAgency: $employerIsAgency,
            title: $title,
            normalizedTitle: null,
            roleTermId: $roleTermId,
            seniorityTermId: $seniorityTermId,
            workMode: $workMode,
            cities: $cities,
            hasRemoteLocation: $workMode === 'remote',
            descriptionHash: $descriptionHash,
            salaries: $salaries,
            publishedTimestamp: $publishedTimestamp,
            employerMatchName: $employerMatchName,
        );
    }

    /**
     * @param  list<SimilaritySignal>  $signals
     */
    private function signal(array $signals, SimilaritySignalCode $code): SimilaritySignal
    {
        foreach ($signals as $signal) {
            if ($signal->code === $code) {
                return $signal;
            }
        }

        $this->fail('Missing signal '.$code->value);
    }
}
