<?php

namespace App\Modules\Notifications\Infrastructure\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * Eloquent record for `notification_channels`.
 *
 * @property string $id
 * @property string $user_id
 * @property string $type
 * @property string $name
 * @property string|null $discord_user_id
 * @property string|null $discord_dm_channel_id
 * @property string|null $encrypted_secret
 * @property string|null $verification_token_hash
 * @property CarbonImmutable|null $verification_expires_at
 * @property CarbonImmutable|null $verified_at
 * @property bool $enabled
 * @property string|null $fallback_channel_id
 * @property string|null $last_error_code
 * @property string|null $last_error_message
 * @property CarbonImmutable|null $last_failed_at
 * @property array<string, mixed> $configuration
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
#[Fillable([
    'id',
    'user_id',
    'type',
    'name',
    'discord_user_id',
    'discord_dm_channel_id',
    'encrypted_secret',
    'verification_token_hash',
    'verification_expires_at',
    'verified_at',
    'enabled',
    'fallback_channel_id',
    'last_error_code',
    'last_error_message',
    'last_failed_at',
    'configuration',
])]
class NotificationChannelModel extends Model
{
    use HasUuids;

    protected $table = 'notification_channels';

    /** @var list<string> */
    protected $hidden = ['encrypted_secret', 'verification_token_hash'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'enabled' => 'boolean',
            'configuration' => 'array',
            'verification_expires_at' => 'immutable_datetime',
            'verified_at' => 'immutable_datetime',
            'last_failed_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }
}
