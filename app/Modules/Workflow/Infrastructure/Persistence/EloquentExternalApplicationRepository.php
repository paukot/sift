<?php

namespace App\Modules\Workflow\Infrastructure\Persistence;

use App\Modules\Workflow\Application\Contracts\ExternalApplicationRepository;
use App\Modules\Workflow\Domain\ExternalApplication;
use App\Modules\Workflow\Domain\ExternalApplicationDetails;
use App\Modules\Workflow\Domain\JobStatus;
use App\Modules\Workflow\Infrastructure\Models\ExternalApplicationRecord;
use Carbon\CarbonImmutable;
use DateTimeImmutable;
use Illuminate\Support\Facades\DB;

final class EloquentExternalApplicationRepository implements ExternalApplicationRepository
{
    public function find(string $userId, string $id): ?ExternalApplication
    {
        $record = ExternalApplicationRecord::query()->where('user_id', $userId)->whereKey($id)->first();

        return $record === null ? null : $this->application($record);
    }

    public function allOfUser(string $userId): array
    {
        return array_values(ExternalApplicationRecord::query()
            ->where('user_id', $userId)
            ->orderBy('created_at')
            ->orderBy('id')
            ->get()
            ->map(fn (ExternalApplicationRecord $record): ExternalApplication => $this->application($record))
            ->all());
    }

    public function followUpsUntil(string $userId, DateTimeImmutable $day): array
    {
        return array_values(ExternalApplicationRecord::query()
            ->where('user_id', $userId)
            ->whereNotNull('follow_up_on')
            ->where('follow_up_on', '<=', $day->format('Y-m-d'))
            ->whereNotIn('status', JobStatus::withoutFollowUp())
            ->orderBy('follow_up_on')
            ->orderBy('id')
            ->get()
            ->map(fn (ExternalApplicationRecord $record): ExternalApplication => $this->application($record))
            ->all());
    }

    public function countByStatus(string $userId): array
    {
        $counts = [];

        foreach (DB::table('user_external_applications')->where('user_id', $userId)->groupBy('status')->selectRaw('status, count(*) as total')->get() as $row) {
            $counts[(string) $row->status] = (int) $row->total;
        }

        return $counts;
    }

    public function add(ExternalApplication $application): void
    {
        $record = new ExternalApplicationRecord(['user_id' => $application->userId, ...$this->columns($application)]);
        $record->id = $application->id;
        $record->created_at = CarbonImmutable::instance($application->createdAt);
        $record->updated_at = CarbonImmutable::instance($application->updatedAt);
        $record->save();
    }

    public function update(ExternalApplication $application): void
    {
        $record = ExternalApplicationRecord::query()->where('user_id', $application->userId)->whereKey($application->id)->first();

        if ($record === null) {
            return;
        }

        $record->fill($this->columns($application));
        $record->updated_at = CarbonImmutable::instance($application->updatedAt);
        $record->save();
    }

    public function delete(string $userId, string $id): bool
    {
        return ExternalApplicationRecord::query()->where('user_id', $userId)->whereKey($id)->delete() > 0;
    }

    /**
     * @return array<string, string|bool|null>
     */
    private function columns(ExternalApplication $application): array
    {
        $details = $application->details;

        return [
            'company' => $details->company,
            'title' => $details->title,
            'url' => $details->url,
            'applied_on' => $details->appliedOn->format('Y-m-d'),
            'status' => $details->status->value,
            'channel' => $details->channel,
            'follow_up_on' => $details->followUpOn?->format('Y-m-d'),
            'next_action' => $details->nextAction,
            'notes' => $details->notes,
            'cv_id' => $details->cvId,
            ...$this->interview($details->status),
        ];
    }

    /**
     * Whether the application got as far as an interview, which has to outlive
     * a later rejection. Back at Applied it starts over; a stage that says
     * nothing about it leaves it alone.
     *
     * @return array{had_interview?: bool}
     */
    private function interview(JobStatus $status): array
    {
        return match ($status) {
            JobStatus::Interviewing, JobStatus::Offer => ['had_interview' => true],
            JobStatus::Applied => ['had_interview' => false],
            default => [],
        };
    }

    private function application(ExternalApplicationRecord $record): ExternalApplication
    {
        return new ExternalApplication(
            id: $record->id,
            userId: $record->user_id,
            details: ExternalApplicationDetails::stored(
                company: $record->company,
                title: $record->title,
                url: $record->url,
                appliedOn: $record->applied_on,
                status: JobStatus::from($record->status),
                channel: $record->channel,
                followUpOn: $record->follow_up_on,
                nextAction: $record->next_action,
                notes: $record->notes,
                cvId: $record->cv_id,
            ),
            createdAt: $record->created_at,
            updatedAt: $record->updated_at,
        );
    }
}
