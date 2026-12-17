<?php

namespace App\Modules\Matching\Domain;

use Normalizer;

/**
 * Turns an untyped preset document (a form body or a stored JSON value) into a
 * PresetConfiguration, or throws InvalidPresetConfiguration listing EVERY
 * violation. It is strict on purpose: an unknown key is an error, because a
 * mistyped key silently ignored would change what the preset matches without
 * anyone noticing.
 *
 * Parsing is pure and canonicalising. Code lists are lower-cased, de-duplicated
 * and sorted; phrase lists are Unicode-normalised, de-duplicated ignoring case
 * and sorted; omitted optional fields take their documented defaults. Whether
 * the codes exist in the taxonomy is a separate, application-level check.
 *
 * Schema versions: a document states `schemaVersion` 2 (the current one), or
 * 1, or nothing, which means 1, the shape every document had before the key
 * mattered. A schema 2 document must give every unknown policy. A schema 1
 * document is upgraded: an `officeFrequency` policy it does not give becomes
 * `penalize` (LEGACY_OFFICE_FREQUENCY). The optional `considerSalary` (default
 * true) and `salaryConversion` (default "none") arrived with schema 2 too; a
 * schema 1 document takes their defaults. The canonical form is always
 * schema 2.
 */
final class PresetConfigurationParser
{
    private const CODE_PATTERN = '/^[a-z0-9][a-z0-9._+#-]{0,63}$/';

    private const SOURCE_PATTERN = '/^[a-z0-9_]{1,64}$/';

    public const WORK_MODES = ['remote', 'hybrid', 'onsite'];

    /** The officeFrequency policy a schema 1 document is upgraded to. */
    public const LEGACY_OFFICE_FREQUENCY = UnknownPolicy::Penalize;

    private const SUPPORTED_SCHEMAS = [1, 2];

    private const ROOT_KEYS = [
        'schemaVersion', 'name', 'roles', 'titleIncludeAny', 'titleExcludeAny', 'skills', 'seniority',
        'workModes', 'countries', 'maxOfficeDaysPerWeek', 'contracts', 'considerSalary', 'salaryConversion', 'salaryFloors', 'requiredLanguages',
        'employerAllow', 'employerBlock', 'agencyPolicy', 'maxListingAgeDays', 'sourceAllowlist',
        'unknownPolicies', 'weights', 'eligibilityThreshold', 'notificationThreshold',
    ];

    private const SKILL_KEYS = ['requiredAny', 'requiredAll', 'preferred', 'neutral', 'excludedRequiredSkills'];

    private const FLOOR_KEYS = ['amount', 'currency', 'period', 'taxBasis', 'contract'];

    /** @var array<string, list<string>> */
    private array $violations = [];

