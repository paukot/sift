<?php

namespace App\Modules\Sources\Infrastructure\Adapters\Bulldogjob;

use App\Modules\Sources\Domain\Failure\ParseChanged;

/**
 * Parses `props.pageProps.jobs` from Bulldogjob `__NEXT_DATA__` into structured
 * `ParsedJobRow` items while validating shape changes cleanly.
 */
final class JobListParser
{
    private const SOURCE_CODE = 'bulldogjob';

    /**
     * @param  array<string, mixed>  $pageProps
     *
     * @throws ParseChanged
     */
    public function parse(array $pageProps, ?string $skillSlug = null): ParsedJobList
    {
        if (! array_key_exists('jobs', $pageProps) || ! is_array($pageProps['jobs']) || ! array_is_list($pageProps['jobs'])) {
            throw new ParseChanged(
                'The Bulldogjob pageProps.jobs array is missing or malformed.',
                self::SOURCE_CODE,
                'missing_jobs_list',
            );
        }

        $slugState = is_array($pageProps['slugState'] ?? null) ? $pageProps['slugState'] : [];
        $perPage = is_int($slugState['perPage'] ?? null) && $slugState['perPage'] > 0 ? $slugState['perPage'] : 50;
        $totalCount = is_int($pageProps['totalCount'] ?? null) && $pageProps['totalCount'] >= 0
            ? $pageProps['totalCount']
            : count($pageProps['jobs']);

        $truncated = $totalCount > $perPage;
        $rows = [];

        foreach ($pageProps['jobs'] as $index => $raw) {
            if (! is_array($raw)) {
                throw new ParseChanged(
                    'A Bulldogjob entry inside pageProps.jobs has an unexpected shape.',
                    self::SOURCE_CODE,
                    'invalid_job_entry',
                );
            }

            /** @var array<string, mixed> $raw */
            $rows[] = $this->mapRow($raw, $index, $truncated, $skillSlug);
        }

        return new ParsedJobList($rows, $totalCount, $perPage, $truncated);
    }

    /**
     * @param  array<string, mixed>  $raw
     */
    private function mapRow(array $raw, int $index, bool $truncated, ?string $skillSlug): ParsedJobRow
    {
        $fullId = is_string($raw['id'] ?? null) ? trim($raw['id']) : '';
        $externalId = preg_match('/^(\d+)(?:-|$)/', $fullId, $idMatches) === 1
            ? $idMatches[1]
            : 'invalid-id-'.$index;

        $company = is_array($raw['company'] ?? null) ? $raw['company'] : [];
        $companyName = is_string($company['name'] ?? null) ? trim($company['name']) : '';
        $position = is_string($raw['position'] ?? null) ? trim($raw['position']) : '';
        $city = is_string($raw['city'] ?? null) ? trim($raw['city']) : '';

        $environment = is_array($raw['environment'] ?? null) ? $raw['environment'] : [];
        $rawRemotePossible = $environment['remotePossible'] ?? null;
        $remotePossible = (is_bool($rawRemotePossible) || is_int($rawRemotePossible)) ? $rawRemotePossible : null;

        $salary = is_array($raw['denominatedSalaryLong'] ?? null) ? $raw['denominatedSalaryLong'] : [];
        $salaryMoney = is_string($salary['money'] ?? null) ? trim($salary['money']) : null;
        $salaryCurrency = is_string($salary['currency'] ?? null) ? trim($salary['currency']) : null;

        $rawTags = is_array($raw['technologyTags'] ?? null) ? $raw['technologyTags'] : [];
        $technologyTags = [];

        foreach ($rawTags as $tag) {
            if (is_string($tag) && trim($tag) !== '') {
                $technologyTags[] = trim($tag);
            }
        }

        return new ParsedJobRow(
            externalId: $externalId,
            fullId: $fullId,
            position: $position,
            companyName: $companyName,
            city: $city,
            remote: (bool) ($raw['remote'] ?? false),
            remotePossible: $remotePossible,
            experienceLevel: is_string($raw['experienceLevel'] ?? null) && trim($raw['experienceLevel']) !== '' ? trim($raw['experienceLevel']) : null,
            employmentType: is_string($raw['employmentType'] ?? null) && trim($raw['employmentType']) !== '' ? trim($raw['employmentType']) : null,
            contractB2b: (bool) ($raw['contractB2b'] ?? false),
            contractEmployment: (bool) ($raw['contractEmployment'] ?? false),
            contractOther: (bool) ($raw['contractOther'] ?? false),
            showSalary: (bool) ($raw['showSalary'] ?? false),
            hiddenBrackets: (bool) ($raw['hiddenBrackets'] ?? false),
            salaryHidden: (bool) ($salary['hidden'] ?? false),
            salaryMoney: $salaryMoney === '' ? null : $salaryMoney,
            salaryCurrency: $salaryCurrency === '' ? null : $salaryCurrency,
            technologyTags: $technologyTags,
            listTruncated: $truncated,
            skillSlug: $skillSlug,
        );
    }
}
