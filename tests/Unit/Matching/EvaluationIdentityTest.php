<?php

namespace Tests\Unit\Matching;

use App\Modules\Matching\Domain\EvaluationIdentity;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class EvaluationIdentityTest extends TestCase
{
    /**
     * @param  array<string, mixed>  $overrides
     */
    private function hash(array $overrides = []): string
    {
        $parts = [
            'snapshotId' => 'snapshot-1',
            'contentHash' => str_repeat('a', 64),
            'hashVersion' => 'content-1',
            'presetVersionId' => 'version-1',
            'configurationHash' => str_repeat('b', 64),
            'dictionaryVersion' => 'core-3',
            'matcherVersion' => 'matcher-1',
            'rankingVersion' => 'ranking-1',
            'conversionVersion' => 'none',
            'evaluatedAt' => new DateTimeImmutable('2026-12-15 12:00:00+00:00'),
            ...$overrides,
        ];

        return EvaluationIdentity::hash(...$parts);
    }

    public function test_the_same_parts_give_the_same_hash(): void
    {
        $this->assertSame($this->hash(), $this->hash());
        $this->assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $this->hash());
    }

    /**
     * @return iterable<string, array{string, mixed}>
     */
    public static function everyIdentityPart(): iterable
    {
        yield 'snapshot id' => ['snapshotId', 'snapshot-2'];
        yield 'content hash' => ['contentHash', str_repeat('c', 64)];
        yield 'hash version' => ['hashVersion', 'content-2'];
        yield 'preset version id' => ['presetVersionId', 'version-2'];
        yield 'configuration hash' => ['configurationHash', str_repeat('d', 64)];
        yield 'dictionary version' => ['dictionaryVersion', 'core-4'];
        yield 'matcher version' => ['matcherVersion', 'matcher-2'];
        yield 'ranking version' => ['rankingVersion', 'ranking-2'];
        yield 'conversion version' => ['conversionVersion', 'ecb-2026-12-15'];
        yield 'evaluation time' => ['evaluatedAt', new DateTimeImmutable('2026-12-15 12:00:01+00:00')];
    }

    #[DataProvider('everyIdentityPart')]
    public function test_changing_any_part_changes_the_hash(string $part, mixed $value): void
    {
        $this->assertNotSame($this->hash(), $this->hash([$part => $value]));
    }

    public function test_the_same_instant_in_another_timezone_gives_the_same_hash(): void
    {
        $this->assertSame(
            $this->hash(),
            $this->hash(['evaluatedAt' => new DateTimeImmutable('2026-12-15 13:00:00+01:00')]),
        );
    }

    public function test_the_evaluation_time_is_cut_to_whole_seconds(): void
    {
        $this->assertSame(
            $this->hash(),
            $this->hash(['evaluatedAt' => new DateTimeImmutable('2026-12-15 12:00:00.750000+00:00')]),
        );
    }

    public function test_parts_cannot_be_shifted_between_fields(): void
    {
        $this->assertNotSame(
            $this->hash(['snapshotId' => 'a', 'presetVersionId' => 'bc']),
            $this->hash(['snapshotId' => 'ab', 'presetVersionId' => 'c']),
        );
    }
}