    /**
     * @param  array<array-key, mixed>  $document
     *
     * @throws InvalidPresetConfiguration
     */
    public function parse(array $document): PresetConfiguration
    {
        $this->violations = [];

        $this->rejectUnknownKeys($document, self::ROOT_KEYS, '');
        $schema = $this->schemaVersion($document);

        $name = $this->name($document['name'] ?? null);
        $roles = $this->codes($document, 'roles', 'roles');
        $titleInclude = $this->phrases($document, 'titleIncludeAny', 'titleIncludeAny');
        $titleExclude = $this->phrases($document, 'titleExcludeAny', 'titleExcludeAny');
        $skills = $this->skills($document['skills'] ?? []);
        $seniority = $this->codes($document, 'seniority', 'seniority');
        $workModes = $this->enumList($document, 'workModes', 'workModes', self::WORK_MODES);
        $countries = $this->countries($document);
        $officeDays = $this->nullableInt($document, 'maxOfficeDaysPerWeek', 0, 5);
        $contracts = $this->codes($document, 'contracts', 'contracts');
        $considerSalary = $this->considerSalary($document['considerSalary'] ?? true);
        $salaryConversion = $this->salaryConversion($document['salaryConversion'] ?? 'none');
        $floors = $this->salaryFloors($document['salaryFloors'] ?? []);
        $languages = $this->codes($document, 'requiredLanguages', 'requiredLanguages');
        $employerAllow = $this->phrases($document, 'employerAllow', 'employerAllow');
        $employerBlock = $this->phrases($document, 'employerBlock', 'employerBlock');
        $agency = $this->agencyPolicy($document['agencyPolicy'] ?? 'allow');
        $maxAge = $this->nullableInt($document, 'maxListingAgeDays', 1, 365);
        $sources = $this->sources($document);
        $unknown = $this->unknownPolicies($document['unknownPolicies'] ?? null, $schema);
        $weights = $this->weights($document['weights'] ?? null);
        $eligibility = $this->threshold($document, 'eligibilityThreshold', 50);
        $notification = $this->threshold($document, 'notificationThreshold', 75);

        $this->requireOnePositiveCriterion($roles, $titleInclude, $skills);
        $this->requireDisjoint($titleInclude, $titleExclude, 'titleExcludeAny', 'titleIncludeAny');
        $this->requireDisjoint($employerAllow, $employerBlock, 'employerBlock', 'employerAllow');

        if ($notification < $eligibility) {
            $this->violate('notificationThreshold', 'must not be lower than eligibilityThreshold');
        }

        if ($this->violations !== []) {
            throw InvalidPresetConfiguration::because($this->violations);
        }

        return new PresetConfiguration(
            name: $name,
            roles: $roles,
            titleIncludeAny: $titleInclude,
            titleExcludeAny: $titleExclude,
            skills: $skills,
            seniority: $seniority,
            workModes: $workModes,
            countries: $countries,
            maxOfficeDaysPerWeek: $officeDays,
            contracts: $contracts,
            salaryFloors: $floors,
            requiredLanguages: $languages,
            employerAllow: $employerAllow,
            employerBlock: $employerBlock,
            agencyPolicy: $agency,
            maxListingAgeDays: $maxAge,
            sourceAllowlist: $sources,
            unknownPolicies: $unknown,
            weights: $weights,
            eligibilityThreshold: $eligibility,
            notificationThreshold: $notification,
            considerSalary: $considerSalary,
            salaryConversion: $salaryConversion,
        );
    }

    private function considerSalary(mixed $value): bool
    {
        if (! is_bool($value)) {
            $this->violate('considerSalary', 'must be true or false');

            return true;
        }

        return $value;
    }

    private function salaryConversion(mixed $value): string
    {
        if (! is_string($value) || ! in_array($value, PresetConfiguration::SALARY_CONVERSIONS, true)) {
            $this->violate('salaryConversion', 'must be one of '.implode(', ', PresetConfiguration::SALARY_CONVERSIONS));

            return 'none';
        }

        return $value;
    }

    /**
     * @param  array<array-key, mixed>  $document
     * @param  list<string>  $allowed
     */
    private function rejectUnknownKeys(array $document, array $allowed, string $prefix): void
    {
        foreach (array_keys($document) as $key) {
            if (! in_array($key, $allowed, true)) {
                $this->violate($prefix.$key, 'is not a known setting');
            }
        }
    }

    /**
     * @param  array<array-key, mixed>  $document
     */
    private function schemaVersion(array $document): int
    {
        $schema = $document['schemaVersion'] ?? 1;

        if (! is_int($schema) || ! in_array($schema, self::SUPPORTED_SCHEMAS, true)) {
            $this->violate('schemaVersion', 'must be '.implode(' or ', self::SUPPORTED_SCHEMAS));

            return MatchingVersions::CONFIGURATION_SCHEMA;
        }

        return $schema;
    }

    private function name(mixed $value): string
    {
        $name = is_string($value) ? $this->clean($value) : '';

        if ($name === '' || mb_strlen($name) > 120) {
            $this->violate('name', 'is required and at most 120 characters');
        }

        return $name;
    }

    /**
     * @param  array<array-key, mixed>  $document
     * @return list<string>
     */
    private function codes(array $document, string $key, string $path): array
    {
        $items = $this->listOfStrings($document, $key, $path);
        $codes = [];

        foreach ($items as $index => $item) {
            $code = mb_strtolower($this->clean($item));

            if (preg_match(self::CODE_PATTERN, $code) !== 1) {
                $this->violate("{$path}.{$index}", 'is not a valid code');

                continue;
            }

            $codes[] = $code;
        }

        return $this->sortedUnique($codes);
    }

