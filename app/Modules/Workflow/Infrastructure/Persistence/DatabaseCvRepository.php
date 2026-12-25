<?php

namespace App\Modules\Workflow\Infrastructure\Persistence;

use App\Modules\Workflow\Application\Contracts\CvRepository;
use App\Modules\Workflow\Application\Data\Cv;
use App\Modules\Workflow\Application\Data\CvFile;
use App\Modules\Workflow\Application\Data\CvResult;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Support\Facades\DB;
use PDO;
use stdClass;

final class DatabaseCvRepository implements CvRepository
{
    public function find(string $userId, string $id): ?Cv
    {
        $row = DB::table('user_cvs')->where('user_id', $userId)->where('id', $id)->first();

        return $row === null ? null : $this->cv($row);
    }

    public function allOfUser(string $userId): array
    {
        return array_values(DB::table('user_cvs')->where('user_id', $userId)->orderByRaw('lower(name)')->orderBy('id')->get()->map($this->cv(...))->all());
    }

    public function save(Cv $cv, ?CvFile $file): void
    {
        DB::transaction(function () use ($cv, $file): void {
            DB::table('user_cvs')->upsert([
                'id' => $cv->id,
                'user_id' => $cv->userId,
                'name' => $cv->name,
                'note' => $cv->note,
                'file_name' => $cv->fileName,
                'file_size' => $cv->fileSize,
                'last_used_at' => $this->time($cv->lastUsedAt),
                'retired_at' => $this->time($cv->retiredAt),
                'created_at' => $this->time($cv->createdAt),
                'updated_at' => now(),
            ], ['id'], ['name', 'note', 'file_name', 'file_size', 'last_used_at', 'retired_at', 'updated_at']);

            if ($file !== null) {
                $this->store($cv->id, $file->content);
            }
        });
    }

    public function delete(string $userId, string $id): void
    {
        DB::table('user_cvs')->where('user_id', $userId)->where('id', $id)->delete();
    }

    public function file(string $userId, string $id): ?CvFile
    {
        $row = DB::table('user_cv_files')
            ->join('user_cvs', 'user_cvs.id', '=', 'user_cv_files.cv_id')
            ->where('user_cvs.user_id', $userId)
            ->where('user_cvs.id', $id)
            ->first(['user_cvs.file_name', 'user_cv_files.content']);

        if ($row === null) {
            return null;
        }

        return new CvFile((string) $row->file_name, is_resource($row->content) ? (string) stream_get_contents($row->content) : (string) $row->content);
    }

    public function isUsed(string $userId, string $id): bool
    {
        return DB::table('user_job_states')->where('user_id', $userId)->where('cv_id', $id)->exists()
            || DB::table('user_external_applications')->where('user_id', $userId)->where('cv_id', $id)->exists();
    }

    public function markUsed(string $userId, string $id, DateTimeImmutable $at): void
    {
        DB::table('user_cvs')->where('user_id', $userId)->where('id', $id)->update(['last_used_at' => $this->time($at)]);
    }

    /**
     * A Sift application's timeline says how far it got before it ended. An
     * entered one has no timeline, so it carries had_interview.
     */
    public function results(string $userId): array
    {
        $rows = DB::select(<<<'SQL'
            with applications as (
                select s.cv_id,
                    s.status in ('interviewing', 'offer', 'rejected') or reached.reply as replied,
                    s.status in ('interviewing', 'offer') or reached.interview as interviewed
                from user_job_states s
                cross join lateral (
                    select coalesce(bool_or(e.new_status in ('interviewing', 'offer', 'rejected')), false) as reply,
                        coalesce(bool_or(e.new_status in ('interviewing', 'offer')), false) as interview
                    from user_job_state_events e
                    where e.user_id = s.user_id and e.cluster_id = s.cluster_id
                ) reached
                where s.user_id = :sift_user and s.cv_id is not null and s.applied_at is not null
                union all
                select cv_id, status in ('interviewing', 'offer', 'rejected') or had_interview, had_interview
                from user_external_applications
                where user_id = :manual_user and cv_id is not null
            )
            select c.id, c.name, count(*) as sent,
                count(*) filter (where a.replied) as replies,
                count(*) filter (where a.interviewed) as interviews
            from applications a
            join user_cvs c on c.id = a.cv_id and c.user_id = :cv_user
            group by c.id, c.name
            order by sent desc, lower(c.name), c.id
            SQL, ['sift_user' => $userId, 'manual_user' => $userId, 'cv_user' => $userId]);

        return array_values(array_map(static fn (stdClass $row): CvResult => new CvResult((string) $row->id, (string) $row->name, (int) $row->sent, (int) $row->replies, (int) $row->interviews), $rows));
    }

    /**
     * Goes past the query builder on purpose: it would bind the bytes as text,
     * and a failed query would write the whole CV to the log.
     */
    private function store(string $cvId, string $content): void
    {
        $statement = DB::connection()->getPdo()->prepare(
            'insert into user_cv_files (cv_id, content) values (?, ?) on conflict (cv_id) do update set content = excluded.content',
        );
        $statement->bindValue(1, $cvId);
        $statement->bindValue(2, $content, PDO::PARAM_LOB);
        $statement->execute();
    }

    private function cv(stdClass $row): Cv
    {
        return new Cv(
            id: (string) $row->id,
            userId: (string) $row->user_id,
            name: (string) $row->name,
            note: $row->note,
            fileName: $row->file_name,
            fileSize: $row->file_size === null ? null : (int) $row->file_size,
            lastUsedAt: $row->last_used_at === null ? null : new DateTimeImmutable($row->last_used_at),
            retiredAt: $row->retired_at === null ? null : new DateTimeImmutable($row->retired_at),
            createdAt: new DateTimeImmutable($row->created_at),
        );
    }

    private function time(?DateTimeImmutable $time): ?string
    {
        return $time?->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s.uP');
    }
}
