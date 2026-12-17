<?php

namespace App\Modules\Listings\Infrastructure\Models;

use App\Modules\Listings\Domain\ListingWorkMode;
use Carbon\CarbonImmutable;
use Database\Factories\ListingSnapshotFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * The full normalized content of a listing between valid_from and valid_to.
 * Written only when the normalized content hash changes; valid_to is the only
 * column that is updated later. canonical_content is the exact payload the
 * hash was computed from.
 *
 * @property string $id
 * @property string $source_listing_id
 * @property int $snapshot_number
 * @property CarbonImmutable $observed_at
 * @property CarbonImmutable $valid_from
 * @property CarbonImmutable|null $valid_to
 * @property string $adapter_version
 * @property string $parser_version
 * @property string $normalizer_version
 * @property string $dictionary_version
 * @property string $hash_version
 * @property string $content_hash
 * @property string $title
 * @property string $normalized_title
 * @property string|null $description
 * @property string|null $description_hash
 * @property string|null $employer_id
 * @property string|null $role_term_id
 * @property string|null $seniority_term_id
 * @property ListingWorkMode|null $work_mode
 * @property list<string> $work_modes
 * @property string|null $office_frequency
 * @property int|null $office_days_per_week
 * @property CarbonImmutable|null $published_at
 * @property CarbonImmutable|null $expires_at
 * @property list<array<string, mixed>> $locations
 * @property list<string> $languages
 * @property array<string, mixed> $source_attributes
 * @property array<string, int> $field_confidence
 * @property list<string|array{code: string, field: ?string, detail: ?string}> $warnings older rows may hold bare code strings
 * @property array<string, mixed> $canonical_content
 * @property string|null $raw_record_id
 * @property int $policy_version
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
#[Fillable([
    'source_listing_id', 'snapshot_number', 'observed_at', 'valid_from', 'valid_to', 'adapter_version', 'parser_version',
    'normalizer_version', 'dictionary_version', 'hash_version', 'content_hash', 'title', 'normalized_title', 'description',
    'description_hash', 'employer_id', 'role_term_id', 'seniority_term_id', 'work_mode', 'work_modes', 'office_frequency', 'office_days_per_week', 'published_at',
    'expires_at', 'locations', 'languages', 'source_attributes', 'field_confidence', 'warnings', 'canonical_content',
    'raw_record_id', 'policy_version',
])]
#[UseFactory(ListingSnapshotFactory::class)]
class ListingSnapshot extends Model
{
    /** @use HasFactory<ListingSnapshotFactory> */
    use HasFactory, HasUuids;

    protected $table = 'listing_snapshots';

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'snapshot_number' => 'integer',
            'observed_at' => 'immutable_datetime',
            'valid_from' => 'immutable_datetime',
            'valid_to' => 'immutable_datetime',
            'work_mode' => ListingWorkMode::class,
            'published_at' => 'immutable_datetime',
            'expires_at' => 'immutable_datetime',
            'locations' => 'array',
            'languages' => 'array',
            'source_attributes' => 'array',
            'field_confidence' => 'array',
            'warnings' => 'array',
            'work_modes' => 'array',
            'office_days_per_week' => 'integer',
            'canonical_content' => 'array',
            'policy_version' => 'integer',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<SourceListing, $this>
     */
    public function listing(): BelongsTo
    {
        return $this->belongsTo(SourceListing::class, 'source_listing_id');
    }

    /**
     * @return BelongsTo<Employer, $this>
     */
    public function employer(): BelongsTo
    {
        return $this->belongsTo(Employer::class, 'employer_id');
    }

    /**
     * @return HasMany<SalaryRange, $this>
     */
    public function salaryRanges(): HasMany
    {
        return $this->hasMany(SalaryRange::class, 'snapshot_id');
    }

    /**
     * @return HasMany<SnapshotTerm, $this>
     */
    public function terms(): HasMany
    {
        return $this->hasMany(SnapshotTerm::class, 'snapshot_id');
    }
}
