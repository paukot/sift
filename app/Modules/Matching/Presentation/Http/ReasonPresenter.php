<?php

namespace App\Modules\Matching\Presentation\Http;

/**
 * Turns the reasons of an evaluation into display data. The stable reason code
 * is always kept next to its readable label, and evidence becomes plain text
 * entries, so no page has to format a nested value.
 */
final class ReasonPresenter
{
    /**
     * Labels for codes whose spelled-out form would not explain itself.
     * Every other code is shown as its words.
     */
    private const LABELS = [
        'REQUIRED_SKILL_OPTIONAL_ONLY' => 'Required skill is only nice-to-have in this offer',
        'STACK_FIT' => 'Share of the required stack your preset knows',
        'SALARY_NOT_CONSIDERED' => 'Salary is not considered by this preset',
    ];

    /**
     * @param  array{code: string, severity: string, component: string|null, evidence: array<string, mixed>}  $reason
     * @return array{code: string, label: string, severity: string, component: string|null, evidence: list<array{key: string, value: string}>}
     */
    public function reason(array $reason): array
    {
        return [
            'code' => $reason['code'],
            'label' => $this->label($reason['code']),
            'severity' => $reason['severity'],
            'component' => $reason['component'],
            'evidence' => $this->evidence($reason['evidence']),
        ];
    }

    public function label(string $code): string
    {
        return self::LABELS[$code] ?? ucfirst(strtolower(str_replace('_', ' ', $code)));
    }

    /**
     * @param  array<string, mixed>  $evidence
     * @return list<array{key: string, value: string}>
     */
    public function evidence(array $evidence): array
    {
        $entries = [];

        foreach ($evidence as $key => $value) {
            $entries[] = [
                'key' => (string) $key,
                'value' => match (true) {
                    $value === null => 'unknown',
                    is_array($value) => $value === [] ? 'none' : implode(', ', array_map(static fn (mixed $item): string => is_scalar($item) ? (string) $item : (json_encode($item) ?: ''), $value)),
                    is_bool($value) => $value ? 'yes' : 'no',
                    is_scalar($value) => (string) $value,
                    default => '',
                },
            ];
        }

        return $entries;
    }
}
