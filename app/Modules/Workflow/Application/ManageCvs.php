<?php

namespace App\Modules\Workflow\Application;

use App\Modules\Workflow\Application\Contracts\CvRepository;
use App\Modules\Workflow\Application\Data\Cv;
use App\Modules\Workflow\Application\Data\CvFile;
use App\Modules\Workflow\Domain\InvalidWorkflowInput;
use App\Modules\Workflow\Domain\KitText;
use App\Shared\Clock\Clock;
use Illuminate\Support\Str;

/**
 * The user's CV versions. A version an application was sent with is a record
 * of what the company got: its file cannot be swapped, and removing it only
 * stops it from being offered.
 */
final readonly class ManageCvs
{
    public const MAX_CVS = 30;

    private const PDF_SIGNATURE = '%PDF-';

    public function __construct(
        private CvRepository $cvs,
        private Clock $clock,
    ) {}

    /**
     * @throws WorkflowRejected
     */
    public function add(string $userId, string $name, ?string $note, ?CvFile $file): void
    {
        if (count($this->cvs->allOfUser($userId)) >= self::MAX_CVS) {
            throw new WorkflowRejected('You can keep at most '.self::MAX_CVS.' CVs. Remove one first.');
        }

        $this->save(new Cv((string) Str::uuid7(), $userId, $name, $note, null, null, null, null, $this->clock->now()->toDateTimeImmutable()), $name, $note, $file);
    }

    /**
     * @throws WorkflowItemNotFound
     * @throws WorkflowRejected
     */
    public function change(string $userId, string $id, string $name, ?string $note, ?CvFile $file): void
    {
        $cv = $this->cv($userId, $id);

        if ($file !== null && $cv->fileName !== null && $this->cvs->isUsed($userId, $id)) {
            throw new WorkflowRejected('This CV was already sent, so its file stays as it was. Add the new one as another version.');
        }

        $this->save($cv, $name, $note, $file);
    }

    /**
     * @return bool whether it is gone; false when it was sent before and is only no longer offered
     *
     * @throws WorkflowItemNotFound
     */
    public function remove(string $userId, string $id): bool
    {
        $cv = $this->cv($userId, $id);

        if ($this->cvs->isUsed($userId, $id)) {
            $this->cvs->save(new Cv($cv->id, $userId, $cv->name, $cv->note, $cv->fileName, $cv->fileSize, $cv->lastUsedAt, $this->clock->now()->toDateTimeImmutable(), $cv->createdAt), null);

            return false;
        }

        $this->cvs->delete($userId, $id);

        return true;
    }

    /**
     * @throws WorkflowItemNotFound
     */
    public function offerAgain(string $userId, string $id): void
    {
        $cv = $this->cv($userId, $id);

        $this->cvs->save(new Cv($cv->id, $userId, $cv->name, $cv->note, $cv->fileName, $cv->fileSize, $cv->lastUsedAt, null, $cv->createdAt), null);
    }

    /**
     * @throws WorkflowItemNotFound
     */
    public function file(string $userId, string $id): CvFile
    {
        return $this->cvs->file($userId, $id) ?? throw new WorkflowItemNotFound('That CV has no file.');
    }

    /**
     * @throws WorkflowRejected
     */
    private function save(Cv $cv, string $name, ?string $note, ?CvFile $file): void
    {
        if ($file !== null && ! str_starts_with($file->content, self::PDF_SIGNATURE)) {
            throw new WorkflowRejected('The file has to be a PDF.');
        }

        try {
            $this->cvs->save(new Cv(
                id: $cv->id,
                userId: $cv->userId,
                name: KitText::name($name),
                note: KitText::note($note),
                fileName: $file === null ? $cv->fileName : $this->fileName($file->name),
                fileSize: $file === null ? $cv->fileSize : strlen($file->content),
                lastUsedAt: $cv->lastUsedAt,
                retiredAt: $cv->retiredAt,
                createdAt: $cv->createdAt,
            ), $file);
        } catch (InvalidWorkflowInput $invalid) {
            throw new WorkflowRejected($invalid->getMessage(), previous: $invalid);
        }
    }

    /**
     * The uploaded name without anything that could act as a path or break a header.
     */
    private function fileName(string $name): string
    {
        $base = (string) preg_replace('/\.pdf$/i', '', (string) preg_replace('~[\x00-\x1F\x7F/\\\\%"]+~u', ' ', $name));

        return (trim(mb_substr($base, 0, 150)) ?: 'cv').'.pdf';
    }

    /**
     * @throws WorkflowItemNotFound
     */
    private function cv(string $userId, string $id): Cv
    {
        return $this->cvs->find($userId, $id) ?? throw new WorkflowItemNotFound('That CV was not found.');
    }
}
