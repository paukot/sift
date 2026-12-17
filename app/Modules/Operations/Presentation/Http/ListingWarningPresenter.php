<?php

namespace App\Modules\Operations\Presentation\Http;

/**
 * Explains the warnings stored with a snapshot. Each is {code, field, detail}:
 * codes come from the normalizer (NormalizationWarning, with the label that
 * failed as detail), from the board adapters (no detail), from ingestion
 * (`description_missing`) and from snapshot assembly (`unmapped_term`, field
 * the term type, detail its code). Warnings sharing a code and field are shown
 * once, listing every detail. A new code needs an entry here, or readers only
 * get the generic fallback. Snapshots written before warnings carried details
 * hold plain code strings, still read here.
 */
final class ListingWarningPresenter
{
    private const UNMAPPED_TERM_PREFIX = 'unmapped_term:';

    /**
     * @var array<string, string> normalizer field => what the board's label described
     */
    private const FIELD_NAMES = [
        'role' => 'category',
        'seniority' => 'seniority',
        'work_mode' => 'work mode',
        'contract' => 'contract',
        'technology' => 'technology',
        'location' => 'location',
    ];

    private const UNKNOWN_CODE_MEANING = 'Sift has no explanation for this warning yet.';

    /**
     * @var array<string, array{string, string}> code => title and meaning
     */
    private const EXPLANATIONS = [
        'ambiguous_alias_skipped' => [
            'An ambiguous word was ignored',
            'A short word such as “go”, “r” or “rest” can be a technology or ordinary text, so Sift did not count it. Check the original ad if a skill is missing.',
        ],
        'unmapped_label' => [
            'A label from the board was not recognised',
            'The board gave a category, seniority, contract, work mode or technology that Sift does not know, so it was left out. Filters and matching will not see it.',
        ],
        'unknown_city' => [
            'A place was not recognised',
            'Sift does not know this place, so it is kept as written and city filters may miss it.',
        ],
        'additional_locations_hidden' => [
            'The board hid some locations',
            'The board showed only some locations and a “+N more” marker. Open the original ad for the full list.',
        ],
        'seniority_not_found' => [
            'Seniority is unknown',
            'Sift found no level in the board’s labels or in the title, so seniority is left blank.',
        ],
        'role_not_found' => [
            'Role not identified',
            'Neither the board’s category nor the title matched a role Sift knows, so the role is left blank.',
        ],
        'role_ambiguous' => [
            'The title fits more than one role',
            'Two roles matched equally well. Sift picked the one mentioned first, with low confidence.',
        ],
        'role_category_title_conflict' => [
            'The board’s category and the title disagree',
            'The board files this ad under one role and the title suggests another. Sift used the board’s category.',
        ],
        'seniority_missing' => [
            'The board gave no seniority field',
            'Any seniority shown here was read from the title.',
        ],
        'seniority_not_in_title' => [
            'No seniority in the title',
            'For this board Sift relies on the title for seniority, and this title names no level.',
        ],
        'salary_missing' => [
            'No salary published',
            'The board shows no salary for this ad.',
        ],
        'salary_unparseable' => [
            'The salary could not be read',
            'The board shows a salary in a form Sift cannot read. Open the original ad to see it.',
        ],
        'work_mode_unspecified' => [
            'Work mode not stated',
            'The board did not say whether the job is remote, hybrid or on-site.',
        ],
        'work_mode_from_remote_possible' => [
            'Hybrid is an assumption',
            'The board only said that remote work is possible, so Sift recorded the job as hybrid. Check the original ad.',
        ],
        'list_page_truncated' => [
            'The board had more results than Sift read',
            'This says nothing about this ad. Other ads from the same search may be missing.',
        ],
        'next_data_missing' => [
            'Only part of the page could be read',
            'The board’s structured job data was missing from the page, so some fields may be blank or less accurate.',
        ],
        'published_at_invalid' => [
            'The publish date could not be read',
            'The publish date is left blank.',
        ],
        'expires_at_invalid' => [
            'The expiry date could not be read',
            'The expiry date is left blank.',
        ],
        'description_missing' => [
            'No description was found',
            'Sift opened the offer page but could not read a job description from it. Open the original ad to read it.',
        ],
        'expires_at_before_published_at' => [
            'The expiry date looked wrong',
            'The board’s expiry date was earlier than its publish date, so Sift dropped the expiry date.',
        ],
    ];

