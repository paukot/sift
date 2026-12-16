<?php

namespace App\Modules\Workflow\Infrastructure\Persistence;

use App\Modules\Workflow\Application\Contracts\JobTagRepository;
use App\Modules\Workflow\Application\Data\JobTag;
use App\Modules\Workflow\Domain\TagName;
use App\Modules\Workflow\Infrastructure\Models\TagRecord;
use App\Modules\Workflow\Infrastructure\Models\UserJobTagRecord;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use LogicException;

final class EloquentJobTagRepository implements JobTagRepository
{
    public function attach(string $userId, string $clusterId, TagName $name, DateTimeImmutable $at): JobTag
    {
        $time = $at->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s.uP');

        DB::table('tags')->insertOrIgnore([
            'id' => (string) Str::uuid7(),
            'user_id' => $userId,
            'name' => $name->display,
            'name_key' => $name->key,
            'created_at' => $time,
            'updated_at' => $time,
        ]);

        $tag = TagRecord::query()->where('user_id', $userId)->where('name_key', $name->key)->first()
            ?? throw new LogicException("The tag {$name->display} could not be created.");

        DB::table('user_job_tags')->insertOrIgnore([
            'id' => (string) Str::uuid7(),
            'user_id' => $userId,
            'cluster_id' => $clusterId,
            'tag_id' => $tag->id,
            'created_at' => $time,
        ]);

        return new JobTag($tag->id, $tag->name);
    }

    public function detach(string $userId, string $clusterId, string $tagId): bool
    {
        return UserJobTagRecord::query()
            ->where('user_id', $userId)
            ->where('cluster_id', $clusterId)
            ->where('tag_id', $tagId)
            ->delete() > 0;
    }

    public function ofCluster(string $userId, string $clusterId): array
    {
        $tags = TagRecord::query()
            ->where('tags.user_id', $userId)
            ->join('user_job_tags', 'user_job_tags.tag_id', '=', 'tags.id')
            ->where('user_job_tags.cluster_id', $clusterId)
            ->where('user_job_tags.user_id', $userId)
            ->orderBy('tags.name_key')
            ->get(['tags.id', 'tags.name']);

        return array_values($tags->map(static fn (TagRecord $tag): JobTag => new JobTag($tag->id, $tag->name))->all());
    }

    public function namesOfUser(string $userId): array
    {
        return array_values(TagRecord::query()
            ->where('user_id', $userId)
            ->orderBy('name_key')
            ->pluck('name')
            ->map(static fn (mixed $name): string => (string) $name)
            ->all());
    }

    public function assignmentsOfUser(string $userId): array
    {
        $rows = DB::table('user_job_tags')
            ->join('tags', 'tags.id', '=', 'user_job_tags.tag_id')
            ->where('user_job_tags.user_id', $userId)
            ->where('tags.user_id', $userId)
            ->orderBy('user_job_tags.cluster_id')
            ->orderBy('tags.name_key')
            ->get(['user_job_tags.cluster_id', 'tags.name']);

        return array_values($rows->map(static fn (object $row): array => [
            'clusterId' => (string) $row->cluster_id,
            'name' => (string) $row->name,
        ])->all());
    }

    public function moveCluster(string $userId, string $fromClusterId, string $toClusterId): void
    {
        $existingTagIds = UserJobTagRecord::query()
            ->where('user_id', $userId)
            ->where('cluster_id', $toClusterId)
            ->pluck('tag_id')
            ->all();

        $existingSet = [];

        foreach ($existingTagIds as $tagId) {
            $existingSet[(string) $tagId] = true;
        }

        $moving = UserJobTagRecord::query()
            ->where('user_id', $userId)
            ->where('cluster_id', $fromClusterId)
            ->get();

        foreach ($moving as $record) {
            if (isset($existingSet[$record->tag_id])) {
                $record->delete();
            } else {
                $record->update(['cluster_id' => $toClusterId]);
            }
        }
    }
}
