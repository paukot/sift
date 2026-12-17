<?php

namespace App\Modules\Sources\Infrastructure\Adapters\NoFluffJobs;

use App\Modules\Sources\Domain\Failure\ParseChanged;
use App\Modules\Sources\Infrastructure\Parsing\DescriptionText;
use JsonException;

/**
 * Reads one public No Fluff Jobs offer page (`/pl/job/{slug}`) from the
 * Angular transfer state (`<script id="serverApp-state">`, entry
 * `/posting/{slug}?...`).
 *
 * Returns the offer in the shape of the card hints (ParsedCard keys), plus
 * what only the offer page has: every seniority level (`basics.seniority`),
 * one salary per contract type (`essentials.originalSalary.types`), the
 * offer's cities (`location.places`; province-only entries are skipped), the
 * work modes derived from the places and remote days, the required and nice
 * to have technologies, the dates and the description (requirements, daily
 * tasks, then the company and project text).
 */
final class PostingDetailParser
{
    private const SOURCE_CODE = 'no_fluff_jobs';

    private const MAX_JSON_BYTES = 8 * 1024 * 1024;

    private const MAX_JSON_DEPTH = 128;

    private const CONTRACT_LABELS = [
        'b2b' => 'B2B',
        'permanent' => 'Permanent',
        'zlecenie' => 'Umowa zlecenie',
        'uod' => 'Umowa o dzieło',
        'intern' => 'Internship',
    ];

    private const PERIODS = [
        'hour' => 'hour',
        'day' => 'day',
        'month' => 'month',
        'year' => 'year',
    ];

    /**
     * @return array<string, mixed>
     *
     * @throws ParseChanged
     */
    public function parse(string $html): array
    {
        $posting = $this->posting($this->transferState($html));
        $basics = is_array($posting['basics'] ?? null) ? $posting['basics'] : [];
        $location = is_array($posting['location'] ?? null) ? $posting['location'] : [];
        $salary = is_array($posting['essentials']['originalSalary'] ?? null) ? $posting['essentials']['originalSalary'] : [];
        [$cities, $hasRemotePlace] = $this->places($location['places'] ?? null);
        $salaries = $this->salaries($salary);

        return array_filter([
            'title' => $this->text($posting['title'] ?? null),
            'company' => $this->text($posting['company']['name'] ?? null),
            'category' => $this->text($basics['category'] ?? null),
            'seniority_labels' => $this->strings($basics['seniority'] ?? null),
            'contract_labels' => array_values(array_unique(array_map(static fn (array $offer): string => $offer['contract'], $salaries)))
                ?: $this->contractsWithoutSalary($salary),
            'salaries' => $salaries,
            'location_texts' => $cities,
            'work_mode_labels' => $this->workModes($location, $cities, $hasRemotePlace),
            'technologies' => [...$this->values($posting['requirements']['musts'] ?? null), ...$this->values($posting['requirements']['nices'] ?? null)],
            'published_at' => $this->postedAt($posting['posted'] ?? null),
            'expires_at' => $this->text($posting['expiresAt'] ?? null),
            'description' => $this->description($posting),
        ], static fn (mixed $value): bool => $value !== null && $value !== []);
    }