    /**
     * @param  array<array-key, mixed>  $document
     * @return list<string>
     */
    private function phrases(array $document, string $key, string $path): array
    {
        $items = $this->listOfStrings($document, $key, $path);
        $byFold = [];

        foreach ($items as $index => $item) {
            $phrase = $this->clean($item);

            if ($phrase === '' || mb_strlen($phrase) > 120) {
                $this->violate("{$path}.{$index}", 'must be 1 to 120 characters');

                continue;
            }

            $fold = mb_strtolower($phrase);

            // Spellings that differ only in case collapse to the byte-wise
            // smallest, so the input order cannot change the canonical form.
            $byFold[$fold] = isset($byFold[$fold]) ? min($byFold[$fold], $phrase) : $phrase;
        }

        ksort($byFold, SORT_STRING);

        return array_values($byFold);
    }

    /**
     * @param  array<array-key, mixed>  $document
     * @param  list<string>  $allowed
     * @return list<string>
     */
    private function enumList(array $document, string $key, string $path, array $allowed): array
    {
        $items = $this->listOfStrings($document, $key, $path);

        foreach ($items as $index => $item) {
            if (! in_array($item, $allowed, true)) {
                $this->violate("{$path}.{$index}", 'must be one of '.implode(', ', $allowed));
            }
        }

        return $this->sortedUnique($items);
    }

    /**
     * @param  array<array-key, mixed>  $document
     * @return list<string>
     */
    private function countries(array $document): array
    {
        $items = $this->listOfStrings($document, 'countries', 'countries');
        $countries = [];

        foreach ($items as $index => $item) {
            $country = strtoupper(trim($item));

            if (preg_match('/^[A-Z]{2}$/', $country) !== 1) {
                $this->violate("countries.{$index}", 'must be an ISO 3166-1 alpha-2 code');

                continue;
            }

            $countries[] = $country;
        }

        return $this->sortedUnique($countries);
    }

    /**
     * @param  array<array-key, mixed>  $document
     * @return list<string>
     */
    private function sources(array $document): array
    {
        $items = $this->listOfStrings($document, 'sourceAllowlist', 'sourceAllowlist');

        foreach ($items as $index => $item) {
            if (preg_match(self::SOURCE_PATTERN, $item) !== 1) {
                $this->violate("sourceAllowlist.{$index}", 'is not a valid source code');
            }
        }

        return $this->sortedUnique($items);
    }

    private function skills(mixed $value): PresetSkills
    {
        if (! is_array($value)) {
            $this->violate('skills', 'must be an object');

            return new PresetSkills([], [], [], [], []);
        }

        $this->rejectUnknownKeys($value, self::SKILL_KEYS, 'skills.');

        $groups = [];

        foreach (self::SKILL_KEYS as $key) {
            $groups[$key] = $this->codes($value, $key, "skills.{$key}");
        }

        $seen = [];

        foreach ($groups as $key => $codes) {
            foreach ($codes as $code) {
                if (isset($seen[$code])) {
                    $this->violate("skills.{$key}", "lists {$code}, which is already in skills.{$seen[$code]}");
                } else {
                    $seen[$code] = $key;
                }
            }
        }

        return new PresetSkills(
            requiredAny: $groups['requiredAny'],
            requiredAll: $groups['requiredAll'],
            preferred: $groups['preferred'],
            neutral: $groups['neutral'],
            excludedRequiredSkills: $groups['excludedRequiredSkills'],
        );
    }

