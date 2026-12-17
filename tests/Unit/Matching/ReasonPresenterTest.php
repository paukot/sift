<?php

namespace Tests\Unit\Matching;

use App\Modules\Matching\Presentation\Http\ReasonPresenter;
use PHPUnit\Framework\TestCase;

class ReasonPresenterTest extends TestCase
{
    public function test_a_code_reads_as_its_words_unless_it_needs_an_explanation(): void
    {
        $presenter = new ReasonPresenter;

        $this->assertSame('Title role match', $presenter->label('TITLE_ROLE_MATCH'));
        $this->assertSame('Required skill is only nice-to-have in this offer', $presenter->label('REQUIRED_SKILL_OPTIONAL_ONLY'));
        $this->assertSame('Share of the required stack your preset knows', $presenter->label('STACK_FIT'));
        $this->assertSame('Salary is not considered by this preset', $presenter->label('SALARY_NOT_CONSIDERED'));
    }
}
