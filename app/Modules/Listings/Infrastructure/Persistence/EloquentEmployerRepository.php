<?php

namespace App\Modules\Listings\Infrastructure\Persistence;

use App\Modules\Listings\Application\Contracts\EmployerRepository;
use App\Modules\Listings\Infrastructure\Models\Employer;
use App\Modules\Listings\Infrastructure\Models\EmployerAlias;
use App\Shared\Clock\Clock;
use Illuminate\Support\Str;

final readonly class EloquentEmployerRepository implements EmployerRepository
{
    public function __construct(private Clock $clock) {}

    public function resolve(string $sourceId, string $displayName, string $normalizedName): string
    {
        $known = $this->aliasEmployerId($sourceId, $normalizedName);

        if ($known !== null) {
            return $known;
        }

        $now = $this->clock->now();

        Employer::query()->insertOrIgnore([
            'id' => (string) Str::uuid7(),
            'canonical_name' => $displayName,
            'normalized_name' => $normalizedName,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        /** @var string $employerId */
        $employerId = Employer::query()->where('normalized_name', $normalizedName)->value('id');

        EmployerAlias::query()->insertOrIgnore([
            'id' => (string) Str::uuid7(),
            'employer_id' => $employerId,
            'source_id' => $sourceId,
            'alias' => $displayName,
            'normalized_alias' => $normalizedName,
            'confidence' => 100,
            'verified_by_user' => false,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        return $this->aliasEmployerId($sourceId, $normalizedName) ?? $employerId;
    }

    private function aliasEmployerId(string $sourceId, string $normalizedName): ?string
    {
        /** @var string|null $employerId */
        $employerId = EmployerAlias::query()
            ->where('source_id', $sourceId)
            ->where('normalized_alias', $normalizedName)
            ->value('employer_id');

        return $employerId;
    }
}