    /**
     * @return list<SalaryFloor>
     */
    private function salaryFloors(mixed $value): array
    {
        if (! is_array($value) || ! array_is_list($value)) {
            $this->violate('salaryFloors', 'must be a list');

            return [];
        }

        $floors = [];
        $contexts = [];

        foreach ($value as $index => $entry) {
            $floor = $this->salaryFloor($entry, "salaryFloors.{$index}");

            if ($floor === null) {
                continue;
            }

            if (isset($contexts[$floor->contextKey()])) {
                $this->violate("salaryFloors.{$index}", 'repeats a currency, period, tax basis and contract that already has a floor');

                continue;
            }

            $contexts[$floor->contextKey()] = true;
            $floors[] = $floor;
        }

        usort($floors, static fn (SalaryFloor $left, SalaryFloor $right): int => strcmp($left->contextKey(), $right->contextKey()));

        return $floors;
    }

    private function salaryFloor(mixed $entry, string $path): ?SalaryFloor
    {
        if (! is_array($entry)) {
            $this->violate($path, 'must be an object');

            return null;
        }

        $this->rejectUnknownKeys($entry, self::FLOOR_KEYS, $path.'.');

        $before = count($this->violations);
        $amount = $entry['amount'] ?? null;
        $currency = is_string($entry['currency'] ?? null) ? strtoupper(trim($entry['currency'])) : '';
        $period = is_string($entry['period'] ?? null) ? $entry['period'] : '';
        $taxBasis = is_string($entry['taxBasis'] ?? null) ? $entry['taxBasis'] : '';
        $contract = is_string($entry['contract'] ?? null) ? mb_strtolower(trim($entry['contract'])) : '';

        if (! is_int($amount) || $amount < 1 || $amount > 10_000_000) {
            $this->violate("{$path}.amount", 'must be a whole number from 1 to 10000000');
        }

        if (preg_match('/^[A-Z]{3}$/', $currency) !== 1) {
            $this->violate("{$path}.currency", 'must be an ISO 4217 code');
        }

        if (! in_array($period, SalaryFloor::PERIODS, true)) {
            $this->violate("{$path}.period", 'must be one of '.implode(', ', SalaryFloor::PERIODS));
        }

        if (! in_array($taxBasis, SalaryFloor::TAX_BASES, true)) {
            $this->violate("{$path}.taxBasis", 'must be one of '.implode(', ', SalaryFloor::TAX_BASES));
        }

        if (preg_match(self::CODE_PATTERN, $contract) !== 1) {
            $this->violate("{$path}.contract", 'is required: a floor is only comparable within one contract');
        }

        if (count($this->violations) > $before || ! is_int($amount)) {
            return null;
        }

        return new SalaryFloor($amount, $currency, $period, $taxBasis, $contract);
    }

    private function agencyPolicy(mixed $value): AgencyPolicy
    {
        $policy = is_string($value) ? AgencyPolicy::tryFrom($value) : null;

        if ($policy === null) {
            $this->violate('agencyPolicy', 'must be one of allow, penalize, reject');
        }

        return $policy ?? AgencyPolicy::Allow;
    }

    private function unknownPolicies(mixed $value, int $schema): UnknownPolicies
    {
        if (! is_array($value)) {
            $this->violate('unknownPolicies', 'is required and must give a policy for each of '.implode(', ', UnknownPolicies::FIELDS));

            return $this->placeholderPolicies();
        }

        $this->rejectUnknownKeys($value, UnknownPolicies::FIELDS, 'unknownPolicies.');

        $resolved = [];

        foreach (UnknownPolicies::FIELDS as $field) {
            if ($field === 'officeFrequency' && $schema === 1 && ! array_key_exists($field, $value)) {
                $resolved[$field] = self::LEGACY_OFFICE_FREQUENCY;

                continue;
            }

            $policy = is_string($value[$field] ?? null) ? UnknownPolicy::tryFrom($value[$field]) : null;

            if ($policy === null) {
                $this->violate("unknownPolicies.{$field}", 'is required and must be one of allow, penalize, reject');
            }

            $resolved[$field] = $policy ?? UnknownPolicy::Reject;
        }

        return new UnknownPolicies(
            salary: $resolved['salary'],
            seniority: $resolved['seniority'],
            workMode: $resolved['workMode'],
            contract: $resolved['contract'],
            location: $resolved['location'],
            officeFrequency: $resolved['officeFrequency'],
        );
    }

