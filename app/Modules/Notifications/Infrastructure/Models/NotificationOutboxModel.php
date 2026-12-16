<?php

namespace App\Modules\Notifications\Infrastructure\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * Eloquent record for `notification_outbox`.
 *
 * @property string $id
 * @property string $user_id
 * @property string $channel_id
 * @property string|null $rule_id
 * @property string|null $cluster_id
 * @property string|null $preset_version_id
 * @property string|null $source_code
 * @property string $event_type
 * @property string $event_version
 * @property string $idempotency_key
 * @property string $status
 * @property array<string, mixed> $payload
 * @property int $attempts
 * @property CarbonImmutable|null $not_before
 * @property CarbonImmutable|null $sent_at
 * @property string|null $provider_message_id
 * @property string|null $last_error_code
 * @property string|null $last_error_message
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
#[Fillable([
    'id',
    'user_id',
    'channel_id',
    'rule_id',
    'cluster_id',
    'preset_version_id',
    'source_code',
    'event_type',
    'event_version',
    'idempotency_key',
    'status',
    'payload',
    'attempts',
    'not_before',
    'sent_at',
    'provider_message_id',
    'last_error_code',
    'last_error_message',
])]
class NotificationOutboxModel extends Model
{
    use HasUuids;

    protected $table = 'notification_outbox';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'payload' => 'array',
            'attempts' => 'integer',
            'not_before' => 'immutable_datetime',
            'sent_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }
}
