<?php

namespace App\Modules\Deduplication\Domain;

final readonly class SimilaritySignal
{
    /**
     * @param  array<string, bool|int|string|null>  $detail
     */
    public function __construct(
        public SimilaritySignalCode $code,
        public int $score,
        public int $maxScore,
        public bool $unknown,
        public string $status,
        public array $detail = [],
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $detail = $this->detail;
        ksort($detail);

        return [
            'code' => $this->code->value,
            'score' => $this->score,
            'maxScore' => $this->maxScore,
            'unknown' => $this->unknown,
            'status' => $this->status,
            'detail' => $detail,
        ];
    }
}
