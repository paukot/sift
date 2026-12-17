<?php

namespace App\Modules\Workflow\Application\Data;

use App\Modules\Matching\Application\Data\FeedBoard;

/**
 * A fetched vacancy offered while an application is being added: what it is,
 * the boards it is listed on and whether the user can mark it as applied to.
 */
final readonly class VacancyCandidate
{
    /**
     * @param  list<FeedBoard>  $boards
     * @param  string|null  $reason  why the vacancy cannot be marked as applied to, when it cannot
     */
    public function __construct(
        public string $clusterId,
        public string $title,
        public ?string $company,
        public string $status,
        public array $boards,
        public bool $isTrackable,
        public ?string $reason,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'clusterId' => $this->clusterId,
            'title' => $this->title,
            'company' => $this->company,
            'status' => $this->status,
            'boards' => array_map(static fn (FeedBoard $board): array => ['listingId' => $board->listingId, 'sourceName' => $board->sourceName, 'isLive' => $board->isLive], $this->boards),
            'isTrackable' => $this->isTrackable,
            'reason' => $this->reason,
        ];
    }
}
