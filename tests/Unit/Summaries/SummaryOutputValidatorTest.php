<?php

namespace Tests\Unit\Summaries;

use App\Modules\Summaries\Domain\InvalidSummaryOutput;
use App\Modules\Summaries\Domain\SummaryContract;
use App\Modules\Summaries\Domain\SummaryOutputValidator;
use Closure;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class SummaryOutputValidatorTest extends TestCase
{
    public function test_a_complete_answer_with_known_evidence_is_accepted(): void
    {
        $output = self::answer();

        $validated = (new SummaryOutputValidator)->validate((string) json_encode($output), SummaryContract::schema(), ['paragraph:1']);

        $this->assertSame($output, $validated);
    }

    /**
     * @param  Closure(array<string, mixed>): array<string, mixed>  $breakIt
     */
    #[DataProvider('violations')]
    public function test_an_answer_that_breaks_a_rule_is_rejected_whole(Closure $breakIt): void
    {
        $this->expectException(InvalidSummaryOutput::class);

        (new SummaryOutputValidator)->validate((string) json_encode($breakIt(self::answer())), SummaryContract::schema(), ['paragraph:1']);
    }

    /**
     * @return array<string, array{Closure(array<string, mixed>): array<string, mixed>}>
     */
    public static function violations(): array
    {
        $claim = ['text' => 'Writes APIs', 'evidence' => ['paragraph:1']];

        return [
            'missing field' => [static fn (array $o): array => array_diff_key($o, ['benefits' => true])],
            'extra field' => [static fn (array $o): array => [...$o, 'score' => 99]],
            'wrong type' => [static fn (array $o): array => [...$o, 'summary' => 12]],
            'blank summary' => [static fn (array $o): array => [...$o, 'summary' => '  ']],
            'summary too long' => [static fn (array $o): array => [...$o, 'summary' => str_repeat('a', 901)]],
            'unknown confidence' => [static fn (array $o): array => [...$o, 'confidence' => 'certain']],
            'other schema version' => [static fn (array $o): array => [...$o, 'schemaVersion' => 2]],
            'object where a list belongs' => [static fn (array $o): array => [...$o, 'responsibilities' => ['a' => $claim]]],
            'too many items' => [static fn (array $o): array => [...$o, 'responsibilities' => array_fill(0, 13, $claim)]],
            'claim without evidence' => [static fn (array $o): array => [...$o, 'responsibilities' => [['text' => 'x', 'evidence' => []]]]],
            'invented evidence' => [static fn (array $o): array => [...$o, 'benefits' => [['text' => 'x', 'evidence' => ['paragraph:9']]]]],
            'value without evidence' => [static fn (array $o): array => [...$o, 'domain' => ['value' => 'fintech', 'evidence' => []]]],
            'evidence without value' => [static fn (array $o): array => [...$o, 'domain' => ['value' => null, 'evidence' => ['paragraph:1']]]],
        ];
    }

    public function test_text_that_is_not_json_is_rejected(): void
    {
        $this->expectException(InvalidSummaryOutput::class);

        (new SummaryOutputValidator)->validate('Here is your summary: ...', SummaryContract::schema(), []);
    }

    /**
     * @return array<string, mixed>
     */
    private static function answer(): array
    {
        return [
            'schemaVersion' => 1,
            'language' => 'en',
            'summary' => 'A backend role.',
            'responsibilities' => [['text' => 'Writes APIs', 'evidence' => ['paragraph:1']]],
            'mustHaveSkills' => [['term' => 'PHP', 'text' => 'PHP required', 'evidence' => ['paragraph:1']]],
            'niceToHaveSkills' => [],
            'domain' => ['value' => null, 'evidence' => []],
            'teamContext' => [],
            'languageRequirements' => [],
            'workArrangement' => ['text' => 'Remote', 'evidence' => ['paragraph:1']],
            'compensationFacts' => [],
            'recruitmentProcess' => [],
            'benefits' => [],
            'concernsOrAmbiguities' => [],
            'questionsToAsk' => ['What is the team size?'],
            'unsupportedFields' => ['benefits'],
            'confidence' => 'medium',
        ];
    }
}
