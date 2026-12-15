<?php

namespace App\Modules\Sources\Infrastructure\Adapters\Bulldogjob;

/**
 * One job entry extracted from Bulldogjob `props.pageProps.jobs`.
 */
final readonly class ParsedJobRow
{
    /**
     * @param  list<string>  $technologyTags
     */
    public function __construct(
        public string $externalId,
        public string $fullId,
        public string $position,
        public string $companyName,
        public string $city,
        public bool $remote,
        public bool|int|null $remotePossible,
        public ?string $experienceLevel,
        public ?string $employmentType,
        public bool $contractB2b,
        public bool $contractEmployment,
        public bool $contractOther,
        public bool $showSalary,
        public bool $hiddenBrackets,
        public bool $salaryHidden,
        public ?string $salaryMoney,
        public ?string $salaryCurrency,
        public array $technologyTags,
        public bool $listTruncated = false,
        public ?string $skillSlug = null,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toHints(): array
    {
        return [
            'full_id' => $this->fullId,
            'position' => $this->position,
            'company_name' => $this->companyName,
            'city' => $this->city,
            'remote' => $this->remote,
            'remote_possible' => $this->remotePossible,
            'experience_level' => $this->experienceLevel,
            'employment_type' => $this->employmentType,
            'contract_b2b' => $this->contractB2b,
            'contract_employment' => $this->contractEmployment,
            'contract_other' => $this->contractOther,
            'show_salary' => $this->showSalary,
            'hidden_brackets' => $this->hiddenBrackets,
            'salary_hidden' => $this->salaryHidden,
            'salary_money' => $this->salaryMoney,
            'salary_currency' => $this->salaryCurrency,
            'technology_tags' => $this->technologyTags,
            'list_truncated' => $this->listTruncated,
            'skill_slug' => $this->skillSlug,
        ];
    }

    /**
     * @param  array<string, mixed>  $hints
     */
    public static function fromHints(string $externalId, array $hints): self
    {
        $rawRemotePossible = $hints['remote_possible'] ?? null;
        $remotePossible = (is_bool($rawRemotePossible) || is_int($rawRemotePossible)) ? $rawRemotePossible : null;

        $rawTags = $hints['technology_tags'] ?? [];
        $tags = is_array($rawTags) ? array_values(array_filter($rawTags, is_string(...))) : [];

        return new self(
            externalId: $externalId,
            fullId: is_string($hints['full_id'] ?? null) ? $hints['full_id'] : '',
            position: is_string($hints['position'] ?? null) ? $hints['position'] : '',
            companyName: is_string($hints['company_name'] ?? null) ? $hints['company_name'] : '',
            city: is_string($hints['city'] ?? null) ? $hints['city'] : '',
            remote: (bool) ($hints['remote'] ?? false),
            remotePossible: $remotePossible,
            experienceLevel: is_string($hints['experience_level'] ?? null) ? $hints['experience_level'] : null,
            employmentType: is_string($hints['employment_type'] ?? null) ? $hints['employment_type'] : null,
            contractB2b: (bool) ($hints['contract_b2b'] ?? false),
            contractEmployment: (bool) ($hints['contract_employment'] ?? false),
            contractOther: (bool) ($hints['contract_other'] ?? false),
            showSalary: (bool) ($hints['show_salary'] ?? false),
            hiddenBrackets: (bool) ($hints['hidden_brackets'] ?? false),
            salaryHidden: (bool) ($hints['salary_hidden'] ?? false),
            salaryMoney: is_string($hints['salary_money'] ?? null) ? $hints['salary_money'] : null,
            salaryCurrency: is_string($hints['salary_currency'] ?? null) ? $hints['salary_currency'] : null,
            technologyTags: $tags,
            listTruncated: (bool) ($hints['list_truncated'] ?? false),
            skillSlug: is_string($hints['skill_slug'] ?? null) ? $hints['skill_slug'] : null,
        );
    }
}
