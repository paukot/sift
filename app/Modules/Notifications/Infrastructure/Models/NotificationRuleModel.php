<?php

namespace App\Modules\Notifications\Infrastructure\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * Eloquent record for `notification_rules`.
 *
 * @property string $id
 * @property string $user_id
 * @property string|null $role_preset_id
 * @property string $channel_id
 * @property list<string> $event_types
 * @property int $min_score
 * @property string $delivery_mode
 * @property int $digest_hour
 * @property bool $quiet_hours_enabled
 * @property string $quiet_hours_start
 * @property string $quiet_hours_end
 * @property string $quiet_hours_timezone
 * @property int $max_immediate_per_hour
 * @property int $max_immediate_per_day
 * @property int $material_change_cooldown_minutes
 * @property bool $enabled
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
#[Fillable([
    'id',
    'user_id',
    'role_preset_id',
    'channel_id',
    'event_types',
    'min_score',
    'delivery_mode',
    'digest_hour',
    'quiet_hours_enabled',
    'quiet_hours_start',
    'quiet_hours_end',
    'quiet_hours_timezone',
    'max_immediate_per_hour',
    'max_immediate_per_day',
    'material_change_cooldown_minutes',
    'enabled',
])]
class NotificationRuleModel extends Model
{
    use HasUuids;

    protected $table = 'notification_rules';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'event_types' => 'array',
            'min_score' => 'integer',
            'digest_hour' => 'integer',
            'quiet_hours_enabled' => 'boolean',
            'max_immediate_per_hour' => 'integer',
            'max_immediate_per_day' => 'integer',
            'material_change_cooldown_minutes' => 'integer',
            'enabled' => 'boolean',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }
}