    private function placeholderPolicies(): UnknownPolicies
    {
        return new UnknownPolicies(UnknownPolicy::Reject, UnknownPolicy::Reject, UnknownPolicy::Reject, UnknownPolicy::Reject, UnknownPolicy::Reject, UnknownPolicy::Reject);
    }

    private function weights(mixed $value): PresetWeights
    {
        if ($value === null) {
            return PresetWeights::defaults();
        }

        if (! is_array($value)) {
            $this->violate('weights', 'must be an object');

            return PresetWeights::defaults();
        }

        $components = array_map(static fn (PresetComponent $component): string => $component->value, PresetComponent::cases());
        $this->rejectUnknownKeys($value, $components, 'weights.');

        $points = [];

        foreach ($components as $component) {
            $weight = $value[$component] ?? null;

            if (! is_int($weight) || $weight < 0 || $weight > 100) {
                $this->violate("weights.{$component}", 'is required and must be a whole number from 0 to 100');

                continue;
            }

            $points[$component] = $weight;
        }

        if (count($points) === count($components) && array_sum($points) <= 0) {
            $this->violate('weights', 'must add up to more than zero so they can be normalised to 100');
        }

        if (count($points) !== count($components) || array_sum($points) <= 0) {
            return PresetWeights::defaults();
        }

        return PresetWeights::fromPoints($points);
    }

    /**
     * @param  array<array-key, mixed>  $document
     */
    private function threshold(array $document, string $key, int $default): int
    {
        $value = $document[$key] ?? $default;

        if (! is_int($value) || $value < 0 || $value > 100) {
            $this->violate($key, 'must be a whole number from 0 to 100');

            return $default;
        }

        return $value;
    }

    /**
     * @param  array<array-key, mixed>  $document
     */
    private function nullableInt(array $document, string $key, int $min, int $max): ?int
    {
        $value = $document[$key] ?? null;

        if ($value === null) {
            return null;
        }

        if (! is_int($value) || $value < $min || $value > $max) {
            $this->violate($key, "must be a whole number from {$min} to {$max}, or omitted");

            return null;
        }

        return $value;
    }

    /**
     * @param  array<array-key, mixed>  $document
     * @return array<int, string> the string items, keyed by their original position
     */
    private function listOfStrings(array $document, string $key, string $path): array
    {
        $value = $document[$key] ?? [];

        if (! is_array($value) || ! array_is_list($value)) {
            $this->violate($path, 'must be a list');

            return [];
        }

        $strings = [];

        foreach ($value as $index => $item) {
            if (! is_string($item)) {
                $this->violate("{$path}.{$index}", 'must be text');

                continue;
            }

            $strings[$index] = $item;
        }

        return $strings;
    }

    /**
     * @param  list<string>  $roles
     * @param  list<string>  $titleInclude
     */
    private function requireOnePositiveCriterion(array $roles, array $titleInclude, PresetSkills $skills): void
    {
        if ($roles === [] && $titleInclude === [] && $skills->requiredAny === [] && $skills->requiredAll === []) {
            $this->violate('roles', 'a preset needs at least one role, title phrase or required skill, otherwise it would match everything');
        }
    }

    /**
     * @param  list<string>  $first
     * @param  list<string>  $second
     */
    private function requireDisjoint(array $first, array $second, string $path, string $other): void
    {
        $folded = array_map('mb_strtolower', $first);

        foreach ($second as $phrase) {
            if (in_array(mb_strtolower($phrase), $folded, true)) {
                $this->violate($path, "lists \"{$phrase}\", which is also in {$other}");
            }
        }
    }

    /**
     * @param  array<int, string>  $values
     * @return list<string>
     */
    private function sortedUnique(array $values): array
    {
        $values = array_values(array_unique($values));
        sort($values, SORT_STRING);

        return $values;
    }

    private function clean(string $value): string
    {
        $normalized = class_exists(Normalizer::class) ? Normalizer::normalize($value, Normalizer::FORM_C) : $value;

        return trim($normalized === false ? $value : $normalized);
    }

    private function violate(string $path, string $message): void
    {
        $this->violations[$path][] = $message;
    }
}
