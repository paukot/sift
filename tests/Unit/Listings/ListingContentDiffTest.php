<?php

namespace Tests\Unit\Listings;

use App\Modules\Listings\Domain\ChangeField;
use App\Modules\Listings\Domain\ChangeMateriality;
use App\Modules\Listings\Domain\ListingContentDiff;
use PHPUnit\Framework\TestCase;
use Tests\Support\ListingFixtures;

class ListingContentDiffTest extends TestCase
{
    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function payload(array $overrides = []): array
    {
        return ListingFixtures::hasher()->fingerprint(ListingFixtures::observed('source-1', $overrides))->payload;
    }

    public function test_identical_payloads_have_no_changes(): void
    {
        $this->assertSame([], ListingContentDiff::between($this->payload(), $this->payload()));
    }

    public function test_key_order_inside_a_value_is_not_a_change(): void
    {
        $old = ['title' => 'x', 'salaries' => [['min' => 1, 'max' => 2]]];
        $new = ['title' => 'x', 'salaries' => [['max' => 2, 'min' => 1]]];

        $this->assertSame([], ListingContentDiff::between($old, $new));
    }

    public function test_every_field_maps_to_its_code_and_materiality(): void
    {
        $expected = [
            'title' => [ChangeField::Title, ChangeMateriality::Material],
            'salary' => [ChangeField::Salary, ChangeMateriality::Material],
            'seniority' => [ChangeField::Seniority, ChangeMateriality::Material],
            'work_mode' => [ChangeField::WorkMode, ChangeMateriality::Material],
            'office_days' => [ChangeField::OfficeDays, ChangeMateriality::Material],
            'locations' => [ChangeField::Locations, ChangeMateriality::Material],
            'contract' => [ChangeField::Contract, ChangeMateriality::Material],
            'technologies' => [ChangeField::Technologies, ChangeMateriality::Material],
            'employer' => [ChangeField::Employer, ChangeMateriality::Minor],
            'role' => [ChangeField::Role, ChangeMateriality::Minor],
            'published_at' => [ChangeField::PublishedAt, ChangeMateriality::Minor],
            'expires_at' => [ChangeField::ExpiresAt, ChangeMateriality::Minor],
            'languages' => [ChangeField::Languages, ChangeMateriality::Minor],
            'description' => [ChangeField::Description, ChangeMateriality::Minor],
        ];

        $this->assertCount(count(ChangeField::cases()), $expected);

        foreach ($expected as $code => [$field, $materiality]) {
            $this->assertSame($code, $field->value);
            $this->assertSame($materiality, $field->materiality(), $code);
        }
    }

    public function test_office_days_a_payload_from_before_the_field_existed_did_not_state_are_no_change(): void
    {
        $legacy = $this->payload();
        unset($legacy['office_days_per_week']);

        $this->assertSame([], ListingContentDiff::between($legacy, $this->payload()));

        $changes = ListingContentDiff::between($legacy, $this->payload(['officeDaysPerWeek' => 1]));
        $this->assertCount(1, $changes);
        $this->assertSame(ChangeField::OfficeDays, $changes[0]->field);
        $this->assertSame([null, 1], [$changes[0]->oldValue, $changes[0]->newValue]);
    }

    public function test_a_diff_reports_old_and_new_values_per_field(): void
    {
        $changes = ListingContentDiff::between(
            $this->payload(),
            $this->payload(['title' => 'Senior PHP Engineer', 'contractCodes' => ['b2b', 'employment']]),
        );

        $this->assertCount(2, $changes);
        [$title, $contract] = $changes;

        $this->assertSame(ChangeField::Title, $title->field);
        $this->assertSame('Senior PHP Developer', $title->oldValue);
        $this->assertSame('Senior PHP Engineer', $title->newValue);
        $this->assertSame(ChangeField::Contract, $contract->field);
        $this->assertSame(['b2b'], $contract->oldValue);
        $this->assertSame(['b2b', 'employment'], $contract->newValue);
    }
}
