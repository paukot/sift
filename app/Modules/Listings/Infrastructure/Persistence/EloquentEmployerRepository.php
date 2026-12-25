<?php

namespace App\Modules\Listings\Infrastructure\Persistence;

use App\Modules\Listings\Application\Contracts\EmployerRepository;
use App\Modules\Listings\Application\Data\EmployerRef;
use App\Modules\Listings\Domain\EmployerLegalForm;
use App\Modules\Listings\Infrastructure\Models\Employer;
use App\Modules\Listings\Infrastructure\Models\EmployerAlias;
use App\Shared\Clock\Clock;
use Illuminate\Support\Str;

final readonly class EloquentEmployerRepository implements EmployerRepository
{
    public function __construct(private Clock $clock, private EmployerLegalForm $legalForm) {}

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
            'match_name' => $this->legalForm->matchName($normalizedName),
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

    public function aliasesForEmployers(array $employerIds): array
    {
        if ($employerIds === []) {
            return [];
        }

        $rows = EmployerAlias::query()
            ->select(['employer_id', 'normalized_alias'])
            ->whereIn('employer_id', $employerIds)
            ->orderBy('normalized_alias')
            ->get();

        $aliases = [];

        foreach ($rows as $row) {
            $employerId = (string) $row->employer_id;
            $alias = (string) $row->normalized_alias;

            if ($alias !== '') {
                $aliases[$employerId][$alias] = true;
            }
        }

        $result = [];

        foreach ($aliases as $employerId => $set) {
            $list = array_keys($set);
            sort($list);
            $result[$employerId] = $list;
        }

        return $result;
    }

    public function find(string $employerId): ?EmployerRef
    {
        return $this->ref(Employer::query()->find($employerId));
    }

    public function findByNormalizedName(string $normalizedName): ?EmployerRef
    {
        return $this->ref(Employer::query()->where('normalized_name', $normalizedName)->first());
    }

    public function suggestNames(string $term, int $limit): array
    {
        $escaped = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $term);

        return array_values(Employer::query()
            ->whereRaw("normalized_name LIKE ? ESCAPE '!'", ['%'.$escaped.'%'])
            ->orderByRaw("normalized_name LIKE ? ESCAPE '!' DESC", [$escaped.'%'])
            ->orderBy('normalized_name')
            ->limit($limit)
            ->pluck('canonical_name')
            ->map(static fn (mixed $name): string => (string) $name)
            ->all());
    }

    private function ref(?Employer $employer): ?EmployerRef
    {
        return $employer === null ? null : new EmployerRef($employer->id, $employer->canonical_name, $employer->normalized_name, $employer->match_name);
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
