<?php

namespace App\Modules\Sources\Infrastructure\Persistence;

use App\Modules\Sources\Application\Contracts\SourceRepository;
use App\Modules\Sources\Application\Data\SourceIdentity;
use App\Modules\Sources\Domain\CircuitSnapshot;
use App\Modules\Sources\Domain\CircuitState;
use App\Modules\Sources\Domain\SourceHealth;
use App\Modules\Sources\Domain\UnknownSource;
use App\Modules\Sources\Infrastructure\Models\Source;
use App\Shared\Clock\Clock;

final readonly class EloquentSourceRepository implements SourceRepository
{
    public function __construct(private Clock $clock) {}

    public function setEnabled(string $sourceCode, bool $enabled): void
    {
        $source = $this->find($sourceCode);

        $source->enabled = $enabled;
        $source->save();
    }

    public function identityOf(string $sourceCode): ?SourceIdentity
    {
        $source = Source::query()->where('code', $sourceCode)->first();

        return $source === null ? null : new SourceIdentity($source->id, $source->code);
    }

    public function all(): array
    {
        return array_values(Source::query()->orderBy('code')->get(['id', 'code'])
            ->map(static fn (Source $source): SourceIdentity => new SourceIdentity($source->id, $source->code))
            ->all());
    }

    public function identityById(string $sourceId): ?SourceIdentity
    {
        $source = Source::query()->find($sourceId);

        return $source === null ? null : new SourceIdentity($source->id, $source->code);
    }

    public function enabledSourceCodes(): array
    {
        return array_values(Source::query()->where('enabled', true)->orderBy('code')->pluck('code')->all());
    }

    public function setHealth(string $sourceCode, SourceHealth $health): void
    {
        $source = $this->find($sourceCode);

        $source->health_status = $health->value;
        $source->save();
    }

    public function healthOf(string $sourceCode): SourceHealth
    {
        return SourceHealth::tryFrom($this->find($sourceCode)->health_status) ?? SourceHealth::Unknown;
    }

    public function circuitOf(string $sourceCode): CircuitSnapshot
    {
        $source = $this->find($sourceCode);

        return new CircuitSnapshot(
            state: $source->circuit_state ?? CircuitState::Closed,
            openedAt: $source->circuit_opened_at?->toDateTimeImmutable(),
            reason: $source->circuit_reason,
            cooldownSeconds: $source->circuit_cooldown_seconds,
            consecutiveFailedRuns: (int) ($source->consecutive_failed_runs ?? 0),
            consecutiveParseFailureRuns: (int) ($source->consecutive_parse_failure_runs ?? 0),
            consecutiveEmptyRuns: (int) ($source->consecutive_empty_runs ?? 0),
            hasDiscoveredListings: (bool) ($source->has_discovered_listings ?? false),
        );
    }

    public function saveCircuit(string $sourceCode, CircuitSnapshot $circuit): void
    {
        $source = $this->find($sourceCode);
        $source->forceFill([
            'circuit_state' => $circuit->state,
            'circuit_opened_at' => $circuit->openedAt,
            'circuit_reason' => $circuit->reason,
            'circuit_cooldown_seconds' => $circuit->cooldownSeconds,
            'consecutive_failed_runs' => $circuit->consecutiveFailedRuns,
            'consecutive_parse_failure_runs' => $circuit->consecutiveParseFailureRuns,
            'consecutive_empty_runs' => $circuit->consecutiveEmptyRuns,
            'has_discovered_listings' => $circuit->hasDiscoveredListings,
            'updated_at' => $this->clock->now(),
        ])->save();
    }

    private function find(string $sourceCode): Source
    {
        return Source::query()->where('code', $sourceCode)->first()
            ?? throw UnknownSource::withCode($sourceCode);
    }
}
