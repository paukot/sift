<?php

namespace App\Modules\Sources\Infrastructure\Adapters\PracujPl;

use App\Modules\Sources\Domain\Failure\ParseChanged;
use App\Modules\Sources\Domain\ListingUnavailable;
use App\Modules\Sources\Infrastructure\Parsing\TextSectionsDescription;

/**
 * Reads one public Pracuj.pl offer page (`/praca/...,oferta,{id}`) from its
 * `__NEXT_DATA__` `dehydratedState` `jobOffer` query.
 *
 * Returns the fields in the shape of the list hints (ParsedOfferRow keys), so
 * the adapter can lay them over what the list page said: every position level
 * and contract type, every work mode (by its stable `code`), the city of each
 * workplace (never the district or street), the technologies and the
 * description built from `textSections`. An archived, withdrawn or inactive
 * offer is unavailable.
 */
final readonly class OfferDetailParser
{
    private const SOURCE_CODE = 'pracuj_pl';

    /** Work-mode codes as the canonical labels the candidate mapper reads. */
    private const WORK_MODE_CODES = [
        'home-office' => 'Remote',
        'hybrid' => 'Hybrid',
        'full-office' => 'On-site',
        'mobile' => 'On-site',
    ];

    public function __construct(private NextDataExtractor $nextData) {}

    /**
     * @return array<string, mixed>
     *
     * @throws ParseChanged
     * @throws ListingUnavailable
     */
    public function parse(string $html): array
    {
        $offer = $this->jobOffer($this->nextData->extractPageProps($html));
        $attributes = is_array($offer['attributes'] ?? null) ? $offer['attributes'] : [];
        $publication = is_array($offer['publicationDetails'] ?? null) ? $offer['publicationDetails'] : [];

        if (($attributes['isArchive'] ?? false) === true
            || ($attributes['isWithdrawn'] ?? false) === true
            || ($publication['isActive'] ?? true) === false) {
            throw new ListingUnavailable(410, self::SOURCE_CODE);
        }

        $employment = is_array($attributes['employment'] ?? null) ? $attributes['employment'] : [];
        $textSections = $offer['textSections'] ?? null;

        return array_filter([
            'job_title' => $this->text($attributes['jobTitle'] ?? null),
            'company_name' => $this->text($attributes['displayEmployerName'] ?? null),
            'workplaces' => $this->cities($attributes['workplaces'] ?? null),
            'work_modes' => $this->workModes($employment['workModes'] ?? null),
            'position_levels' => $this->names($employment['positionLevels'] ?? null),
            'contract_types' => $this->names($employment['typesOfContracts'] ?? null),
            'technologies' => $this->technologies($textSections),
            'expires_at' => $this->text($publication['expirationDateUtc'] ?? null),
            'description' => TextSectionsDescription::build($textSections),
        ], static fn (mixed $value): bool => $value !== null && $value !== []);
    }

    /**
     * @param  array<string, mixed>  $pageProps
     * @return array<string, mixed>
     *
     * @throws ParseChanged
     */
    private function jobOffer(array $pageProps): array
    {
        $queries = $pageProps['dehydratedState']['queries'] ?? null;

        foreach (is_array($queries) ? $queries : [] as $query) {
            $key = is_array($query) ? ($query['queryKey'][0] ?? null) : null;
            $data = is_array($query) ? ($query['state']['data'] ?? null) : null;

            if ($key === 'jobOffer' && is_array($data)) {
                return $data;
            }
        }

        throw new ParseChanged('The offer page has no jobOffer query in __NEXT_DATA__.', self::SOURCE_CODE, 'missing_job_offer');
    }

    /**
     * @return list<string>
     */
    private function cities(mixed $workplaces): array
    {
        $cities = [];

        foreach (is_array($workplaces) ? $workplaces : [] as $workplace) {
            if (! is_array($workplace)) {
                continue;
            }

            $city = $this->text($workplace['inlandLocation']['location']['name'] ?? null)
                ?? $this->text($workplace['abroadAddress']['city'] ?? null)
                ?? $this->text($workplace['abroadAddress']['location'] ?? null);

            if ($city !== null && ! in_array($city, $cities, true)) {
                $cities[] = $city;
            }
        }

        return $cities;
    }

    /**
     * @return list<string>
     */
    private function workModes(mixed $modes): array
    {
        $labels = [];

        foreach (is_array($modes) ? $modes : [] as $mode) {
            if (! is_array($mode)) {
                continue;
            }

            $code = $this->text($mode['code'] ?? null);
            $label = ($code !== null ? (self::WORK_MODE_CODES[$code] ?? null) : null) ?? $this->text($mode['name'] ?? null);

            if ($label !== null && ! in_array($label, $labels, true)) {
                $labels[] = $label;
            }
        }

        return $labels;
    }

    /**
     * @return list<string>
     */
    private function names(mixed $entries): array
    {
        $names = [];

        foreach (is_array($entries) ? $entries : [] as $entry) {
            $name = is_array($entry) ? $this->text($entry['name'] ?? $entry['pracujPlName'] ?? null) : null;

            if ($name !== null && ! in_array($name, $names, true)) {
                $names[] = $name;
            }
        }

        return $names;
    }

    /**
     * @return list<string>
     */
    private function technologies(mixed $textSections): array
    {
        $technologies = [];

        foreach (is_array($textSections) ? $textSections : [] as $section) {
            $type = is_array($section) ? ($section['sectionType'] ?? '') : '';

            if (! in_array($type, ['technologies-expected', 'technologies-optional'], true)) {
                continue;
            }

            foreach (is_array($section['textElements'] ?? null) ? $section['textElements'] : [] as $element) {
                $name = $this->text($element);

                if ($name !== null && ! in_array($name, $technologies, true)) {
                    $technologies[] = $name;
                }
            }
        }

        return $technologies;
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
