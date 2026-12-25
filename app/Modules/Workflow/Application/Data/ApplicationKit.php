<?php

namespace App\Modules\Workflow\Application\Data;

/**
 * What the user applies with.
 */
final readonly class ApplicationKit
{
    /**
     * @param  list<Cv>  $cvs  by name, the retired ones included
     * @param  list<SavedAnswer>  $answers  by label
     */
    public function __construct(
        public array $cvs,
        public array $answers,
    ) {}

    /**
     * The part every page gets: the CVs on offer, the one to propose (the last
     * one an application was sent with) and the answers to copy.
     *
     * @return array{cvs: list<array{id: string, name: string}>, defaultCvId: string|null, answers: list<array{id: string, label: string, body: string}>}
     */
    public function toArray(): array
    {
        $offered = array_values(array_filter($this->cvs, static fn (Cv $cv): bool => $cv->retiredAt === null));
        $latest = null;

        foreach ($offered as $cv) {
            if ($cv->lastUsedAt !== null && ($latest === null || $cv->lastUsedAt > $latest->lastUsedAt)) {
                $latest = $cv;
            }
        }

        return [
            'cvs' => array_map(static fn (Cv $cv): array => ['id' => $cv->id, 'name' => $cv->name], $offered),
            'defaultCvId' => $latest?->id,
            'answers' => array_map(static fn (SavedAnswer $answer): array => ['id' => $answer->id, 'label' => $answer->label, 'body' => $answer->body], $this->answers),
        ];
    }
}