    /**
     * @return array<string, mixed>
     *
     * @throws ParseChanged
     */
    private function transferState(string $html): array
    {
        $marker = strpos($html, 'id="serverApp-state"');
        $start = $marker === false ? false : strpos($html, '>', $marker);
        $end = $start === false ? false : strpos($html, '</script>', $start);

        if ($start === false || $end === false) {
            throw new ParseChanged('The offer page has no serverApp-state transfer script.', self::SOURCE_CODE, 'missing_transfer_state');
        }

        $json = trim(substr($html, $start + 1, $end - $start - 1));

        if (strlen($json) > self::MAX_JSON_BYTES) {
            throw new ParseChanged('The transfer state exceeds the parser size bound.', self::SOURCE_CODE, 'transfer_state_too_large');
        }

        try {
            $decoded = json_decode($json, true, self::MAX_JSON_DEPTH, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new ParseChanged('The transfer state is not valid JSON.', self::SOURCE_CODE, 'invalid_transfer_state', $exception);
        }

        if (! is_array($decoded)) {
            throw new ParseChanged('The transfer state is not an object.', self::SOURCE_CODE, 'invalid_transfer_state');
        }

        return $decoded;
    }

    /**
     * @param  array<string, mixed>  $state
     * @return array<string, mixed>
     *
     * @throws ParseChanged
     */
    private function posting(array $state): array
    {
        foreach ($state as $key => $entry) {
            if (! is_string($key) || ! str_starts_with($key, '/posting/') || ! is_array($entry)) {
                continue;
            }

            $posting = is_array($entry['body'] ?? null) ? $entry['body'] : $entry;

            if (isset($posting['title']) || isset($posting['requirements']) || isset($posting['details'])) {
                return $posting;
            }
        }

        throw new ParseChanged('The transfer state has no /posting/ entry.', self::SOURCE_CODE, 'missing_posting');
    }

    /**
     * @return array{0: list<string>, 1: bool}
     */
    private function places(mixed $places): array
    {
        $cities = [];
        $hasRemote = false;

        foreach (is_array($places) ? $places : [] as $place) {
            if (! is_array($place) || ($place['provinceOnly'] ?? false) === true) {
                continue;
            }

            $city = $this->text($place['city'] ?? null);

            if ($city === null) {
                continue;
            }

            if (mb_strtolower($city) === 'remote') {
                $hasRemote = true;

                continue;
            }

            if (! in_array($city, $cities, true)) {
                $cities[] = $city;
            }
        }

        return [$cities, $hasRemote];
    }

    /**
     * Remote when the offer lists the remote place or five remote days,
     * hybrid for one to four remote days (or a hybrid note), on-site when it
     * names an office with no remote days.
     *
     * @param  array<string, mixed>  $location
     * @param  list<string>  $cities
     * @return list<string>
     */
    private function workModes(array $location, array $cities, bool $hasRemotePlace): array
    {
        $remoteDays = is_int($location['remote'] ?? null) ? $location['remote'] : null;
        $modes = [];

        if ($hasRemotePlace || ($remoteDays !== null && $remoteDays >= 5)) {
            $modes[] = 'Remote';
        }

        if (($remoteDays !== null && $remoteDays > 0 && $remoteDays < 5) || $this->text($location['hybridDesc'] ?? null) !== null) {
            $modes[] = 'Hybrid';
        }

        if ($modes === [] && $cities !== [] && $remoteDays === 0) {
            $modes[] = 'On-site';
        }

        return $modes;
    }

    /**
     * @param  array<string, mixed>  $salary
     * @return list<array{contract: string, min: int|float|null, max: int|float|null, currency: string, period: string}>
     */
    private function salaries(array $salary): array
    {
        $currency = strtoupper((string) $this->text($salary['currency'] ?? null));
        $types = is_array($salary['types'] ?? null) ? $salary['types'] : [];
        $offers = [];

        if (preg_match('/^[A-Z]{3}$/', $currency) !== 1) {
            return [];
        }

        foreach ($types as $type => $entry) {
            if (! is_string($type) || ! is_array($entry) || ! is_array($entry['range'] ?? null)) {
                continue;
            }

            $range = array_values($entry['range']);
            $min = is_int($range[0] ?? null) || is_float($range[0] ?? null) ? $range[0] : null;
            $max = is_int($range[1] ?? null) || is_float($range[1] ?? null) ? $range[1] : $min;
            $period = self::PERIODS[mb_strtolower((string) ($entry['period'] ?? ''))] ?? null;

            if (($min === null && $max === null) || $period === null) {
                continue;
            }

            $offers[] = [
                'contract' => self::CONTRACT_LABELS[$type] ?? $type,
                'min' => $min,
                'max' => $max,
                'currency' => $currency,
                'period' => $period,
            ];
        }

        return $offers;
    }

    /**
     * @param  array<string, mixed>  $salary
     * @return list<string>
     */
    private function contractsWithoutSalary(array $salary): array
    {
        $types = is_array($salary['types'] ?? null) ? array_keys($salary['types']) : [];

        return array_values(array_map(static fn (int|string $type): string => self::CONTRACT_LABELS[(string) $type] ?? (string) $type, $types));
    }

    /**
     * @param  array<string, mixed>  $posting
     */
    private function description(array $posting): ?string
    {
        $parts = [];
        $requirements = $posting['requirements']['description'] ?? null;
        $tasks = $this->strings($posting['specs']['dailyTasks'] ?? null);
        $about = $posting['details']['description'] ?? null;

        if (is_string($requirements)) {
            $parts[] = DescriptionText::fromHtml($requirements);
        }

        if ($tasks !== []) {
            $parts[] = DescriptionText::fromSections([['title' => 'Daily tasks', 'items' => $tasks]]);
        }

        if (is_string($about)) {
            $parts[] = DescriptionText::fromHtml($about);
        }

        $parts = array_values(array_filter($parts, static fn (?string $part): bool => $part !== null));

        return $parts === [] ? null : implode("\n\n", $parts);
    }

    private function postedAt(mixed $posted): ?string
    {
        if (! is_int($posted) && ! is_float($posted)) {
            return null;
        }

        return gmdate('Y-m-d\TH:i:s\Z', (int) floor($posted / 1000));
    }

    /**
     * @return list<string>
     */
    private function values(mixed $entries): array
    {
        $values = [];

        foreach (is_array($entries) ? $entries : [] as $entry) {
            $value = is_array($entry) ? $this->text($entry['value'] ?? null) : null;

            if ($value !== null && ! in_array($value, $values, true)) {
                $values[] = $value;
            }
        }

        return $values;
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
