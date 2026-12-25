<?php

namespace App\Modules\Workflow\Infrastructure\Persistence;

use App\Modules\Workflow\Application\Contracts\BlockedEmployers;
use App\Modules\Workflow\Application\Data\BlockedEmployer;
use App\Modules\Workflow\Infrastructure\Models\EmployerBlockRecord;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class EloquentBlockedEmployers implements BlockedEmployers
{
    public function blockIdsByEmployerId(string $userId): array
    {
        $blockIds = [];

        foreach (DB::table('employer_blocks')
            ->join('employers', 'employers.match_name', '=', 'employer_blocks.match_name')
            ->where('employer_blocks.user_id', $userId)
            ->get(['employers.id as employer_id', 'employer_blocks.id as block_id']) as $row) {
            $blockIds[(string) $row->employer_id] = (string) $row->block_id;
        }

        return $blockIds;
    }

    public function ofUser(string $userId): array
    {
        return array_values(EmployerBlockRecord::query()
            ->where('user_id', $userId)
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get()
            ->map($this->data(...))
            ->all());
    }

    public function block(
        string $tenantId,
        string $userId,
        ?string $employerId,
        string $normalizedName,
        string $matchName,
        string $displayName,
        ?string $reason,
        DateTimeImmutable $at,
    ): BlockedEmployer {
        $existing = EmployerBlockRecord::query()->where('user_id', $userId)->where('match_name', $matchName)->oldest()->first();

        if ($existing !== null) {
            return $this->withReason($existing, $reason);
        }

        $time = $at->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s.uP');

        DB::table('employer_blocks')->insertOrIgnore([
            'id' => (string) Str::uuid7(),
            'tenant_id' => $tenantId,
            'user_id' => $userId,
            'employer_id' => $employerId,
            'normalized_name' => $normalizedName,
            'match_name' => $matchName,
            'display_name' => $displayName,
            'reason' => $reason,
            'created_at' => $time,
            'updated_at' => $time,
        ]);

        return $this->withReason(
            EmployerBlockRecord::query()->where('user_id', $userId)->where('normalized_name', $normalizedName)->firstOrFail(),
            $reason,
        );
    }

    public function unblock(string $userId, string $blockId): ?string
    {
        $record = EmployerBlockRecord::query()->where('user_id', $userId)->whereKey($blockId)->first();

        if ($record === null) {
            return null;
        }

        EmployerBlockRecord::query()->where('user_id', $userId)->where('match_name', $record->match_name)->delete();

        return $record->display_name;
    }

    private function withReason(EmployerBlockRecord $record, ?string $reason): BlockedEmployer
    {
        if ($reason !== null && $record->reason !== $reason) {
            $record->update(['reason' => $reason]);
        }

        return $this->data($record);
    }

    private function data(EmployerBlockRecord $record): BlockedEmployer
    {
        return new BlockedEmployer(
            id: $record->id,
            employerId: $record->employer_id,
            displayName: $record->display_name,
            reason: $record->reason,
            blockedAt: $record->created_at->toDateTimeImmutable(),
        );
    }
}
