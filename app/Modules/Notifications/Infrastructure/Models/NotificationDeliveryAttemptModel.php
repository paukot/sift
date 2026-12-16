<?php

namespace App\Modules\Notifications\Infrastructure\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * Eloquent record for `notification_delivery_attempts`.
 *
 * @property string $id
 * @property string $outbox_id
 * @property int $attempt_number
 * @property CarbonImmutable $started_at
 * @property CarbonImmutable $finished_at
 * @property string $result
 * @property int|null $http_status
 * @property string|null $provider_message_id
 * @property int|null $retry_after_seconds
 * @property string|null $error_code
 * @property string|null $sanitized_error
 * @property array<string, mixed> $response_metadata
 * @property CarbonImmutable $created_at
 */
#[Fillable([
    'id',
    'outbox_id',
    'attempt_number',
    'started_at',
    'finished_at',
    'result',
    'http_status',
    'provider_message_id',
    'retry_after_seconds',
    'error_code',
    'sanitized_error',
    'response_metadata',
    'created_at',
])]
class NotificationDeliveryAttemptModel extends Model
{
    use HasUuids;

    public $timestamps = false;

    protected $table = 'notification_delivery_attempts';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'attempt_number' => 'integer',
            'http_status' => 'integer',
            'retry_after_seconds' => 'integer',
            'response_metadata' => 'array',
            'started_at' => 'immutable_datetime',
            'finished_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
        ];
    }
}
