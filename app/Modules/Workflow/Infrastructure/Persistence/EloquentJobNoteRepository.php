<?php

namespace App\Modules\Workflow\Infrastructure\Persistence;

use App\Modules\Workflow\Application\Contracts\JobNoteRepository;
use App\Modules\Workflow\Application\Data\JobNote;
use App\Modules\Workflow\Domain\NoteText;
use App\Modules\Workflow\Infrastructure\Models\UserJobNoteRecord;
use Carbon\CarbonImmutable;
use DateTimeImmutable;

final class EloquentJobNoteRepository implements JobNoteRepository
{
    public function add(string $userId, string $clusterId, NoteText $text, DateTimeImmutable $at): JobNote
    {
        $record = new UserJobNoteRecord([
            'user_id' => $userId,
            'cluster_id' => $clusterId,
            'body' => $text->value,
        ]);
        $record->created_at = CarbonImmutable::instance($at);
        $record->updated_at = CarbonImmutable::instance($at);
        $record->save();

        return $this->note($record);
    }

    public function remove(string $userId, string $noteId): bool
    {
        return UserJobNoteRecord::query()->where('user_id', $userId)->whereKey($noteId)->delete() > 0;
    }

    public function ofCluster(string $userId, string $clusterId): array
    {
        return array_values(UserJobNoteRecord::query()
            ->where('user_id', $userId)
            ->where('cluster_id', $clusterId)
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get()
            ->map(fn (UserJobNoteRecord $record): JobNote => $this->note($record))
            ->all());
    }

    public function latestByCluster(string $userId, array $clusterIds): array
    {
        $latest = [];

        foreach (UserJobNoteRecord::query()
            ->where('user_id', $userId)
            ->whereIn('cluster_id', $clusterIds)
            ->orderBy('created_at')
            ->orderBy('id')
            ->get(['cluster_id', 'body']) as $record) {
            $latest[$record->cluster_id] = $record->body;
        }

        return $latest;
    }

    public function allOfUser(string $userId): array
    {
        return array_values(UserJobNoteRecord::query()
            ->where('user_id', $userId)
            ->orderBy('created_at')
            ->orderBy('id')
            ->get()
            ->map(fn (UserJobNoteRecord $record): JobNote => $this->note($record))
            ->all());
    }

    public function moveCluster(string $userId, string $fromClusterId, string $toClusterId): void
    {
        UserJobNoteRecord::query()
            ->where('user_id', $userId)
            ->where('cluster_id', $fromClusterId)
            ->update(['cluster_id' => $toClusterId]);
    }

    private function note(UserJobNoteRecord $record): JobNote
    {
        return new JobNote($record->id, $record->cluster_id, $record->body, $record->created_at);
    }
}
