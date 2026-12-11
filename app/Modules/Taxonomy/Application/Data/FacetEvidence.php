<?php

namespace App\Modules\Taxonomy\Application\Data;

/**
 * Why a term was chosen: the field the text came from (a MatchContext value),
 * the raw text, the normalized alias that matched, and how it was matched.
 */
final readonly class FacetEvidence
{
    public function __construct(
        public string $termCode,
        public string $sourceField,
        public string $rawLabel,
        public string $alias,
        public string $matchMode,
        public int $confidence,
    ) {}

    /**
     * @return array{term: string, field: string, raw: string, alias: string, mode: string, confidence: int}
     */
    public function toArray(): array
    {
        return [
            'term' => $this->termCode,
            'field' => $this->sourceField,
            'raw' => $this->rawLabel,
            'alias' => $this->alias,
            'mode' => $this->matchMode,
            'confidence' => $this->confidence,
        ];
    }
}
