<?php

namespace Tests\Unit\Workflow;

use App\Modules\Workflow\Domain\InvalidJobTransition;
use App\Modules\Workflow\Domain\InvalidWorkflowInput;
use App\Modules\Workflow\Domain\JobState;
use App\Modules\Workflow\Domain\JobStatus;
use App\Modules\Workflow\Domain\NoteText;
use App\Modules\Workflow\Domain\TagName;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class JobStateTest extends TestCase
{
    private const T0 = '2026-12-11 12:00:00';

    private const T1 = '2026-12-12 09:30:00';

    private const T2 = '2026-12-13 18:00:00';

    private function untouched(): JobState
    {
        return JobState::untouched('state-1', 'user-1', 'cluster-1', new DateTimeImmutable(self::T0));
    }

    private function at(string $time): DateTimeImmutable
    {
        return new DateTimeImmutable($time);
    }

    public function test_a_vacancy_nobody_touched_is_new_and_has_no_dates(): void
    {
        $state = $this->untouched();

        $this->assertSame(JobStatus::New, $state->status);
        $this->assertNull($state->savedAt);
        $this->assertNull($state->appliedAt);
        $this->assertNull($state->followUpOn);
    }

    /**
     * @return array<string, array{JobStatus, JobStatus, bool}>
     */
    public static function moves(): array
    {
        return [
            'new to seen' => [JobStatus::New, JobStatus::Seen, true],
            'new straight to applied' => [JobStatus::New, JobStatus::Applied, true],
            'seen to saved' => [JobStatus::Seen, JobStatus::Saved, true],
            'saved to shortlisted' => [JobStatus::Saved, JobStatus::Shortlisted, true],
            'shortlisted to applied' => [JobStatus::Shortlisted, JobStatus::Applied, true],
            'applied to interviewing' => [JobStatus::Applied, JobStatus::Interviewing, true],
            'interviewing to offer' => [JobStatus::Interviewing, JobStatus::Offer, true],
            'offer to withdrawn' => [JobStatus::Offer, JobStatus::Withdrawn, true],
            'rejected to archived' => [JobStatus::Rejected, JobStatus::Archived, true],
            'saved to dismissed' => [JobStatus::Saved, JobStatus::Dismissed, true],
            'applied cannot be dismissed' => [JobStatus::Applied, JobStatus::Dismissed, false],
            'saved cannot go back to seen' => [JobStatus::Saved, JobStatus::Seen, false],
            'nothing becomes new again' => [JobStatus::Seen, JobStatus::New, false],
            'interviewing cannot go back to applied' => [JobStatus::Interviewing, JobStatus::Applied, false],
            'rejected cannot become offer' => [JobStatus::Rejected, JobStatus::Offer, false],
            'a status cannot move to itself' => [JobStatus::Saved, JobStatus::Saved, false],
            'dismissed leaves only by restore' => [JobStatus::Dismissed, JobStatus::Saved, false],
            'archived leaves only by restore' => [JobStatus::Archived, JobStatus::Seen, false],
            'dismissed cannot be archived' => [JobStatus::Dismissed, JobStatus::Archived, false],
        ];
    }

    #[DataProvider('moves')]
    public function test_the_transition_rules(JobStatus $from, JobStatus $to, bool $allowed): void
    {
        $this->assertSame($allowed, $from->canMoveTo($to));
    }

    public function test_every_status_but_the_holding_ones_can_reach_archived_without_a_restore(): void
    {
        foreach (JobStatus::cases() as $status) {
            $this->assertSame(
                ! in_array($status, [JobStatus::Archived, JobStatus::Dismissed], true),
                $status->canMoveTo(JobStatus::Archived),
                $status->value,
            );
        }
    }

    public function test_an_illegal_move_throws_and_names_both_statuses(): void
    {
        $applied = $this->untouched()->transitionedTo(JobStatus::Applied, $this->at(self::T1));

        $this->expectException(InvalidJobTransition::class);
        $this->expectExceptionMessage('A vacancy that is applied cannot become dismissed.');

        $applied->transitionedTo(JobStatus::Dismissed, $this->at(self::T2));
    }

    public function test_a_holding_state_tells_the_user_to_restore_first(): void
    {
        $dismissed = $this->untouched()->transitionedTo(JobStatus::Dismissed, $this->at(self::T1));

        $this->expectExceptionMessage('restore it first');

        $dismissed->transitionedTo(JobStatus::Saved, $this->at(self::T2));
    }

    public function test_saving_stamps_the_first_time_only(): void
    {
        $saved = $this->untouched()->transitionedTo(JobStatus::Saved, $this->at(self::T1));
        $this->assertEquals($this->at(self::T1), $saved->savedAt);

        $later = $saved->transitionedTo(JobStatus::Dismissed, $this->at(self::T2))->restoredTo(JobStatus::Saved, $this->at(self::T2));
        $this->assertEquals($this->at(self::T1), $later->savedAt);
    }

    public function test_applying_records_the_date_and_the_source_listing(): void
    {
        $applied = $this->untouched()->transitionedTo(JobStatus::Applied, $this->at(self::T2), $this->at('2026-12-10 00:00:00'), 'listing-9');

        $this->assertEquals($this->at('2026-12-10 00:00:00'), $applied->appliedAt);
        $this->assertSame('listing-9', $applied->appliedListingId);
        $this->assertEquals($this->at(self::T2), $applied->updatedAt);
    }

    public function test_applying_without_a_date_uses_the_time_of_the_move(): void
    {
        $applied = $this->untouched()->transitionedTo(JobStatus::Applied, $this->at(self::T1));

        $this->assertEquals($this->at(self::T1), $applied->appliedAt);
        $this->assertNull($applied->appliedListingId);
    }

    public function test_later_moves_keep_the_application_facts(): void
    {
        $applied = $this->untouched()->transitionedTo(JobStatus::Applied, $this->at(self::T1), null, 'listing-9');
        $rejected = $applied->transitionedTo(JobStatus::Rejected, $this->at(self::T2));

        $this->assertEquals($this->at(self::T1), $rejected->appliedAt);
        $this->assertSame('listing-9', $rejected->appliedListingId);
    }

    public function test_restoring_returns_the_previous_status_and_clears_only_its_own_holding_date(): void
    {
        $rejected = $this->untouched()
            ->transitionedTo(JobStatus::Applied, $this->at(self::T0))
            ->transitionedTo(JobStatus::Rejected, $this->at(self::T1));
        $archived = $rejected->transitionedTo(JobStatus::Archived, $this->at(self::T2));
        $this->assertEquals($this->at(self::T2), $archived->archivedAt);

        $restored = $archived->restoredTo(JobStatus::Rejected, $this->at('2026-12-14 08:00:00'));

        $this->assertSame(JobStatus::Rejected, $restored->status);
        $this->assertNull($restored->archivedAt);
        $this->assertEquals($this->at(self::T0), $restored->appliedAt);
    }

    public function test_only_a_holding_state_can_be_restored_and_never_into_another_one(): void
    {
        try {
            $this->untouched()->restoredTo(JobStatus::New, $this->at(self::T1));
            $this->fail('A vacancy that is not dismissed or archived cannot be restored.');
        } catch (InvalidJobTransition $invalid) {
            $this->assertStringContainsString('nothing to restore', $invalid->getMessage());
        }

        $dismissed = $this->untouched()->transitionedTo(JobStatus::Dismissed, $this->at(self::T1));

        $this->expectException(InvalidJobTransition::class);

        $dismissed->restoredTo(JobStatus::Archived, $this->at(self::T2));
    }

    public function test_the_follow_up_is_set_changed_and_cleared_without_touching_the_status(): void
    {
        $saved = $this->untouched()->transitionedTo(JobStatus::Saved, $this->at(self::T1));

        $scheduled = $saved->withFollowUp($this->at('2026-12-20 00:00:00'), 'Email the recruiter', $this->at(self::T2));
        $this->assertSame(JobStatus::Saved, $scheduled->status);
        $this->assertEquals($this->at('2026-12-20 00:00:00'), $scheduled->followUpOn);
        $this->assertSame('Email the recruiter', $scheduled->nextAction);
        $this->assertEquals($this->at(self::T1), $scheduled->savedAt);

        $cleared = $scheduled->withFollowUp(null, null, $this->at(self::T2));
        $this->assertNull($cleared->followUpOn);
        $this->assertNull($cleared->nextAction);
    }

    public function test_a_status_change_keeps_the_follow_up(): void
    {
        $scheduled = $this->untouched()->withFollowUp($this->at('2026-12-20 00:00:00'), 'Call back', $this->at(self::T1));

        $moved = $scheduled->transitionedTo(JobStatus::Applied, $this->at(self::T2));

        $this->assertEquals($this->at('2026-12-20 00:00:00'), $moved->followUpOn);
        $this->assertSame('Call back', $moved->nextAction);
    }

    public function test_only_dismissed_and_archived_are_hidden_by_default(): void
    {
        $this->assertSame(['dismissed', 'archived'], JobStatus::hiddenByDefault());

        foreach (JobStatus::cases() as $status) {
            $this->assertSame(in_array($status->value, JobStatus::hiddenByDefault(), true), $status->isHolding(), $status->value);
        }
    }

    public function test_a_tag_name_is_trimmed_collapsed_and_compared_without_case(): void
    {
        $tag = TagName::from("  Remote   First \t");

        $this->assertSame('Remote First', $tag->display);
        $this->assertSame('remote first', $tag->key);
        $this->assertSame(TagName::from('REMOTE FIRST')->key, $tag->key);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function badTags(): array
    {
        return [
            'empty' => [''],
            'blank' => ["  \n "],
            'too long' => [str_repeat('a', 41)],
            'control character' => ["bad\x07tag"],
        ];
    }

    #[DataProvider('badTags')]
    public function test_a_bad_tag_name_is_refused(string $name): void
    {
        $this->expectException(InvalidWorkflowInput::class);

        TagName::from($name);
    }

    public function test_a_tag_of_exactly_the_longest_length_is_accepted(): void
    {
        $this->assertSame(40, mb_strlen(TagName::from(str_repeat('ż', 40))->display));
    }

    public function test_a_note_is_trimmed_and_keeps_its_line_breaks(): void
    {
        $this->assertSame("first\n\nsecond", NoteText::from("  first\r\n\r\nsecond \n")->value);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function badNotes(): array
    {
        return [
            'empty' => [''],
            'blank' => ["\n  \n"],
            'too long' => [str_repeat('a', 5001)],
            'control character' => ["bad\x00note"],
        ];
    }

    #[DataProvider('badNotes')]
    public function test_a_bad_note_is_refused(string $text): void
    {
        $this->expectException(InvalidWorkflowInput::class);

        NoteText::from($text);
    }
}
