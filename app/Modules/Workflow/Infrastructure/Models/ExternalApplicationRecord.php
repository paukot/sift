<?php

namespace App\Modules\Workflow\Infrastructure\Models;

use Carbon\CarbonImmutable;
use Database\Factories\ExternalApplicationRecordFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * An application the user entered by hand, to a vacancy Sift does not list.
 *
 * @property string $id
 * @property string $user_id
 * @property string $company
 * @property string $title
 * @property string|null $url
 * @property CarbonImmutable $applied_on
 * @property string $status
 * @property string|null $channel
 * @property CarbonImmutable|null $follow_up_on
 * @property string|null $next_action
 * @property string|null $notes
 * @property string|null $cv_id
 * @property bool $had_interview
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
#[Fillable(['user_id', 'company', 'title', 'url', 'applied_on', 'status', 'channel', 'follow_up_on', 'next_action', 'notes', 'cv_id', 'had_interview'])]
#[UseFactory(ExternalApplicationRecordFactory::class)]
class ExternalApplicationRecord extends Model
{
    /** @use HasFactory<ExternalApplicationRecordFactory> */
    use HasFactory, HasUuids;

    protected $table = 'user_external_applications';

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'applied_on' => 'immutable_date',
            'had_interview' => 'boolean',
            'follow_up_on' => 'immutable_date',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }
}
