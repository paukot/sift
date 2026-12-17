<?php

namespace Tests\Unit\Sources;

use App\Modules\Sources\Application\Data\ListingReference;
use App\Modules\Sources\Application\Data\ReferenceSignals;
use PHPUnit\Framework\TestCase;

class ReferenceSignalsTest extends TestCase
{
    private function reference(mixed $signals): ListingReference
    {
        return new ListingReference('just_join_it', 'x', 'https://justjoin.it/job-offer/x', [ReferenceSignals::HINT => $signals]);
    }

    public function test_signals_survive_the_round_trip_through_a_hint(): void
    {
        $signals = new ReferenceSignals('Senior PHP Developer', ['PHP', 'Docker'], ['Senior'], 'backend');

        $this->assertEquals($signals, ReferenceSignals::of($this->reference($signals->toHint())));
    }

    public function test_a_slug_gives_its_words_without_the_trailing_id(): void
    {
        $this->assertSame('acme php developer krakow php', ReferenceSignals::fromSlug('acme-php-developer--krakow-php-1a2b3c4d', 'php')->title);
        $this->assertSame('cafe1234', ReferenceSignals::fromSlug('cafe1234')->title, 'A lone hex-looking token is a word, not an id.');
    }

    public function test_missing_or_malformed_signals_read_as_nothing_known(): void
    {
        $this->assertEquals(new ReferenceSignals, ReferenceSignals::of(new ListingReference('just_join_it', 'x', 'https://justjoin.it/job-offer/x')));
        $this->assertEquals(new ReferenceSignals, ReferenceSignals::of($this->reference('Senior PHP')));
        $this->assertEquals(
            new ReferenceSignals(null, ['PHP'], ['Mid']),
            ReferenceSignals::of($this->reference(['title' => ' ', 'technologies' => ['PHP', '', 7], 'seniority' => 'Mid'])),
        );
    }
}
