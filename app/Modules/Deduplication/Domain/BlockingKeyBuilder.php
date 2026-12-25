<?php

namespace App\Modules\Deduplication\Domain;

/**
 * Pure, deterministic blocking key generator (`blocking-2`, docs/06 section 8).
 * `blocking-2` receives the employer name without its legal form.
 * Produces short stable hashes prefixed by kind so candidate lookup avoids
 * all-pairs comparison. Missing employer never produces an employer-based key.
 */
final readonly class BlockingKeyBuilder
{
    public function __construct(
        private DedupTextNormalizer $text = new DedupTextNormalizer,
    ) {}

    /**
     * @return list<BlockingKey>
     */
    public function build(BlockingListingInput $input, BlockingConfig $config = new BlockingConfig): array
    {
        $keys = [];
        $employer = $input->employerName === null ? '' : $this->text->normalize($input->employerName);
        $title = $this->text->normalize($input->title);
        $domain = $this->text->normalizeDomain($input->employerDomain);

        if ($employer !== '' && $title !== '') {
            $this->add($keys, BlockingKeyKind::EmployerTitle, "{$employer}|{$title}");
        }

        if ($employer !== '' && $input->roleTermId !== null && $input->roleTermId !== '') {
            foreach ($this->normalizedUnique($input->cities) as $city) {
                $this->add($keys, BlockingKeyKind::EmployerRoleLocation, "{$employer}|{$input->roleTermId}|city:{$city}");
            }

            if ($input->isRemote) {
                $this->add($keys, BlockingKeyKind::EmployerRoleLocation, "{$employer}|{$input->roleTermId}|remote");
            }
        }

        if ($employer !== '' && $input->techTermIds !== [] && $input->publishedTimestamp !== null) {
            $techs = $this->sortedIds($input->techTermIds);

            if ($techs !== []) {
                $signature = implode(',', $techs);
                $halfSeconds = max(1, $config->publicationWindowDays) * 86400;
                $windowSeconds = 2 * $halfSeconds;
                $bucketA = intdiv($input->publishedTimestamp, $windowSeconds);
                $bucketB = intdiv($input->publishedTimestamp + $halfSeconds, $windowSeconds);

                $this->add($keys, BlockingKeyKind::EmployerTechWindowA, "{$employer}|{$signature}|{$bucketA}");
                $this->add($keys, BlockingKeyKind::EmployerTechWindowB, "{$employer}|{$signature}|{$bucketB}");
            }
        }

        if ($input->descriptionHash !== null && trim($input->descriptionHash) !== '') {
            $this->add($keys, BlockingKeyKind::DescriptionFingerprint, strtolower(trim($input->descriptionHash)));
        }

        if ($domain !== '' && $input->salaries !== []) {
            $halfBand = max(1, $config->salaryBandWidthMinor);
            $bandWidth = 2 * $halfBand;

            foreach ($input->salaries as $salary) {
                $midpoint = $this->salaryMidpoint($salary);

                if ($midpoint === null) {
                    continue;
                }

                $bucketA = intdiv($midpoint, $bandWidth);
                $bucketB = intdiv($midpoint + $halfBand, $bandWidth);
                $context = sprintf(
                    '%s|%s|%s|%s',
                    $domain,
                    strtoupper(trim($salary->currency)),
                    strtolower(trim($salary->period)),
                    strtolower(trim($salary->taxBasis)),
                );

                $this->add($keys, BlockingKeyKind::DomainSalaryA, "{$context}|{$bucketA}");
                $this->add($keys, BlockingKeyKind::DomainSalaryB, "{$context}|{$bucketB}");
            }
        }

        ksort($keys);

        return array_values($keys);
    }

    /**
     * @param  array<string, BlockingKey>  $keys
     */
    private function add(array &$keys, BlockingKeyKind $kind, string $payload): void
    {
        $hash = hash('sha256', $kind->value.'|'.$payload);
        $keys[$kind->value.':'.$hash] = new BlockingKey($kind, $hash);
    }

    /**
     * @param  list<string>  $values
     * @return list<string>
     */
    private function normalizedUnique(array $values): array
    {
        $unique = [];

        foreach ($values as $value) {
            $normalized = $this->text->normalize($value);

            if ($normalized !== '') {
                $unique[$normalized] = true;
            }
        }

        $result = array_keys($unique);
        sort($result);

        return $result;
    }

    /**
     * @param  list<string>  $ids
     * @return list<string>
     */
    private function sortedIds(array $ids): array
    {
        $unique = [];

        foreach ($ids as $id) {
            $trimmed = strtolower(trim($id));

            if ($trimmed !== '') {
                $unique[$trimmed] = true;
            }
        }

        $result = array_keys($unique);
        sort($result);

        return $result;
    }

    private function salaryMidpoint(BlockingSalaryInput $salary): ?int
    {
        $min = $salary->minMinor;
        $max = $salary->maxMinor;

        if ($min === null) {
            return $max;
        }

        if ($max === null) {
            return $min;
        }

        return intdiv($min + $max, 2);
    }
}