    /**
     * @param  list<string|array<string, mixed>>  $warnings  stored warnings: {code, field, detail}, or a bare code
     * @param  list<array<string, mixed>>  $locations  the snapshot's locations, used to name unrecognised places of bare codes
     * @return list<array{code: string, title: string, meaning: string, details: list<string>}>
     */
    public function present(array $warnings, array $locations = []): array
    {
        $groups = [];

        foreach ($warnings as $warning) {
            [$code, $field, $detail] = $this->parts($warning);
            $key = $code."\0".($field ?? '');
            $groups[$key] ??= ['code' => $code, 'field' => $field, 'details' => []];

            if ($detail !== null && ! in_array($detail, $groups[$key]['details'], true)) {
                $groups[$key]['details'][] = $detail;
            }
        }

        return array_values(array_map(
            fn (array $group): array => $this->explain($group['code'], $group['field'], $group['details'], $locations),
            $groups,
        ));
    }

    /**
     * @param  string|array<string, mixed>  $warning
     * @return array{0: string, 1: ?string, 2: ?string}
     */
    private function parts(string|array $warning): array
    {
        if (is_array($warning)) {
            $field = $warning['field'] ?? null;
            $detail = $warning['detail'] ?? null;

            return [
                (string) ($warning['code'] ?? ''),
                is_string($field) && $field !== '' ? $field : null,
                is_string($detail) && $detail !== '' ? $detail : null,
            ];
        }

        if (str_starts_with($warning, self::UNMAPPED_TERM_PREFIX)) {
            [$type, $term] = array_pad(explode(':', substr($warning, strlen(self::UNMAPPED_TERM_PREFIX)), 2), 2, '');

            return ['unmapped_term', $type, $term === '' ? null : $term];
        }

        return [$warning, null, null];
    }

    /**
     * @param  list<string>  $details
     * @param  list<array<string, mixed>>  $locations
     * @return array{code: string, title: string, meaning: string, details: list<string>}
     */
    private function explain(string $code, ?string $field, array $details, array $locations): array
    {
        if ($code === 'unmapped_term') {
            return $this->unmappedTerm((string) $field, $details);
        }

        [$title, $meaning] = self::EXPLANATIONS[$code]
            ?? [ucfirst(str_replace('_', ' ', $code)), self::UNKNOWN_CODE_MEANING];

        if ($code === 'unmapped_label' && $field !== null) {
            $title = 'A '.(self::FIELD_NAMES[$field] ?? str_replace('_', ' ', $field)).' label from the board was not recognised';
        }

        if ($code === 'unknown_city' && $details === []) {
            $details = $this->unknownPlaces($locations);
        }

        if (in_array($code, ['seniority_not_found', 'role_not_found'], true)) {
            $details = [];
        }

        return ['code' => $code, 'title' => $title, 'meaning' => $meaning, 'details' => $details];
    }

    /**
     * @param  list<string>  $details
     * @return array{code: string, title: string, meaning: string, details: list<string>}
     */
    private function unmappedTerm(string $type, array $details): array
    {
        return [
            'code' => 'unmapped_term',
            'title' => count($details) === 1 ? "The {$type} “{$details[0]}” was not linked" : "A {$type} was not linked",
            'meaning' => 'Sift recognised it, but its database does not list it yet, so filters will not find this listing by it. Running `php artisan taxonomy:sync` fixes this for listings read afterwards.',
            'details' => $details,
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $locations
     * @return list<string>
     */
    private function unknownPlaces(array $locations): array
    {
        $places = [];

        foreach ($locations as $location) {
            if (($location['kind'] ?? null) === 'unknown' && is_string($location['raw'] ?? null)) {
                $places[] = $location['raw'];
            }
        }

        return $places;
    }
}
