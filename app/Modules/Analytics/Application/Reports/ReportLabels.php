<?php

namespace App\Modules\Analytics\Application\Reports;

use App\Modules\Sources\Application\Contracts\SourceCatalog;
use App\Modules\Taxonomy\Application\Contracts\TaxonomyTermLookup;
use App\Modules\Taxonomy\Domain\TaxonomyType;

/**
 * Display names for the codes the facts hold. A code without a name is shown as
 * it is; `unknown` is shown as a category of its own.
 */
final class ReportLabels
{
    /** @var array<string, array<string, string>> */
    private array $terms = [];

    /** @var array<string, string>|null */
    private ?array $sources = null;

    public function __construct(
        private readonly TaxonomyTermLookup $lookup,
        private readonly SourceCatalog $catalog,
    ) {}

    public function role(string $code): string
    {
        return $this->term(TaxonomyType::Role, $code);
    }

    public function seniority(string $code): string
    {
        return $this->term(TaxonomyType::Seniority, $code);
    }

    public function technology(string $code): string
    {
        return $this->term(TaxonomyType::Technology, $code);
    }

    public function contract(string $code): string
    {
        return $this->term(TaxonomyType::Contract, $code);
    }

    public function location(string $code): string
    {
        return $this->term(TaxonomyType::Location, $code);
    }

    public function workMode(string $code): string
    {
        return match ($code) {
            'onsite' => 'On-site',
            default => ucfirst($code),
        };
    }

    /**
     * @return array<string, string> name by code
     */
    public function roles(): array
    {
        return $this->termsOf(TaxonomyType::Role);
    }

    /**
     * @return array<string, string> name by code
     */
    public function seniorities(): array
    {
        return [...$this->termsOf(TaxonomyType::Seniority), 'unknown' => 'Unknown'];
    }

    public function source(string $code): string
    {
        return $this->sources()[$code] ?? $code;
    }

    /**
     * @return array<string, string> name by code, every registered source
     */
    public function sources(): array
    {
        if ($this->sources === null) {
            $this->sources = [];

            foreach ($this->catalog->all() as $source) {
                $this->sources[$source->code] = $source->name;
            }
        }

        return $this->sources;
    }

    private function term(TaxonomyType $type, string $code): string
    {
        if ($code === 'unknown') {
            return 'Unknown';
        }

        return $this->termsOf($type)[$code] ?? $code;
    }

    /**
     * @return array<string, string>
     */
    private function termsOf(TaxonomyType $type): array
    {
        if (! isset($this->terms[$type->value])) {
            $this->terms[$type->value] = [];

            foreach ($this->lookup->termsOfType($type) as $term) {
                $this->terms[$type->value][$term->code] = $term->displayName;
            }
        }

        return $this->terms[$type->value];
    }
}
