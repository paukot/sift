<?php

namespace App\Modules\Workflow\Infrastructure\Models;

use Carbon\CarbonImmutable;
use Database\Factories\EmployerBlockRecordFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * A company one user has blocked.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $user_id
 * @property string|null $employer_id
 * @property string $normalized_name
 * @property string $match_name the normalized name without its legal form
 * @property string $display_name
 * @property string|null $reason
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
#[Fillable(['tenant_id', 'user_id', 'employer_id', 'normalized_name', 'match_name', 'display_name', 'reason'])]
#[UseFactory(EmployerBlockRecordFactory::class)]
class EmployerBlockRecord extends Model
{
    /** @use HasFactory<EmployerBlockRecordFactory> */
    use HasFactory, HasUuids;

    protected $table = 'employer_blocks';

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }
}
