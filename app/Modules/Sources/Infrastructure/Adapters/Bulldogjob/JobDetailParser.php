<?php

namespace App\Modules\Sources\Infrastructure\Adapters\Bulldogjob;

use App\Modules\Sources\Domain\Failure\ParseChanged;
use App\Modules\Sources\Domain\ListingUnavailable;
use App\Modules\Sources\Infrastructure\Parsing\DescriptionText;

/**
 * Reads one public Bulldogjob offer page (`/companies/jobs/{id}-{slug}`) from
 * the `Job:*` entry of `__NEXT_DATA__` `props.pageProps.__APOLLO_STATE__`.
 *
 * Returns what the list entry lacks or truncates: every work mode
 * (`workModes`, such as on-site, hybrid and full-remote), every city
 * (`locations`; the Polish name in Poland, the English one abroad), the contract flags, one salary per contract type
 * (`b2bSalary`, `employmentSalary`, `otherSalary`; only when shown), the
 * experience level, the technologies,
 * the dates and the description (`details`, `requirements`, `offer` HTML; the
 * JSON-LD `description` in `metaData` is the fallback). A page whose job is
 * no longer published is unavailable.
 */
final readonly class JobDetailParser
{
    private const SOURCE_CODE = 'bulldogjob';

    public function __construct(private NextDataExtractor $nextData) {}

    /**
     * @return array<string, mixed>
     *
     * @throws ParseChanged
     * @throws ListingUnavailable
     */
    public function parse(string $html): array
    {
        $pageProps = $this->nextData->extractPageProps($html);
        $job = $this->job($pageProps);
        $state = $this->text($job['state'] ?? null);

        if ($state !== null && $state !== 'published') {
            throw new ListingUnavailable(410, self::SOURCE_CODE);
        }

        return array_filter([
            'position' => $this->text($job['position'] ?? null),
            'experience_level' => $this->text($job['experienceLevel'] ?? null),
            'work_modes' => $this->strings($job['workModes'] ?? null),
            'cities' => $this->cities($job['locations'] ?? null),
            'contract_b2b' => is_bool($job['contractB2b'] ?? null) ? $job['contractB2b'] : null,
            'contract_employment' => is_bool($job['contractEmployment'] ?? null) ? $job['contractEmployment'] : null,
            'contract_other' => is_bool($job['contractOther'] ?? null) ? $job['contractOther'] : null,
            'remote' => is_bool($job['remote'] ?? null) ? $job['remote'] : null,
            'salaries' => ($job['showSalary'] ?? false) === true ? $this->salaries($job) : [],
            'technology_tags' => $this->strings($job['technologyTags'] ?? null),
            'main_technology' => $this->text($job['mainTechnology'] ?? null),
            'published_at' => $this->text($job['publishedAt'] ?? null),
            'expires_at' => $this->text($job['endsAt'] ?? null),
            'description' => $this->description($job) ?? $this->jsonLdDescription($pageProps),
        ], static fn (mixed $value): bool => $value !== null && $value !== []);
    }

    /**
     * @param  array<string, mixed>  $pageProps
     * @return array<string, mixed>
     *
     * @throws ParseChanged
     */
    private function job(array $pageProps): array
    {
        $state = $pageProps['__APOLLO_STATE__'] ?? null;

        foreach (is_array($state) ? $state : [] as $key => $entry) {
            if (is_string($key) && str_starts_with($key, 'Job:') && is_array($entry)) {
                return $entry;
            }
        }

        throw new ParseChanged('The offer page has no Job entry in __APOLLO_STATE__.', self::SOURCE_CODE, 'missing_job');
    }

    /**
     * @return list<string>
     */
    private function cities(mixed $locations): array
    {
        $cities = [];

        foreach (is_array($locations) ? $locations : [] as $entry) {
            $location = is_array($entry) ? ($entry['location'] ?? null) : null;
            $isPoland = is_array($location) && in_array($location['countryEn'] ?? null, ['Poland', null], true);
            $city = ! is_array($location) ? null : ($isPoland
                ? ($this->text($location['cityPl'] ?? null) ?? $this->text($location['cityEn'] ?? null))
                : ($this->text($location['cityEn'] ?? null) ?? $this->text($location['cityPl'] ?? null)));

            if ($city !== null && ! in_array($city, $cities, true)) {
                $cities[] = $city;
            }
        }

        return $cities;
    }

    /**
     * @param  array<string, mixed>  $job
     * @return list<array{contract: string, money: string, currency: string, timeframe: ?string}>
     */
    private function salaries(array $job): array
    {
        $salaries = [];

        foreach (['b2bSalary' => 'B2B', 'employmentSalary' => 'Employment', 'otherSalary' => 'Other'] as $field => $contract) {
            $salary = $job[$field] ?? null;

            if (! is_array($salary) || ($salary['hidden'] ?? false) === true) {
                continue;
            }

            $money = $this->text($salary['money'] ?? null);
            $currency = $this->text($salary['currency'] ?? null);

            if ($money !== null && $currency !== null) {
                $salaries[] = ['contract' => $contract, 'money' => $money, 'currency' => $currency, 'timeframe' => $this->text($salary['timeframe'] ?? null)];
            }
        }

        return $salaries;
    }

    /**
     * @param  array<string, mixed>  $job
     */
    private function description(array $job): ?string
    {
        $parts = [];

        foreach (['details', 'requirements', 'offer'] as $field) {
            $text = DescriptionText::fromHtml(is_string($job[$field] ?? null) ? $job[$field] : null);

            if ($text !== null) {
                $parts[] = $text;
            }
        }

        return $parts === [] ? null : implode("\n\n", $parts);
    }

    /**
     * @param  array<string, mixed>  $pageProps
     */
    private function jsonLdDescription(array $pageProps): ?string
    {
        $raw = $pageProps['metaData']['jsonLd'] ?? null;
        $decoded = is_string($raw) ? json_decode($raw, true) : $raw;
        $description = is_array($decoded) ? ($decoded['description'] ?? null) : null;

        return DescriptionText::fromHtml(is_string($description) ? $description : null);
    }

    /**
     * @return list<string>
     */
    private function strings(mixed $value): array
    {
        $strings = [];

        foreach (is_array($value) ? $value : [] as $item) {
            $text = $this->text($item);

            if ($text !== null && ! in_array($text, $strings, true)) {
                $strings[] = $text;
            }
        }

        return $strings;
    }

    private function text(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $clean = trim((string) preg_replace('/\s+/u', ' ', $value));

        return $clean === '' ? null : $clean;
    }
}
