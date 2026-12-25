<?php

namespace App\Modules\Workflow\Infrastructure\Persistence;

use App\Modules\Workflow\Application\Contracts\SavedAnswerRepository;
use App\Modules\Workflow\Application\Data\SavedAnswer;
use DateTimeImmutable;
use Illuminate\Support\Facades\DB;
use stdClass;

final class DatabaseSavedAnswerRepository implements SavedAnswerRepository
{
    public function find(string $userId, string $id): ?SavedAnswer
    {
        $row = DB::table('user_saved_answers')->where('user_id', $userId)->where('id', $id)->first();

        return $row === null ? null : $this->answer($row);
    }

    public function allOfUser(string $userId): array
    {
        return array_values(DB::table('user_saved_answers')->where('user_id', $userId)->orderByRaw('lower(label)')->orderBy('id')->get()->map($this->answer(...))->all());
    }

    public function save(SavedAnswer $answer): void
    {
        $time = $answer->createdAt->format('Y-m-d H:i:s.uP');

        DB::table('user_saved_answers')->upsert([
            'id' => $answer->id,
            'user_id' => $answer->userId,
            'label' => $answer->label,
            'body' => $answer->body,
            'created_at' => $time,
            'updated_at' => $time,
        ], ['id'], ['label', 'body', 'updated_at']);
    }

    public function delete(string $userId, string $id): void
    {
        DB::table('user_saved_answers')->where('user_id', $userId)->where('id', $id)->delete();
    }

    private function answer(stdClass $row): SavedAnswer
    {
        return new SavedAnswer((string) $row->id, (string) $row->user_id, (string) $row->label, (string) $row->body, new DateTimeImmutable($row->created_at));
    }
}
