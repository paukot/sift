<?php

namespace App\Modules\Workflow\Application;

use App\Modules\Workflow\Application\Contracts\SavedAnswerRepository;
use App\Modules\Workflow\Application\Data\SavedAnswer;
use App\Modules\Workflow\Domain\InvalidWorkflowInput;
use App\Modules\Workflow\Domain\KitText;
use App\Shared\Clock\Clock;
use Illuminate\Support\Str;

/**
 * The texts the user keeps for application forms.
 */
final readonly class ManageSavedAnswers
{
    public const MAX_ANSWERS = 50;

    public function __construct(
        private SavedAnswerRepository $answers,
        private Clock $clock,
    ) {}

    /**
     * @throws WorkflowRejected
     */
    public function add(string $userId, string $label, string $body): void
    {
        if (count($this->answers->allOfUser($userId)) >= self::MAX_ANSWERS) {
            throw new WorkflowRejected('You can keep at most '.self::MAX_ANSWERS.' answers. Delete one first.');
        }

        $this->save((string) Str::uuid7(), $userId, $label, $body);
    }

    /**
     * @throws WorkflowItemNotFound
     * @throws WorkflowRejected
     */
    public function change(string $userId, string $id, string $label, string $body): void
    {
        $this->ensureOwned($userId, $id);
        $this->save($id, $userId, $label, $body);
    }

    /**
     * @throws WorkflowItemNotFound
     */
    public function remove(string $userId, string $id): void
    {
        $this->ensureOwned($userId, $id);
        $this->answers->delete($userId, $id);
    }

    private function save(string $id, string $userId, string $label, string $body): void
    {
        try {
            $this->answers->save(new SavedAnswer($id, $userId, KitText::name($label), KitText::answer($body), $this->clock->now()->toDateTimeImmutable()));
        } catch (InvalidWorkflowInput $invalid) {
            throw new WorkflowRejected($invalid->getMessage(), previous: $invalid);
        }
    }

    private function ensureOwned(string $userId, string $id): void
    {
        if ($this->answers->find($userId, $id) === null) {
            throw new WorkflowItemNotFound('That answer was not found.');
        }
    }
}
