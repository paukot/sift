<?php

namespace App\Modules\Notifications\Infrastructure\Persistence;

use App\Modules\Notifications\Application\Contracts\NotificationRuleRepository;
use App\Modules\Notifications\Application\Data\NewNotificationRule;
use App\Modules\Notifications\Application\Data\NotificationRuleRecord;
use App\Modules\Notifications\Application\RuleNotFound;
use App\Modules\Notifications\Domain\DeliveryMode;
use App\Modules\Notifications\Domain\NotificationEventType;
use App\Modules\Notifications\Infrastructure\Models\NotificationRuleModel;
use App\Shared\Clock\Clock;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final readonly class EloquentNotificationRuleRepository implements NotificationRuleRepository
{
    public function __construct(private Clock $clock) {}

    public function create(NewNotificationRule $rule): NotificationRuleRecord
    {
        $now = $this->clock->now();

        /** @var NotificationRuleModel $model */
        $model = NotificationRuleModel::query()->create([
            'id' => $rule->id,
            'user_id' => $rule->userId,
            'role_preset_id' => $rule->rolePresetId,
            'channel_id' => $rule->channelId,
            'event_types' => array_map(static fn (NotificationEventType $type): string => $type->value, $rule->eventTypes),
            'min_score' => $rule->minScore,
            'delivery_mode' => $rule->deliveryMode->value,
            'digest_hour' => $rule->digestHour,
            'quiet_hours_enabled' => $rule->quietHoursEnabled,
            'quiet_hours_start' => $rule->quietHoursStart,
            'quiet_hours_end' => $rule->quietHoursEnd,
            'quiet_hours_timezone' => $rule->quietHoursTimezone,
            'max_immediate_per_hour' => $rule->maxImmediatePerHour,
            'max_immediate_per_day' => $rule->maxImmediatePerDay,
            'material_change_cooldown_minutes' => $rule->materialChangeCooldownMinutes,
            'enabled' => $rule->enabled,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        return $this->toRecord($model);
    }

    public function findForUser(string $userId, string $ruleId): ?NotificationRuleRecord
    {
        $model = NotificationRuleModel::query()
            ->where('user_id', $userId)
            ->find($ruleId);

        return $model === null ? null : $this->toRecord($model);
    }

    public function forUser(string $userId): array
    {
        return array_values(
            NotificationRuleModel::query()
                ->where('user_id', $userId)
                ->orderBy('created_at')
                ->orderBy('id')
                ->get()
                ->map(fn (NotificationRuleModel $model): NotificationRuleRecord => $this->toRecord($model))
                ->all(),
        );
    }

    public function activeMatchRulesForPreset(string $userId, string $rolePresetId): array
    {
        return array_values(
            NotificationRuleModel::query()
                ->where('user_id', $userId)
                ->where('role_preset_id', $rolePresetId)
                ->where('enabled', true)
                ->whereNotIn('user_id', $this->deactivatedUsers())
                ->orderBy('created_at')
                ->orderBy('id')
                ->get()
                ->map(fn (NotificationRuleModel $model): NotificationRuleRecord => $this->toRecord($model))
                ->all(),
        );
    }

    public function activeSourceHealthRules(): array
    {
        return array_values(
            NotificationRuleModel::query()
                ->whereNull('role_preset_id')
                ->where('enabled', true)
                // Source health is the admin's concern only.
                ->whereIn('user_id', DB::table('users')->where('role', 'admin')->whereNull('deleted_at')->select('id'))
                ->orderBy('created_at')
                ->orderBy('id')
                ->get()
                ->map(fn (NotificationRuleModel $model): NotificationRuleRecord => $this->toRecord($model))
                ->filter(static fn (NotificationRuleRecord $rule): bool => $rule->acceptsEventType(NotificationEventType::SourceHealth))
                ->all(),
        );
    }

    public function activeRulesByDeliveryMode(DeliveryMode $mode): array
    {
        return array_values(
            NotificationRuleModel::query()
                ->where('delivery_mode', $mode->value)
                ->where('enabled', true)
                ->whereNotIn('user_id', $this->deactivatedUsers())
                ->orderBy('created_at')
                ->orderBy('id')
                ->get()
                ->map(fn (NotificationRuleModel $model): NotificationRuleRecord => $this->toRecord($model))
                ->all(),
        );
    }

    public function update(NotificationRuleRecord $rule): NotificationRuleRecord
    {
        $model = NotificationRuleModel::query()
            ->where('user_id', $rule->userId)
            ->find($rule->id);

        if ($model === null) {
            throw RuleNotFound::withId($rule->id);
        }

        $model->forceFill([
            'role_preset_id' => $rule->rolePresetId,
            'channel_id' => $rule->channelId,
            'event_types' => array_map(static fn (NotificationEventType $type): string => $type->value, $rule->eventTypes),
            'min_score' => $rule->minScore,
            'delivery_mode' => $rule->deliveryMode->value,
            'digest_hour' => $rule->digestHour,
            'quiet_hours_enabled' => $rule->quietHoursEnabled,
            'quiet_hours_start' => $rule->quietHoursStart,
            'quiet_hours_end' => $rule->quietHoursEnd,
            'quiet_hours_timezone' => $rule->quietHoursTimezone,
            'max_immediate_per_hour' => $rule->maxImmediatePerHour,
            'max_immediate_per_day' => $rule->maxImmediatePerDay,
            'material_change_cooldown_minutes' => $rule->materialChangeCooldownMinutes,
            'enabled' => $rule->enabled,
            'updated_at' => $this->clock->now(),
        ])->save();

        return $this->toRecord($model);
    }

    public function deleteForUser(string $userId, string $ruleId): bool
    {
        return NotificationRuleModel::query()
            ->where('user_id', $userId)
            ->whereKey($ruleId)
            ->delete() > 0;
    }

    private function toRecord(NotificationRuleModel $model): NotificationRuleRecord
    {
        return new NotificationRuleRecord(
            id: $model->id,
            userId: $model->user_id,
            rolePresetId: $model->role_preset_id,
            channelId: $model->channel_id,
            eventTypes: array_map(
                static fn (string $type): NotificationEventType => NotificationEventType::from($type),
                $model->event_types,
            ),
            minScore: $model->min_score,
            deliveryMode: DeliveryMode::from($model->delivery_mode),
            digestHour: $model->digest_hour,
            quietHoursEnabled: $model->quiet_hours_enabled,
            quietHoursStart: $model->quiet_hours_start,
            quietHoursEnd: $model->quiet_hours_end,
            quietHoursTimezone: $model->quiet_hours_timezone,
            maxImmediatePerHour: $model->max_immediate_per_hour,
            maxImmediatePerDay: $model->max_immediate_per_day,
            materialChangeCooldownMinutes: $model->material_change_cooldown_minutes,
            enabled: $model->enabled,
            createdAt: $model->created_at->toDateTimeImmutable(),
            updatedAt: $model->updated_at->toDateTimeImmutable(),
        );
    }

    private function deactivatedUsers(): Builder
    {
        return DB::table('users')->whereNotNull('deleted_at')->select('id');
    }
}
