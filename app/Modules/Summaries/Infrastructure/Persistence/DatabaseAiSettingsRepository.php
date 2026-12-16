<?php

namespace App\Modules\Summaries\Infrastructure\Persistence;

use App\Modules\Summaries\Application\Contracts\AiSettingsRepository;
use App\Shared\Clock\Clock;
use Illuminate\Support\Facades\DB;

final readonly class DatabaseAiSettingsRepository implements AiSettingsRepository
{
    public function __construct(private Clock $clock) {}

    public function isEnabled(string $userId): bool
    {
        return DB::table('ai_settings')->where('user_id', $userId)->where('enabled', true)->exists();
    }

    public function isEnabledForAnyUser(): bool
    {
        return DB::table('ai_settings')
            ->join('users', 'users.id', '=', 'ai_settings.user_id')
            ->whereNull('users.deleted_at')
            ->where('enabled', true)
            ->exists();
    }

    public function setEnabled(string $userId, bool $enabled): void
    {
        $now = $this->clock->now();

        DB::table('ai_settings')->upsert(
            [['user_id' => $userId, 'enabled' => $enabled, 'created_at' => $now, 'updated_at' => $now]],
            ['user_id'],
            ['enabled', 'updated_at'],
        );
    }
}
