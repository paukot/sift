<?php

namespace App\Modules\Notifications\Domain;

/**
 * One group of the daily reminder, such as the follow-ups that are due.
 */
final readonly class RenderedReminderSection
{
    /**
     * @param  list<array{title: string, company: string, when: string, url: string}>  $items  the first of them
     * @param  int  $total  how many there are in all
     */
    public function __construct(
        public string $heading,
        public array $items,
        public int $total,
    ) {}
}
