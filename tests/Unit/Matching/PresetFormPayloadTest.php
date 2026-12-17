<?php

namespace Tests\Unit\Matching;

use App\Modules\Matching\Domain\PresetConfiguration;
use App\Modules\Matching\Domain\PresetConfigurationParser;
use App\Modules\Matching\Domain\PresetWeights;
use PHPUnit\Framework\TestCase;

class PresetFormPayloadTest extends TestCase
{
    /**
     * What the preset form sends when every field is filled in: the whole document, with whole numbers from the number
     * inputs and weights that add up to 100.
     *
     * @return array<string, mixed>
     */
    private static function filledForm(): array
    {
        return [
            'schemaVersion' => 2,
            'name' => 'Backend in Poland',
            'roles' => ['backend', 'fullstack'],
            'titleIncludeAny' => ['Laravel Developer', 'PHP Developer'],
            'titleExcludeAny' => ['WordPress'],
            'skills' => [
                'requiredAny' => ['laravel', 'php'],
                'requiredAll' => ['postgresql'],
                'preferred' => ['docker'],
                'neutral' => ['git'],
                'excludedRequiredSkills' => ['drupal'],
            ],
            'seniority' => ['mid', 'senior'],
            'workModes' => ['hybrid', 'remote'],
            'countries' => ['DE', 'PL'],
            'maxOfficeDaysPerWeek' => 0,
            'contracts' => ['b2b', 'employment'],
            'considerSalary' => true,
            'salaryConversion' => 'period',
            'salaryFloors' => [
                ['amount' => 20000, 'currency' => 'PLN', 'period' => 'month', 'taxBasis' => 'gross', 'contract' => 'employment'],
                ['amount' => 25000, 'currency' => 'PLN', 'period' => 'month', 'taxBasis' => 'net_plus_vat', 'contract' => 'b2b'],
            ],
            'requiredLanguages' => ['en', 'pl'],
            'employerAllow' => ['Acme'],
            'employerBlock' => ['Initech'],
            'agencyPolicy' => 'penalize',
            'maxListingAgeDays' => 30,
            'sourceAllowlist' => ['justjoinit', 'nofluffjobs'],
            'unknownPolicies' => ['salary' => 'penalize', 'seniority' => 'allow', 'workMode' => 'reject', 'contract' => 'reject', 'location' => 'allow', 'officeFrequency' => 'allow'],
            'weights' => ['role' => 30, 'skills' => 30, 'seniority' => 10, 'salary' => 10, 'location' => 10, 'contract' => 4, 'freshness' => 3, 'completeness' => 3],
            'eligibilityThreshold' => 40,
            'notificationThreshold' => 80,
        ];
    }

    /**
     * Parses a payload the way the server receives it: as the JSON text the browser made.
     *
     * @param  array<string, mixed>  $payload
     */
    private function parse(array $payload): PresetConfiguration
    {
        $document = json_decode(json_encode($payload, JSON_THROW_ON_ERROR), true, 512, JSON_THROW_ON_ERROR);

        return (new PresetConfigurationParser)->parse($document);
    }

    public function test_every_field_of_a_filled_in_form_survives_parsing(): void
    {
        $configuration = $this->parse(self::filledForm());

        $this->assertEquals(self::filledForm(), $configuration->toCanonicalArray());
    }

    public function test_the_stored_document_loads_back_into_the_form_unchanged(): void
    {
        $saved = $this->parse(self::filledForm());

        $resaved = $this->parse($saved->toCanonicalArray());

        $this->assertSame($saved->hash(), $resaved->hash(), 'Saving an untouched form must not make a new version.');
    }

    public function test_cleared_inputs_are_read_as_left_out(): void
    {
        $configuration = $this->parse(array_replace(self::filledForm(), [
            'titleExcludeAny' => [],
            'seniority' => [],
            'workModes' => [],
            'countries' => [],
            'maxOfficeDaysPerWeek' => null,
            'contracts' => [],
            'salaryFloors' => [],
            'requiredLanguages' => [],
            'employerAllow' => [],
            'employerBlock' => [],
            'maxListingAgeDays' => null,
            'sourceAllowlist' => [],
            'eligibilityThreshold' => null,
            'notificationThreshold' => null,
        ]));

        $this->assertNull($configuration->maxOfficeDaysPerWeek);
        $this->assertNull($configuration->maxListingAgeDays);
        $this->assertSame([], $configuration->countries);
        $this->assertSame([], $configuration->salaryFloors);
        $this->assertSame(50, $configuration->eligibilityThreshold);
        $this->assertSame(75, $configuration->notificationThreshold);
        $this->assertNotEquals(PresetWeights::defaults(), $configuration->weights);
    }
}
