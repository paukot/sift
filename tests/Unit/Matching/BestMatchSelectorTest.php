<?php

namespace Tests\Unit\Matching;

use App\Modules\Matching\Domain\BestMatchSelector;
use App\Modules\Matching\Domain\PresetMatch;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

class BestMatchSelectorTest extends TestCase
{
    /**
     * @param  array<string, mixed>  $overrides
     */
    private function match(string $evaluationId, array $overrides = []): PresetMatch
    {
        return new PresetMatch(...[
            'evaluationId' => $evaluationId,
            'listingId' => 'listing',
            'presetId' => 'preset-b',
            'presetVersionId' => 'version',
            'presetName' => 'Preset',
            'presetPriority' => 100,
            'score' => 70,
            'evaluatedAt' => new DateTimeImmutable('2026-12-15 12:00:00+00:00'),
            ...$overrides,
        ]);
    }

    public function test_no_matches_give_no_best_match(): void
    {
        $this->assertNull((new BestMatchSelector)->select([]));
    }

    public function test_the_highest_score_wins_over_everything_else(): void
    {
        $best = (new BestMatchSelector)->select([
            $this->match('low', ['score' => 60, 'presetPriority' => 1]),
            $this->match('high', ['score' => 61, 'presetPriority' => 900]),
        ]);

        $this->assertSame('high', $best?->evaluationId);
    }

    public function test_the_lower_priority_number_wins_a_score_tie(): void
    {
        $best = (new BestMatchSelector)->select([
            $this->match('later', ['presetPriority' => 100]),
            $this->match('first', ['presetPriority' => 10]),
        ]);

        $this->assertSame('first', $best?->evaluationId);
    }

    public function test_the_smaller_preset_id_then_the_newer_evaluation_then_the_evaluation_id_break_the_rest(): void
    {
        $selector = new BestMatchSelector;

        $this->assertSame('a', $selector->select([
            $this->match('b', ['presetId' => 'preset-z']),
            $this->match('a', ['presetId' => 'preset-a']),
        ])?->evaluationId);

        $this->assertSame('newer', $selector->select([
            $this->match('older', ['evaluatedAt' => new DateTimeImmutable('2026-12-14 12:00:00+00:00')]),
            $this->match('newer', ['evaluatedAt' => new DateTimeImmutable('2026-12-15 12:00:00+00:00')]),
        ])?->evaluationId);

        $this->assertSame('a', $selector->select([$this->match('b'), $this->match('a')])?->evaluationId);
    }

    public function test_the_result_does_not_depend_on_input_order(): void
    {
        $matches = [
            $this->match('c', ['score' => 80]),
            $this->match('a', ['score' => 80]),
            $this->match('b', ['score' => 79]),
        ];

        $selector = new BestMatchSelector;

        $this->assertSame('a', $selector->select($matches)?->evaluationId);
        $this->assertSame('a', $selector->select(array_reverse($matches))?->evaluationId);
    }
}
