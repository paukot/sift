<?php

namespace App\Modules\Listings\Infrastructure\Persistence;

use App\Modules\Listings\Application\Contracts\SnapshotRepository;
use App\Modules\Listings\Application\Data\NewSnapshot;
use App\Modules\Listings\Application\Data\StoredSnapshot;
use App\Modules\Listings\Domain\FieldChange;
use App\Modules\Listings\Domain\LifecycleStatus;
use App\Modules\Listings\Infrastructure\Models\ListingChangeEvent;
use App\Modules\Listings\Infrastructure\Models\ListingSnapshot;
use App\Modules\Listings\Infrastructure\Models\SalaryRange;
use App\Modules\Listings\Infrastructure\Models\SnapshotTerm;
use App\Modules\Listings\Infrastructure\Models\SourceListing;
use App\Shared\Clock\Clock;
use Carbon\CarbonImmutable;
use DateTimeImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

final readonly class EloquentSnapshotRepository implements SnapshotRepository
{
    public function __construct(private Clock $clock) {}

    public function find(string $snapshotId): ?StoredSnapshot
    {
        $record = ListingSnapshot::query()->find($snapshotId);

        if ($record === null) {
            return null;
        }

        return new StoredSnapshot(
            id: $record->id,
            snapshotNumber: $record->snapshot_number,
            contentHash: $record->content_hash,
            hashVersion: $record->hash_version,
            validFrom: $record->valid_from->toDateTimeImmutable(),
            canonicalContent: $record->canonical_content,
        );
    }

    public function close(string $snapshotId, DateTimeImmutable $validTo): void
    {
        ListingSnapshot::query()->whereKey($snapshotId)->whereNull('valid_to')->update([
            'valid_to' => $validTo,
            'updated_at' => $this->clock->now(),
        ]);
    }

    public function create(NewSnapshot $snapshot): string
    {
        $now = $this->clock->now();

        $record = new ListingSnapshot;
        $record->forceFill([
            'source_listing_id' => $snapshot->listingId,
            'snapshot_number' => $snapshot->snapshotNumber,
            'observed_at' => $snapshot->observedAt,
            'valid_from' => $snapshot->validFrom,
            'valid_to' => null,
            'adapter_version' => $snapshot->versions->adapterVersion,
            'parser_version' => $snapshot->versions->parserVersion,
            'normalizer_version' => $snapshot->versions->normalizerVersion,
            'dictionary_version' => $snapshot->versions->dictionaryVersion,
            'hash_version' => $snapshot->hashVersion,
            'content_hash' => $snapshot->contentHash,
            'title' => $snapshot->title,
            'normalized_title' => $snapshot->normalizedTitle,
            'description' => $snapshot->description,
            'description_hash' => $snapshot->descriptionHash,
            'employer_id' => $snapshot->employerId,
            'role_term_id' => $snapshot->roleTermId,
            'seniority_term_id' => $snapshot->seniorityTermId,
            'work_mode' => $snapshot->workMode,
            'work_modes' => array_map(static fn ($mode): string => $mode->value, $snapshot->workModes),
            'office_days_per_week' => $snapshot->officeDaysPerWeek,
            'office_frequency' => $snapshot->officeDaysPerWeek === null ? null : $snapshot->officeDaysPerWeek.' office days a week',
            'published_at' => $snapshot->publishedAt,
            'expires_at' => $snapshot->expiresAt,
            'locations' => $snapshot->locations,
            'languages' => $snapshot->languages,
            'source_attributes' => $snapshot->sourceAttributes,
            'field_confidence' => $snapshot->fieldConfidence,
            'warnings' => $snapshot->warnings,
            'canonical_content' => $snapshot->canonicalContent,
            'raw_record_id' => $snapshot->rawRecordId,
            'policy_version' => $snapshot->versions->policyVersion,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $record->save();

        $this->insertSalaries($record->id, $snapshot, $now);
        $this->insertTerms($record->id, $snapshot, $now);

        return $record->id;
    }

    public function recordChanges(string $listingId, string $oldSnapshotId, string $newSnapshotId, array $changes, DateTimeImmutable $detectedAt): void
    {
        if ($changes === []) {
            return;
        }

        $now = $this->clock->now();

        ListingChangeEvent::query()->insert(array_map(fn (FieldChange $change): array => [
            'id' => (string) Str::uuid7(),
            'source_listing_id' => $listingId,
            'old_snapshot_id' => $oldSnapshotId,
            'new_snapshot_id' => $newSnapshotId,
            'field_code' => $change->field->value,
            'old_value' => $this->json($change->oldValue),
            'new_value' => $this->json($change->newValue),
            'materiality' => $change->materiality()->value,
            'detected_at' => $detectedAt,
            'created_at' => $now,
            'updated_at' => $now,
        ], $changes));
    }

    public function clearDescriptionsForSource(string $sourceId): int
    {
        return ListingSnapshot::query()
            ->whereIn('source_listing_id', SourceListing::query()->select('id')->where('source_id', $sourceId))
            ->whereNotNull('description')
            ->update([
                'description' => null,
                'updated_at' => $this->clock->now(),
            ]);
    }

    public function redactForSource(string $sourceId): int
    {
        $ids = $this->snapshotsOfSource($sourceId)->where(fn (Builder $query) => $this->holdsFreeText($query))->pluck('id');

        foreach ($ids->chunk(1000) as $chunk) {
            $this->redact(array_values($chunk->all()));
        }

        return $ids->count();
    }

    public function expiredWithText(string $sourceId, DateTimeImmutable $cutoff, int $limit): array
    {
        return array_values($this->snapshotsOfSource($sourceId)
            ->where(fn (Builder $query) => $query
                ->where('valid_to', '<', $cutoff)
                ->orWhereIn('source_listing_id', SourceListing::query()->select('id')
                    ->where('source_id', $sourceId)
                    ->where('lifecycle_status', LifecycleStatus::Removed->value)
                    ->where('last_seen_at', '<', $cutoff)))
            ->where(fn (Builder $query) => $this->holdsFreeText($query))
            ->orderBy('id')
            ->limit($limit)
            ->pluck('id')
            ->all());
    }

    public function redact(array $snapshotIds): void
    {
        if ($snapshotIds === []) {
            return;
        }

        $now = $this->clock->now();

        ListingSnapshot::query()->whereKey($snapshotIds)->update([
            'description' => null,
            'source_attributes' => '{}',
            'updated_at' => $now,
        ]);

        SnapshotTerm::query()->whereIn('snapshot_id', $snapshotIds)->update(['evidence' => '{}', 'updated_at' => $now]);
    }

    /**
     * @return Builder<ListingSnapshot>
     */
    private function snapshotsOfSource(string $sourceId): Builder
    {
        return ListingSnapshot::query()->whereIn('source_listing_id', SourceListing::query()->select('id')->where('source_id', $sourceId));
    }

    /**
     * @param  Builder<ListingSnapshot>  $query
     */
    private function holdsFreeText(Builder $query): void
    {
        $query->whereNotNull('description')
            ->orWhereRaw("source_attributes <> '{}'::jsonb AND source_attributes <> '[]'::jsonb")
            ->orWhereIn('id', SnapshotTerm::query()->select('snapshot_id')->whereRaw("evidence <> '{}'::jsonb AND evidence <> '[]'::jsonb"));
    }

    private function insertSalaries(string $snapshotId, NewSnapshot $snapshot, CarbonImmutable $now): void
    {
        if ($snapshot->salaries === []) {
            return;
        }

        SalaryRange::query()->insert(array_map(fn ($salary): array => [
            'id' => (string) Str::uuid7(),
            'snapshot_id' => $snapshotId,
            'contract_term_id' => $salary->contractTermId,
            'contract_label' => $salary->contractLabel,
            'amount_min_minor' => $salary->minMinor,
            'amount_max_minor' => $salary->maxMinor,
            'currency' => $salary->currency,
            'period' => $salary->period->value,
            'tax_basis' => $salary->taxBasis->value,
            'is_explicit' => $salary->isExplicit,
            'created_at' => $now,
            'updated_at' => $now,
        ], $snapshot->salaries));
    }

    private function insertTerms(string $snapshotId, NewSnapshot $snapshot, CarbonImmutable $now): void
    {
        if ($snapshot->terms === []) {
            return;
        }

        SnapshotTerm::query()->insert(array_map(fn ($term): array => [
            'id' => (string) Str::uuid7(),
            'snapshot_id' => $snapshotId,
            'term_id' => $term->termId,
            'relation' => $term->relation->value,
            'requirement' => $term->requirement->value,
            'confidence' => $term->confidence,
            'evidence' => json_encode($term->evidence === [] ? new \stdClass : $term->evidence, JSON_THROW_ON_ERROR),
            'created_at' => $now,
            'updated_at' => $now,
        ], $snapshot->terms));
    }

    private function json(mixed $value): ?string
    {
        return $value === null ? null : json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
    }
}
