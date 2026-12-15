<?php

namespace App\Modules\Matching\Presentation\Http;

use App\Modules\Matching\Application\Data\PresetDetail;
use App\Modules\Matching\Application\Data\PresetOverview;
use App\Modules\Matching\Application\Data\PresetPreview;
use App\Modules\Matching\Application\Data\PresetVersion;
use App\Modules\Matching\Application\Data\PreviewSample;
use DateTimeImmutable;
use DateTimeZone;

/**
 * Turns preset read models into typed Inertia page props. Every judgement the
 * pages show, such as a rollback or a zero-match warning, is made here and not
 * in the browser. Times are UTC ISO 8601 strings.
 */
final class PresetPresenter
{
    /** A preview that would have sent more alerts than this in a week gets a noise warning. */
    private const NOISY_ALERTS_PER_WEEK = 15;

    /** A preview that selects more than this share of at least `BROAD_MIN_LISTINGS` listings gets a breadth warning. */
    private const BROAD_SHARE_PERCENT = 90;

    private const BROAD_MIN_LISTINGS = 10;

    /**
     * @param  list<PresetOverview>  $overviews
     * @return array<string, mixed>
     */
    public function index(array $overviews): array
    {
        return [
            'presets' => array_map(fn (PresetOverview $overview): array => [
                'id' => $overview->preset->id,
                'name' => $overview->preset->name,
                'description' => $overview->preset->description,
                'enabled' => $overview->preset->enabled,
                'priority' => $overview->preset->priority,
                'templateCode' => $overview->preset->templateCode,
                'activeVersion' => $overview->activeVersion === null ? null : [
                    'id' => $overview->activeVersion->id,
                    'version' => $overview->activeVersion->version,
                    'activatedAt' => $this->time($overview->activeVersion->activatedAt),
                ],
                'versionCount' => $overview->versionCount,
                'matchCount' => $overview->matchCount,
                'urls' => ['show' => route('presets.show', $overview->preset->id, absolute: false)],
            ], $overviews),
            'urls' => ['create' => route('presets.create', absolute: false)],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function show(PresetDetail $detail): array
    {
        $active = $detail->activeVersion();
        $presetId = $detail->preset->id;

        return [
            'preset' => [
                'id' => $presetId,
                'name' => $detail->preset->name,
                'description' => $detail->preset->description,
                'enabled' => $detail->preset->enabled,
                'priority' => $detail->preset->priority,
                'matchCount' => $detail->matchCount,
            ],
            'activeVersionId' => $detail->preset->activeVersionId,
            'versions' => array_map(fn (PresetVersion $version): array => [
                'id' => $version->id,
                'version' => $version->version,
                'shortHash' => substr($version->configurationHash, 0, 12),
                'createdAt' => $this->time($version->createdAt),
                'activatedAt' => $this->time($version->activatedAt),
                'isActive' => $version->id === $detail->preset->activeVersionId,
                'isRollback' => $active !== null && $version->version < $active->version,
                'summary' => $this->summary($version),
                'configurationJson' => $this->json($version->configuration->toCanonicalArray()),
                'urls' => [
                    'preview' => route('presets.versions.preview', [$presetId, $version->id], absolute: false),
                    'activate' => route('presets.versions.activate', [$presetId, $version->id], absolute: false),
                    'edit' => route('presets.versions.create', [$presetId, 'from' => $version->id], absolute: false),
                ],
            ], $detail->versions),
            'urls' => [
                'index' => route('presets.index', absolute: false),
                'newVersion' => route('presets.versions.create', $presetId, absolute: false),
            ],
        ];
    }

    /**
     * The form for a first version.
     *
     * @param  array<string, mixed>  $starter  the canonical document to start from
     * @return array<string, mixed>
     */
    public function createForm(array $starter): array
    {
        return [
            'mode' => 'create',
            'preset' => null,
            'baseVersion' => null,
            'configuration' => $this->json($starter),
            'defaults' => ['priority' => 100, 'description' => ''],
            'urls' => [
                'submit' => route('presets.store', absolute: false),
                'preview' => route('presets.preview', absolute: false),
                'cancel' => route('presets.index', absolute: false),
            ],
        ];
    }

    /**
     * The form for the next version of a preset, starting from a stored one.
     *
     * @return array<string, mixed>
     */
    public function versionForm(PresetDetail $detail, PresetVersion $base): array
    {
        $presetId = $detail->preset->id;

        return [
            'mode' => 'version',
            'preset' => ['id' => $presetId, 'name' => $detail->preset->name],
            'baseVersion' => $base->version,
            'configuration' => $this->json($base->configuration->toCanonicalArray()),
            'defaults' => ['priority' => $detail->preset->priority, 'description' => $detail->preset->description ?? ''],
            'urls' => [
                'submit' => route('presets.versions.store', $presetId, absolute: false),
                'preview' => route('presets.preview', absolute: false),
                'cancel' => route('presets.show', $presetId, absolute: false),
            ],
        ];
    }

    /**
     * The JSON body of a preview request.
     *
     * @return array<string, mixed>
     */
    public function preview(PresetPreview $preview): array
    {
        return [
            'evaluatedAt' => $this->time($preview->evaluatedAt),
            'evaluatedCount' => $preview->evaluatedCount,
            'eligibleCount' => $preview->eligibleCount,
            'excludedCount' => $preview->excludedCount,
            'alertEligibleCount' => $preview->alertEligibleCount,
            'alertsLastSevenDays' => $preview->alertsLastSevenDays,
            'eligibilityThreshold' => $preview->configuration->eligibilityThreshold,
            'notificationThreshold' => $preview->configuration->notificationThreshold,
            'warnings' => $this->warnings($preview),
            'exclusions' => array_map(
                fn (string $code, int $count): array => ['code' => $code, 'label' => $this->label($code), 'count' => $count],
                array_keys($preview->exclusionsByReason),
                array_values($preview->exclusionsByReason),
            ),
            'included' => array_map($this->sample(...), $preview->includedSamples),
            'excluded' => array_map($this->sample(...), $preview->excludedSamples),
        ];
    }

    /**
     * @return list<string>
     */
    private function warnings(PresetPreview $preview): array
    {
        $warnings = [];

        if ($preview->evaluatedCount === 0) {
            $warnings[] = 'There are no stored listings to evaluate yet, so this preview cannot say what the preset would select.';

            return $warnings;
        }

        if ($preview->hasNoMatches()) {
            $warnings[] = "This configuration selects none of the {$preview->evaluatedCount} stored listings. Check the most common exclusions before activating it.";
        }

        if (
            $preview->evaluatedCount >= self::BROAD_MIN_LISTINGS
            && $preview->eligibleCount * 100 > $preview->evaluatedCount * self::BROAD_SHARE_PERCENT
        ) {
            $warnings[] = "This configuration selects {$preview->eligibleCount} of {$preview->evaluatedCount} listings. It may be too broad to be a useful filter.";
        }

        if ($preview->alertsLastSevenDays > self::NOISY_ALERTS_PER_WEEK) {
            $warnings[] = "It would have raised {$preview->alertsLastSevenDays} alerts in the last 7 days. Raise the notification threshold to quieten it.";
        }

        return $warnings;
    }

    /**
     * @return array<string, mixed>
     */
    private function sample(PreviewSample $sample): array
    {
        return [
            'listingId' => $sample->listingId,
            'listingUrl' => route('listings.show', $sample->listingId, absolute: false),
            'title' => $sample->title,
            'employerName' => $sample->employerName,
            'sourceCode' => $sample->sourceCode,
            'firstSeenAt' => $this->time($sample->firstSeenAt),
            'score' => $sample->result->score,
            'eligible' => $sample->result->eligible,
            'components' => array_map(static fn ($component): array => [
                'component' => $component->component->value,
                'points' => $component->points,
                'maxPoints' => $component->maxPoints,
            ], $sample->result->components),
            'reasons' => array_map(fn ($reason): array => [
                'code' => $reason->code->value,
                'label' => $this->label($reason->code->value),
                'severity' => $reason->severity->value,
                'component' => $reason->component?->value,
                'evidence' => $this->evidence($reason->evidence),
            ], $sample->result->reasons),
        ];
    }

    /**
     * Evidence as readable text, one entry per key, so the browser never has to
     * format a nested value.
     *
     * @param  array<string, scalar|list<scalar>|null>  $evidence
     * @return list<array{key: string, value: string}>
     */
    private function evidence(array $evidence): array
    {
        $entries = [];

        foreach ($evidence as $key => $value) {
            $entries[] = [
                'key' => $key,
                'value' => match (true) {
                    $value === null => 'unknown',
                    is_array($value) => $value === [] ? 'none' : implode(', ', array_map(static fn (mixed $item): string => (string) $item, $value)),
                    is_bool($value) => $value ? 'yes' : 'no',
                    default => (string) $value,
                },
            ];
        }

        return $entries;
    }

    /**
     * @return array<string, mixed>
     */
    private function summary(PresetVersion $version): array
    {
        $configuration = $version->configuration;

        return [
            'name' => $configuration->name,
            'roles' => $configuration->roles,
            'requiredSkills' => [...$configuration->skills->requiredAll, ...$configuration->skills->requiredAny],
            'workModes' => $configuration->workModes,
            'eligibilityThreshold' => $configuration->eligibilityThreshold,
            'notificationThreshold' => $configuration->notificationThreshold,
        ];
    }

    private function label(string $code): string
    {
        return ucfirst(strtolower(str_replace('_', ' ', $code)));
    }

    /**
     * @param  array<string, mixed>  $document
     */
    private function json(array $document): string
    {
        return json_encode($document, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    private function time(?DateTimeImmutable $moment): ?string
    {
        return $moment?->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z');
    }
}
