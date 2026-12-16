<?php

namespace App\Modules\Summaries\Application\Data;

use DateTimeZone;

/**
 * What the vacancy page shows as the summary of one listing: the AI output, or
 * the start of the source's own description while Gemini is not set up. It
 * crosses into the page as plain values (`toArray()`), like the user's
 * workflow does.
 */
final readonly class ListingSummaryView
{
    public const READY = 'ready';

    public const PENDING = 'pending';

    public const FAILED = 'failed';

    public const AVAILABLE = 'available';

    public const BLOCKED = 'blocked';

    public const EXCERPT = 'excerpt';

    /** Fact lists of the output schema and the heading each is shown under. */
    private const SECTIONS = [
        'responsibilities' => 'Responsibilities',
        'mustHaveSkills' => 'Must have',
        'niceToHaveSkills' => 'Nice to have',
        'domain' => 'Domain',
        'teamContext' => 'Team',
        'languageRequirements' => 'Languages',
        'workArrangement' => 'Work arrangement',
        'compensationFacts' => 'Compensation',
        'recruitmentProcess' => 'Recruitment process',
        'benefits' => 'Benefits',
    ];

    /** Fields that hold one optional fact, by the key of its value. */
    private const SINGLE_FACTS = ['domain' => 'value', 'workArrangement' => 'text'];

    /**
     * @param  array<string, string>  $evidenceLines  input line text by evidence id, empty when the input has changed since
     */
    public function __construct(
        public string $state,
        public ?string $message = null,
        public ?StoredSummary $summary = null,
        public array $evidenceLines = [],
        public ?string $excerpt = null,
    ) {}

    /**
     * Each claim travels with the input line it cites, so the reader can check
     * it without trusting the model.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $summary = $this->summary;

        return [
            'state' => $this->state,
            'message' => $this->message,
            'excerpt' => $this->excerpt,
            'summary' => $summary === null ? null : [
                'text' => $summary->output['summary'],
                'confidence' => $summary->output['confidence'],
                'provider' => $summary->provider,
                'model' => $summary->model,
                'promptVersion' => $summary->promptVersion,
                'generatedAt' => $summary->generatedAt->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z'),
                'sections' => $this->sections($summary->output),
                'concerns' => $summary->output['concernsOrAmbiguities'],
                'questions' => $summary->output['questionsToAsk'],
                'unsupported' => $summary->output['unsupportedFields'],
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $output  validated against the summary schema
     * @return list<array{title: string, items: list<array{text: string, evidence: list<array{id: string, line: string|null}>}>}>
     */
    private function sections(array $output): array
    {
        $sections = [];

        foreach (self::SECTIONS as $field => $title) {
            /** @var array<array-key, mixed> $value */
            $value = $output[$field];
            $valueKey = self::SINGLE_FACTS[$field] ?? null;
            /** @var list<array<string, mixed>> $facts */
            $facts = $valueKey === null ? $value : ($value[$valueKey] === null ? [] : [$value]);
            $items = [];

            foreach ($facts as $fact) {
                /** @var list<string> $ids */
                $ids = $fact['evidence'];
                $items[] = [
                    'text' => (string) $fact[$valueKey ?? 'text'],
                    'evidence' => array_map(fn (string $id): array => ['id' => $id, 'line' => $this->evidenceLines[$id] ?? null], $ids),
                ];
            }

            if ($items !== []) {
                $sections[] = ['title' => $title, 'items' => $items];
            }
        }

        return $sections;
    }
}
