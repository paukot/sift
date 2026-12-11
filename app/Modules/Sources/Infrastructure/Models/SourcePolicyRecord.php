<?php

namespace App\Modules\Sources\Infrastructure\Models;

use App\Modules\Sources\Domain\SourcePolicyStatus;
use Carbon\CarbonImmutable;
use Database\Factories\SourcePolicyRecordFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One immutable, effective-dated version of a source policy (docs/05, section 4).
 *
 * After insertion the only permitted change is closing the version by setting
 * effective_to once. Any other update, and any delete, throws
 * ImmutablePolicyVersion. The guard covers Eloquent saves; the database keeps
 * the single-open-version rule with a partial unique index.
 *
 * @property string $id
 * @property string $source_id
 * @property int $version
 * @property SourcePolicyStatus $status
 * @property string $acquisition_method
 * @property bool $automated_access_allowed
 * @property bool $store_raw_body_allowed
 * @property bool $store_description_allowed
 * @property bool $display_description_allowed
 * @property bool $third_party_ai_allowed
 * @property array<string, string> $metadata_permissions
 * @property list<string> $allowed_hosts
 * @property list<array{host: string, path: string}> $allowed_paths
 * @property list<string> $forbidden_paths
 * @property array<string, mixed> $robots_signals
 * @property int $requests_per_minute
 * @property int $max_concurrency
 * @property int $raw_retention_days
 * @property int $normalized_retention_days
 * @property array{link_back_required: bool, show_source_name: bool} $attribution
 * @property CarbonImmutable|null $robots_reviewed_at
 * @property CarbonImmutable|null $terms_reviewed_at
 * @property CarbonImmutable|null $next_review_at
 * @property string|null $reviewer
 * @property string|null $decision_notes
 * @property array{timezone: string, days: list<int>, start: string, end: string}|null $polling_window
 * @property CarbonImmutable $effective_from
 * @property CarbonImmutable|null $effective_to
 * @property CarbonImmutable|null $created_at
 */
#[Fillable([
    'source_id', 'version', 'status', 'acquisition_method',
    'automated_access_allowed', 'store_raw_body_allowed', 'store_description_allowed',
    'display_description_allowed', 'third_party_ai_allowed', 'metadata_permissions',
    'allowed_hosts', 'allowed_paths', 'forbidden_paths', 'robots_signals',
    'requests_per_minute', 'max_concurrency', 'raw_retention_days', 'normalized_retention_days',
    'attribution', 'robots_reviewed_at', 'terms_reviewed_at', 'next_review_at',
    'reviewer', 'decision_notes', 'polling_window', 'effective_from', 'effective_to',
])]
#[UseFactory(SourcePolicyRecordFactory::class)]
class SourcePolicyRecord extends Model
{
    /** @use HasFactory<SourcePolicyRecordFactory> */
    use HasFactory, HasUuids;

    protected $table = 'source_policies';

    public $timestamps = false;

    protected static function booted(): void
    {
        static::updating(function (self $record): void {
            $isClosure = array_keys($record->getDirty()) === ['effective_to']
                && $record->getOriginal('effective_to') === null;

            if (! $isClosure) {
                throw ImmutablePolicyVersion::cannotChange();
            }
        });

        static::deleting(function (): void {
            throw ImmutablePolicyVersion::cannotDelete();
        });
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'version' => 'integer',
            'status' => SourcePolicyStatus::class,
            'automated_access_allowed' => 'boolean',
            'store_raw_body_allowed' => 'boolean',
            'store_description_allowed' => 'boolean',
            'display_description_allowed' => 'boolean',
            'third_party_ai_allowed' => 'boolean',
            'metadata_permissions' => 'array',
            'allowed_hosts' => 'array',
            'allowed_paths' => 'array',
            'forbidden_paths' => 'array',
            'robots_signals' => 'array',
            'requests_per_minute' => 'integer',
            'max_concurrency' => 'integer',
            'raw_retention_days' => 'integer',
            'normalized_retention_days' => 'integer',
            'attribution' => 'array',
            'polling_window' => 'array',
            'robots_reviewed_at' => 'immutable_datetime',
            'terms_reviewed_at' => 'immutable_datetime',
            'next_review_at' => 'immutable_datetime',
            'effective_from' => 'immutable_datetime',
            'effective_to' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<Source, $this>
     */
    public function source(): BelongsTo
    {
        return $this->belongsTo(Source::class, 'source_id');
    }
}
