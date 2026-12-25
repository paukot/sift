<?php

namespace App\Modules\Workflow\Domain;

use DateTimeImmutable;
use DateTimeZone;

/**
 * What the user says about an application they made outside Sift, checked: the
 * company and title are there, a link is a web address, the application date is
 * not in the future and the stage is one an application can be at.
 */
final readonly class ExternalApplicationDetails
{
    public const MAX_NAME_LENGTH = 200;

    public const MAX_URL_LENGTH = 2048;

    public const MAX_CHANNEL_LENGTH = 60;

    public const MAX_ACTION_LENGTH = 200;

    public const MAX_NOTES_LENGTH = 5000;

    private function __construct(
        public string $company,
        public string $title,
        public ?string $url,
        public DateTimeImmutable $appliedOn,
        public JobStatus $status,
        public ?string $channel,
        public ?DateTimeImmutable $followUpOn,
        public ?string $nextAction,
        public ?string $notes,
        public ?string $cvId = null,
    ) {}

    /**
     * @param  DateTimeImmutable  $today  the latest date an application can carry
     *
     * @throws InvalidWorkflowInput
     */
    public static function from(
        string $company,
        string $title,
        ?string $url,
        string $appliedOn,
        string $status,
        ?string $channel,
        ?string $followUpOn,
        ?string $nextAction,
        ?string $notes,
        DateTimeImmutable $today,
        ?string $cvId = null,
    ): self {
        $applied = self::date($appliedOn, 'The application date');

        if ($applied->format('Y-m-d') > $today->format('Y-m-d')) {
            throw new InvalidWorkflowInput('The application date cannot be in the future.');
        }

        $followUp = self::optional($followUpOn, 10, 'The follow-up date');

        return new self(
            company: self::required($company, self::MAX_NAME_LENGTH, 'The company'),
            title: self::required($title, self::MAX_NAME_LENGTH, 'The title'),
            url: self::url($url),
            appliedOn: $applied,
            status: self::stage($status),
            channel: self::optional($channel, self::MAX_CHANNEL_LENGTH, 'The channel'),
            followUpOn: $followUp === null ? null : self::date($followUp, 'The follow-up date'),
            nextAction: self::optional($nextAction, self::MAX_ACTION_LENGTH, 'The next action'),
            notes: self::optional($notes, self::MAX_NOTES_LENGTH, 'The notes'),
            cvId: $cvId,
        );
    }

    /**
     * The stored values as they are, without checking them again.
     */
    public static function stored(
        string $company,
        string $title,
        ?string $url,
        DateTimeImmutable $appliedOn,
        JobStatus $status,
        ?string $channel,
        ?DateTimeImmutable $followUpOn,
        ?string $nextAction,
        ?string $notes,
        ?string $cvId = null,
    ): self {
        return new self($company, $title, $url, $appliedOn, $status, $channel, $followUpOn, $nextAction, $notes, $cvId);
    }

    /**
     * The same application at another stage. Any stage can follow any other:
     * the record is the user's own, and they may be correcting it.
     *
     * @throws InvalidWorkflowInput
     */
    public function atStage(string $status): self
    {
        return new self($this->company, $this->title, $this->url, $this->appliedOn, self::stage($status), $this->channel, $this->followUpOn, $this->nextAction, $this->notes, $this->cvId);
    }

    /**
     * The same application with another follow-up, or none.
     *
     * @throws InvalidWorkflowInput
     */
    public function withFollowUp(?string $on, ?string $nextAction): self
    {
        $date = self::optional($on, 10, 'The follow-up date');

        return new self(
            $this->company, $this->title, $this->url, $this->appliedOn, $this->status, $this->channel,
            $date === null ? null : self::date($date, 'The follow-up date'),
            self::optional($nextAction, self::MAX_ACTION_LENGTH, 'The next action'),
            $this->notes,
            $this->cvId,
        );
    }

    private static function stage(string $status): JobStatus
    {
        $stage = JobStatus::tryFrom($status);

        if ($stage === null || ! in_array($stage, JobStatus::applicationStages(), true)) {
            throw new InvalidWorkflowInput('That is not a stage an application can be at.');
        }

        return $stage;
    }

    private static function required(string $value, int $max, string $name): string
    {
        return self::optional($value, $max, $name) ?? throw new InvalidWorkflowInput($name.' is needed.');
    }

    private static function optional(?string $value, int $max, string $name): ?string
    {
        $value = $value === null ? '' : trim($value);

        if ($value === '') {
            return null;
        }

        if (mb_strlen($value) > $max) {
            throw new InvalidWorkflowInput("{$name} can be at most {$max} characters.");
        }

        return $value;
    }

    private static function url(?string $url): ?string
    {
        $url = self::optional($url, self::MAX_URL_LENGTH, 'The link');

        if ($url !== null && (! in_array(strtolower((string) parse_url($url, PHP_URL_SCHEME)), ['http', 'https'], true) || filter_var($url, FILTER_VALIDATE_URL) === false)) {
            throw new InvalidWorkflowInput('The link has to be an http or https address.');
        }

        return $url;
    }

    private static function date(string $value, string $name): DateTimeImmutable
    {
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value, new DateTimeZone('UTC'));

        if ($date === false || $date->format('Y-m-d') !== $value) {
            throw new InvalidWorkflowInput($name.' is not a valid date.');
        }

        return $date;
    }
}
