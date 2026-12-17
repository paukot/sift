<?php

namespace App\Modules\Listings\Application;

use App\Modules\Listings\Application\Data\ContentFingerprint;
use App\Modules\Listings\Application\Data\ObservedListing;
use DateTimeImmutable;
use DateTimeZone;
use Normalizer;

/**
 * Computes the normalized content hash that decides whether an observation
 * needs a new snapshot (docs/04, section 4.4, step 7). Pure and deterministic.
 *
 * The hash covers only normalized business content: title, employer identity,
 * role, seniority (every level), work mode (every mode), office days a week, locations, contracts, salaries, technologies,
 * languages, publication and expiry times and the description HASH (never the
 * description text). The payload is canonical JSON: keys sorted, every string
 * NFC with NBSP and other whitespace folded to single spaces, lists sorted,
 * timestamps as UTC seconds. It never contains money as floats.
 *
 * Excluded on purpose, so they cannot create a snapshot by themselves: adapter,
 * parser, normalizer and dictionary versions, policy version, provenance,
 * acquisition time, run ids, HTTP status, confidences, evidence, warnings,
 * source attributes and the normalized title (derived from the title). A
 * dictionary change that alters a canonical code (for example a different role)
 * does change the content and therefore the hash.
 *
 * Changing what is hashed or how it is canonicalised must bump HASH_VERSION.
 * A bump changes the hash of every listing, so the next observation of each one
 * writes a new snapshot; plan it as a data migration.
 */
final readonly class ContentHasher
{
    public const HASH_VERSION = 'content-3';

    public function __construct(private EmployerNameNormalizer $employers) {}

    public function fingerprint(ObservedListing $listing): ContentFingerprint
    {
        $payload = $this->payload($listing);

        return new ContentFingerprint(
            hash: hash('sha256', $this->canonicalJson($payload)),
            hashVersion: self::HASH_VERSION,
            payload: $payload,
        );
    }

    /**
     * The hash of a description text after the same text canonicalisation, for
     * adapters that hand over the text instead of a hash.
     */
    public function descriptionHash(string $description): string
    {
        return hash('sha256', (string) $this->text($description));
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(ObservedListing $listing): array
    {
        $employer = $listing->employerName === null ? '' : $this->employers->normalize($listing->employerName);

        return [
            'title' => $this->text($listing->title) ?? '',
            'employer' => $employer === '' ? null : $employer,
            'role' => $listing->roleCode,
            'seniority' => $listing->seniorityCode,
            'seniorities' => $this->sortedUnique($listing->allSeniorityCodes()),
            'work_mode' => $listing->workMode?->value,
            'work_modes' => $this->sortedUnique(array_map(static fn ($mode): string => $mode->value, $listing->allWorkModes())),
            'office_days_per_week' => $listing->officeDaysPerWeek,
            'locations' => $this->locations($listing),
            'contracts' => $this->sortedUnique($listing->contractCodes),
            'salaries' => $this->salaries($listing),
            'technologies' => $this->technologies($listing),
            'languages' => $this->sortedUnique($listing->languageCodes),
            'published_at' => $this->timestamp($listing->publishedAt),
            'expires_at' => $this->timestamp($listing->expiresAt),
            'description_hash' => $this->descriptionHashOf($listing),
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function locations(ObservedListing $listing): array
    {
        $locations = [];

        foreach ($listing->locations as $location) {
            $locations[] = [
                'kind' => $location->kind,
                'term' => $location->termCode,
                'country' => $location->country,
                'remote' => $location->isRemote,
                'raw' => $location->termCode === null ? $this->text($location->rawText) : null,
            ];
        }

        return $this->sortedUniqueRows($locations);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function salaries(ObservedListing $listing): array
    {
        $salaries = [];

        foreach ($listing->salaries as $salary) {
            $salaries[] = [
                'min' => $salary->minMinor,
                'max' => $salary->maxMinor,
                'currency' => $salary->currency,
                'period' => $salary->period->value,
                'tax_basis' => $salary->taxBasis->value,
                'explicit' => $salary->isExplicit,
                'contract' => $salary->contractCode,
                'label' => $salary->contractCode === null ? $this->text((string) $salary->contractLabel) : null,
            ];
        }

        return $this->sortedUniqueRows($salaries);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function technologies(ObservedListing $listing): array
    {
        $technologies = [];

        foreach ($listing->technologies as $technology) {
            $technologies[] = ['code' => $technology->code, 'requirement' => $technology->requirement->value];
        }

        return $this->sortedUniqueRows($technologies);
    }

    private function descriptionHashOf(ObservedListing $listing): ?string
    {
        if ($listing->descriptionHash !== null) {
            return $listing->descriptionHash;
        }

        if ($listing->description === null || $this->text($listing->description) === null) {
            return null;
        }

        return $this->descriptionHash($listing->description);
    }

    /**
     * @param  list<string>  $values
     * @return list<string>
     */
    private function sortedUnique(array $values): array
    {
        $values = array_values(array_unique($values));
        sort($values, SORT_STRING);

        return $values;
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    private function sortedUniqueRows(array $rows): array
    {
        $byKey = [];

        foreach ($rows as $row) {
            $byKey[$this->canonicalJson($row)] = $row;
        }

        ksort($byKey, SORT_STRING);

        return array_values($byKey);
    }

    /**
     * NFC, format characters removed, every run of whitespace (including NBSP
     * and other Unicode spaces) folded to one space, trimmed. Null when blank.
     */
    private function text(string $value): ?string
    {
        if (class_exists(Normalizer::class)) {
            $value = Normalizer::normalize($value, Normalizer::FORM_C) ?: $value;
        }

        $value = (string) preg_replace('/[\x{00AD}\x{200B}-\x{200D}\x{2060}\x{FEFF}]+/u', '', $value);
        $value = trim((string) preg_replace('/[\p{Z}\s]+/u', ' ', $value));

        return $value === '' ? null : $value;
    }

    private function timestamp(?DateTimeImmutable $moment): ?string
    {
        return $moment?->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z');
    }

    /**
     * @param  array<array-key, mixed>  $value
     */
    private function canonicalJson(array $value): string
    {
        return json_encode($this->sortKeys($value), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /**
     * @param  array<array-key, mixed>  $value
     * @return array<array-key, mixed>
     */
    private function sortKeys(array $value): array
    {
        foreach ($value as $key => $item) {
            if (is_array($item)) {
                $value[$key] = $this->sortKeys($item);
            }
        }

        if (! array_is_list($value)) {
            ksort($value, SORT_STRING);
        }

        return $value;
    }
}
