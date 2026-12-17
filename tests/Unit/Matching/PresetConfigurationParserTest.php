<?php

namespace Tests\Unit\Matching;

use App\Modules\Matching\Domain\AgencyPolicy;
use App\Modules\Matching\Domain\InvalidPresetConfiguration;
use App\Modules\Matching\Domain\MatchingVersions;
use App\Modules\Matching\Domain\PresetConfiguration;
use App\Modules\Matching\Domain\PresetConfigurationParser;
use App\Modules\Matching\Domain\UnknownPolicy;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class PresetConfigurationParserTest extends TestCase
{
    /**
     * The docs/06 section 2 example, the reference for a valid document.
     *
     * @return array<string, mixed>
     */
    public static function phpPreset(): array
    {
        return [
            'name' => 'PHP / Laravel Poland Remote',
            'roles' => ['backend', 'fullstack'],
            'titleIncludeAny' => ['PHP', 'Laravel', 'Backend Developer', 'Software Engineer'],
            'titleExcludeAny' => ['WordPress', 'Magento', 'Drupal'],
            'skills' => [
                'requiredAny' => ['php', 'laravel'],
                'preferred' => ['php-8', 'postgresql', 'redis', 'docker', 'rest', 'testing'],
                'excludedRequiredSkills' => ['wordpress'],
            ],
            'seniority' => ['mid', 'senior'],
            'workModes' => ['remote', 'hybrid'],
            'maxOfficeDaysPerWeek' => 1,
            'contracts' => ['b2b', 'employment'],
            'unknownPolicies' => ['salary' => 'penalize', 'seniority' => 'allow', 'workMode' => 'reject', 'contract' => 'reject', 'location' => 'allow'],
            'weights' => ['role' => 25, 'skills' => 25, 'seniority' => 10, 'salary' => 15, 'location' => 10, 'contract' => 5, 'freshness' => 5, 'completeness' => 5],
            'eligibilityThreshold' => 50,
            'notificationThreshold' => 75,
        ];
    }

    /**
     * @param  array<array-key, mixed>  $document
     */
    private function parse(array $document): PresetConfiguration
    {
        return (new PresetConfigurationParser)->parse($document);
    }

    /**
     * @param  array<array-key, mixed>  $document
     * @return array<string, list<string>>
     */
    private function violationsOf(array $document): array
    {
        try {
            $this->parse($document);
        } catch (InvalidPresetConfiguration $exception) {
            return $exception->violations;
        }

        $this->fail('The document was accepted.');
    }

    public function test_the_documented_example_is_valid(): void
    {
        $configuration = $this->parse(self::phpPreset());

        $this->assertSame('PHP / Laravel Poland Remote', $configuration->name);
        $this->assertSame(['php', 'laravel'], array_values(array_intersect(['php', 'laravel'], $configuration->skills->requiredAny)));
        $this->assertSame(UnknownPolicy::Penalize, $configuration->unknownPolicies->salary);
        $this->assertSame(AgencyPolicy::Allow, $configuration->agencyPolicy);
        $this->assertSame(1, $configuration->maxOfficeDaysPerWeek);
    }

    public function test_the_hash_ignores_key_order_list_order_and_letter_case_of_codes(): void
    {
        $original = self::phpPreset();

        $shuffled = array_reverse($original, true);
        $shuffled['roles'] = ['Fullstack', 'BACKEND', 'backend'];
        $shuffled['skills']['preferred'] = array_reverse($original['skills']['preferred']);
        $shuffled['titleExcludeAny'] = ['Drupal', 'Magento', 'WordPress', 'drupal'];

        $this->assertSame($this->parse($original)->hash(), $this->parse($shuffled)->hash());
    }

    public function test_case_variants_of_a_phrase_collapse_independently_of_input_order(): void
    {
        $first = self::phpPreset();
        $first['titleExcludeAny'] = ['WordPress', 'wordpress'];
        $second = self::phpPreset();
        $second['titleExcludeAny'] = ['wordpress', 'WordPress'];

        $this->assertSame($this->parse($first)->hash(), $this->parse($second)->hash());
        $this->assertSame(['WordPress'], $this->parse($first)->titleExcludeAny);
    }

    public function test_omitted_optional_fields_equal_their_documented_defaults(): void
    {
        $explicit = self::phpPreset() + ['schemaVersion' => 1, 'agencyPolicy' => 'allow', 'countries' => [], 'salaryFloors' => [], 'maxListingAgeDays' => null];

        $this->assertSame($this->parse(self::phpPreset())->hash(), $this->parse($explicit)->hash());
    }

    public function test_a_real_difference_changes_the_hash(): void
    {
        $changed = self::phpPreset();
        $changed['notificationThreshold'] = 80;

        $this->assertNotSame($this->parse(self::phpPreset())->hash(), $this->parse($changed)->hash());
    }

    public function test_the_canonical_json_is_byte_stable(): void
    {
        $first = $this->parse(self::phpPreset())->canonicalJson();
        $second = $this->parse(array_reverse(self::phpPreset(), true))->canonicalJson();

        $this->assertSame($first, $second);
        $this->assertStringStartsWith('{"schemaVersion":2,"name":"PHP / Laravel Poland Remote"', $first);
        $this->assertSame(64, strlen($this->parse(self::phpPreset())->hash()));
    }

    public function test_an_unknown_key_is_rejected_instead_of_ignored(): void
    {
        $document = self::phpPreset();
        $document['titleExcludeAnyy'] = ['WordPress'];
        $document['skills']['prefered'] = ['redis'];

        $violations = $this->violationsOf($document);

        $this->assertArrayHasKey('titleExcludeAnyy', $violations);
        $this->assertArrayHasKey('skills.prefered', $violations);
    }

    public function test_every_violation_is_reported_at_once(): void
    {
        $document = self::phpPreset();
        $document['name'] = '';
        $document['maxOfficeDaysPerWeek'] = 9;
        $document['eligibilityThreshold'] = 120;
        $document['unknownPolicies']['salary'] = 'maybe';

        $violations = $this->violationsOf($document);

        $this->assertEqualsCanonicalizing(['name', 'maxOfficeDaysPerWeek', 'eligibilityThreshold', 'unknownPolicies.salary'], array_keys($violations));
    }

    /**
     * @return array<string, array{array<array-key, mixed>}>
     */
    public static function badWeights(): array
    {
        $good = self::phpPreset()['weights'];

        return [
            'negative weight' => [array_merge($good, ['role' => -1])],
            'weight above 100' => [array_merge($good, ['skills' => 101])],
            'fractional weight' => [array_merge($good, ['salary' => 7.5])],
            'missing component' => [array_diff_key($good, ['freshness' => 1])],
            'unknown component' => [array_merge($good, ['luck' => 5])],
            'all zero' => [array_map(static fn (): int => 0, $good)],
        ];
    }

    /**
     * @param  array<array-key, mixed>  $weights
     */
    #[DataProvider('badWeights')]
    public function test_weights_that_cannot_normalise_are_rejected(array $weights): void
    {
        $document = self::phpPreset();
        $document['weights'] = $weights;

        $this->assertNotEmpty(array_filter(array_keys($this->violationsOf($document)), static fn (string $path): bool => str_starts_with($path, 'weights')));
    }

    public function test_weights_need_not_add_up_to_one_hundred(): void
    {
        $document = self::phpPreset();
        $document['weights'] = ['role' => 2, 'skills' => 2, 'seniority' => 1, 'salary' => 1, 'location' => 1, 'contract' => 1, 'freshness' => 1, 'completeness' => 1];

        $this->assertSame(100, array_sum($this->parse($document)->weights->normalized()));
    }

    public function test_every_unknown_policy_must_be_chosen_explicitly(): void
    {
        $document = self::phpPreset();
        unset($document['unknownPolicies']['contract']);

        $this->assertArrayHasKey('unknownPolicies.contract', $this->violationsOf($document));

        unset($document['unknownPolicies']);

        $this->assertArrayHasKey('unknownPolicies', $this->violationsOf($document));
    }

    public function test_a_salary_floor_needs_its_full_comparable_context(): void
    {
        $document = self::phpPreset();
        $document['salaryFloors'] = [['amount' => 20000, 'currency' => 'PLN', 'period' => 'month']];

        $violations = $this->violationsOf($document);

        $this->assertArrayHasKey('salaryFloors.0.taxBasis', $violations);
        $this->assertArrayHasKey('salaryFloors.0.contract', $violations);
    }

    public function test_a_valid_salary_floor_is_kept_and_a_repeated_context_is_rejected(): void
    {
        $floor = ['amount' => 20000, 'currency' => 'pln', 'period' => 'month', 'taxBasis' => 'net_plus_vat', 'contract' => 'B2B'];
        $document = self::phpPreset();
        $document['salaryFloors'] = [$floor];

        $parsed = $this->parse($document);

        $this->assertSame('PLN', $parsed->salaryFloors[0]->currency);
        $this->assertSame('b2b', $parsed->salaryFloors[0]->contract);

        $document['salaryFloors'] = [$floor, array_merge($floor, ['amount' => 25000])];

        $this->assertArrayHasKey('salaryFloors.1', $this->violationsOf($document));
    }

    public function test_floors_for_different_contexts_may_coexist(): void
    {
        $document = self::phpPreset();
        $document['salaryFloors'] = [
            ['amount' => 20000, 'currency' => 'PLN', 'period' => 'month', 'taxBasis' => 'net_plus_vat', 'contract' => 'b2b'],
            ['amount' => 16000, 'currency' => 'PLN', 'period' => 'month', 'taxBasis' => 'gross', 'contract' => 'employment'],
        ];

        $this->assertCount(2, $this->parse($document)->salaryFloors);
    }

    public function test_a_preset_that_would_match_everything_is_rejected(): void
    {
        $document = self::phpPreset();
        $document['roles'] = [];
        $document['titleIncludeAny'] = [];
        $document['skills'] = [];

        $this->assertArrayHasKey('roles', $this->violationsOf($document));
    }

    public function test_a_skill_cannot_sit_in_two_groups(): void
    {
        $document = self::phpPreset();
        $document['skills']['preferred'][] = 'wordpress';

        $this->assertNotEmpty($this->violationsOf($document));
    }

    public function test_a_title_phrase_cannot_be_both_included_and_excluded(): void
    {
        $document = self::phpPreset();
        $document['titleExcludeAny'][] = 'laravel';

        $this->assertArrayHasKey('titleExcludeAny', $this->violationsOf($document));
    }

    public function test_the_notification_threshold_cannot_be_below_the_eligibility_threshold(): void
    {
        $document = self::phpPreset();
        $document['eligibilityThreshold'] = 70;
        $document['notificationThreshold'] = 60;

        $this->assertArrayHasKey('notificationThreshold', $this->violationsOf($document));
    }

    public function test_work_modes_countries_and_sources_are_checked(): void
    {
        $document = self::phpPreset();
        $document['workModes'] = ['remote', 'moon'];
        $document['countries'] = ['Poland'];
        $document['sourceAllowlist'] = ['Just Join IT'];

        $violations = $this->violationsOf($document);

        $this->assertArrayHasKey('workModes.1', $violations);
        $this->assertArrayHasKey('countries.0', $violations);
        $this->assertArrayHasKey('sourceAllowlist.0', $violations);
    }

    public function test_countries_are_upper_cased_and_a_list_must_be_a_list(): void
    {
        $document = self::phpPreset();
        $document['countries'] = ['pl', 'PL', 'de'];

        $this->assertSame(['DE', 'PL'], $this->parse($document)->countries);

        $document['roles'] = 'backend';

        $this->assertArrayHasKey('roles', $this->violationsOf($document));
    }

    public function test_a_different_schema_version_is_rejected(): void
    {
        $document = self::phpPreset();
        $document['schemaVersion'] = 3;

        $this->assertArrayHasKey('schemaVersion', $this->violationsOf($document));
    }

    public function test_a_schema_2_document_must_state_the_office_frequency_policy(): void
    {
        $document = ['schemaVersion' => 2] + self::phpPreset();

        $this->assertArrayHasKey('unknownPolicies.officeFrequency', $this->violationsOf($document));

        $document['unknownPolicies']['officeFrequency'] = 'reject';
        $this->assertSame(UnknownPolicy::Reject, $this->parse($document)->unknownPolicies->officeFrequency);
    }

    public function test_a_schema_1_document_is_upgraded_to_penalize_unknown_office_days(): void
    {
        $legacy = ['schemaVersion' => 1] + self::phpPreset();
        $upgraded = $this->parse($legacy);

        $this->assertSame(UnknownPolicy::Penalize, $upgraded->unknownPolicies->officeFrequency);
        $this->assertSame(UnknownPolicy::Reject, $upgraded->unknownPolicies->workMode, 'The work mode policy is no longer reused for office days.');
        $this->assertSame(UnknownPolicy::Penalize, $this->parse(self::phpPreset())->unknownPolicies->officeFrequency, 'A document without a schema version is schema 1.');
        $this->assertSame(2, $upgraded->toCanonicalArray()['schemaVersion']);
        $this->assertSame($upgraded->canonicalJson(), $this->parse($upgraded->toCanonicalArray())->canonicalJson(), 'The upgraded canonical form parses to itself.');
    }

    public function test_salary_is_considered_without_conversion_unless_the_document_says_otherwise(): void
    {
        $legacy = $this->parse(['schemaVersion' => 1] + self::phpPreset());

        $this->assertTrue($legacy->considerSalary);
        $this->assertSame('none', $legacy->salaryConversion);
        $this->assertSame(MatchingVersions::CONVERSION, $legacy->conversionVersion());
    }

    public function test_period_conversion_changes_the_conversion_version_only_while_salary_is_considered(): void
    {
        $converting = $this->parse(['salaryConversion' => 'period'] + self::phpPreset());
        $ignoringSalary = $this->parse(['salaryConversion' => 'period', 'considerSalary' => false] + self::phpPreset());

        $this->assertSame(MatchingVersions::PERIOD_CONVERSION, $converting->conversionVersion());
        $this->assertSame(MatchingVersions::CONVERSION, $ignoringSalary->conversionVersion());
        $this->assertNotSame($this->parse(self::phpPreset())->hash(), $converting->hash());
        $this->assertSame($converting->canonicalJson(), $this->parse($converting->toCanonicalArray())->canonicalJson());
    }

    public function test_salary_settings_are_validated(): void
    {
        $violations = $this->violationsOf(['considerSalary' => 'no', 'salaryConversion' => 'currency'] + self::phpPreset());

        $this->assertArrayHasKey('considerSalary', $violations);
        $this->assertArrayHasKey('salaryConversion', $violations);
    }

    public function test_unicode_phrases_are_normalised_before_they_are_hashed(): void
    {
        $composed = self::phpPreset();
        $composed['titleIncludeAny'] = ["Programista \u{00F3}w"];
        $decomposed = self::phpPreset();
        $decomposed['titleIncludeAny'] = ["Programista o\u{0301}w"];

        $this->assertSame($this->parse($composed)->hash(), $this->parse($decomposed)->hash());
    }
}
