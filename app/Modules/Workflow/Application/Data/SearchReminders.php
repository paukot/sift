<?php

namespace App\Modules\Workflow\Application\Data;

/**
 * What in the user's search needs attention today. Each list is earliest first.
 */
final readonly class SearchReminders
{
    /**
     * @param  list<SearchReminder>  $followUps  due today or overdue
     * @param  list<SearchReminder>  $closing  saved or shortlisted, and about to expire
     * @param  list<SearchReminder>  $takenDown  applied to, and gone from every board
     */
    public function __construct(
        public array $followUps,
        public array $closing,
        public array $takenDown,
    ) {}

    public function isEmpty(): bool
    {
        return $this->followUps === [] && $this->closing === [] && $this->takenDown === [];
    }
}
