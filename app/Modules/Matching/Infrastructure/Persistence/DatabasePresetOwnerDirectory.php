<?php

namespace App\Modules\Matching\Infrastructure\Persistence;

use App\Modules\Matching\Application\Contracts\PresetOwnerDirectory;
use App\Modules\Matching\Application\Data\PresetOwner;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final class DatabasePresetOwnerDirectory implements PresetOwnerDirectory
{
    public function byEmail(string $email): ?PresetOwner
    {
        return $this->owner(DB::table('users')->where('email', $email));
    }

    public function byUserId(string $userId): ?PresetOwner
    {
        return $this->owner(DB::table('users')->where('id', $userId));
    }

    private function owner(Builder $query): ?PresetOwner
    {
        $row = $query->whereNull('deleted_at')->first(['id', 'tenant_id']);

        return $row === null ? null : new PresetOwner((string) $row->id, (string) $row->tenant_id);
    }
}
