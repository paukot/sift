<?php

namespace App\Modules\Workflow\Infrastructure\Persistence;

use App\Modules\Workflow\Application\Contracts\KeptAdRepository;
use App\Modules\Workflow\Application\Data\KeptAd;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use stdClass;

final class DatabaseKeptAdRepository implements KeptAdRepository
{
    public function find(string $userId, string $clusterId): ?KeptAd
    {
        $row = DB::table('user_kept_ads')->where('user_id', $userId)->where('cluster_id', $clusterId)->first();

        return $row === null ? null : $this->ad($row);
    }

    public function allOfUser(string $userId): array
    {
        return array_values(DB::table('user_kept_ads')->where('user_id', $userId)->orderBy('kept_at')->orderBy('id')->get()->map($this->ad(...))->all());
    }

    public function put(KeptAd $ad): void
    {
        $columns = [
            'source_name' => $ad->sourceName,
            'url' => $ad->url,
            'title' => $ad->title,
            'company' => $ad->company,
            'work_mode' => $ad->workMode,
            'locations' => json_encode($ad->locations, JSON_THROW_ON_ERROR),
            'salaries' => json_encode($ad->salaries, JSON_THROW_ON_ERROR),
            'skills' => json_encode($ad->skills, JSON_THROW_ON_ERROR),
            'description' => $ad->description,
            'kept_at' => $ad->keptAt->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s.uP'),
        ];

        DB::table('user_kept_ads')->upsert(
            ['id' => (string) Str::uuid7(), 'user_id' => $ad->userId, 'cluster_id' => $ad->clusterId, ...$columns],
            ['user_id', 'cluster_id'],
            array_keys($columns),
        );
    }

    public function moveCluster(string $userId, string $fromClusterId, string $toClusterId): void
    {
        if (DB::table('user_kept_ads')->where('user_id', $userId)->where('cluster_id', $toClusterId)->exists()) {
            return;
        }

        DB::table('user_kept_ads')->where('user_id', $userId)->where('cluster_id', $fromClusterId)->update(['cluster_id' => $toClusterId]);
    }

    public function applicationsWithout(): array
    {
        return array_values(DB::table('user_job_states')
            ->leftJoin('user_kept_ads', static function ($join): void {
                $join->on('user_kept_ads.user_id', '=', 'user_job_states.user_id')->on('user_kept_ads.cluster_id', '=', 'user_job_states.cluster_id');
            })
            ->whereNotNull('user_job_states.applied_at')
            ->whereNull('user_kept_ads.id')
            ->orderBy('user_job_states.id')
            ->get(['user_job_states.user_id', 'user_job_states.cluster_id', 'user_job_states.applied_listing_id'])
            ->map(static fn (stdClass $row): array => [
                'userId' => (string) $row->user_id,
                'clusterId' => (string) $row->cluster_id,
                'listingId' => $row->applied_listing_id === null ? null : (string) $row->applied_listing_id,
            ])
            ->all());
    }

    private function ad(stdClass $row): KeptAd
    {
        return new KeptAd(
            userId: (string) $row->user_id,
            clusterId: (string) $row->cluster_id,
            sourceName: (string) $row->source_name,
            url: $row->url,
            title: (string) $row->title,
            company: $row->company,
            workMode: $row->work_mode,
            locations: json_decode($row->locations, true, flags: JSON_THROW_ON_ERROR),
            salaries: json_decode($row->salaries, true, flags: JSON_THROW_ON_ERROR),
            skills: json_decode($row->skills, true, flags: JSON_THROW_ON_ERROR),
            description: $row->description,
            keptAt: new DateTimeImmutable($row->kept_at),
        );
    }
}
