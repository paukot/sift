<?php

namespace App\Modules\Matching\Presentation\Http;

use App\Modules\Matching\Application\Data\PresetDetail;
use App\Modules\Matching\Application\Data\PresetOverview;
use App\Modules\Matching\Application\Data\PresetPreview;
use App\Modules\Matching\Application\Data\PresetVersion;
use App\Modules\Matching\Application\Data\PreviewSample;
use App\Modules\Matching\Application\PresetTermOptions;
use DateTimeImmutable;
use DateTimeZone;

/**
 * Turns preset read models into typed Inertia page props. Every judgement the
 * pages show, such as a rollback or a zero-match warning, is made here and not
 * in the browser. Times are UTC ISO 8601 strings.
 */
final class PresetPresenter
{
    public function __construct(private readonly ReasonPresenter $reasons) {}

    /** A preview that would have sent more alerts than this in a week gets a noise warning. */
    private const NOISY_ALERTS_PER_WEEK = 15;

    /** A preview that selects more than this share of at least `BROAD_MIN_LISTINGS` listings gets a breadth warning. */
    private const BROAD_SHARE_PERCENT = 90;

    private const BROAD_MIN_LISTINGS = 10;

    /**
     * @param  list<PresetOverview>  $overviews  archived presets included
     * @return array<string, mixed>
     */
    public function index(array $overviews, bool $showArchived): array
    {
        $archived = count(array_filter($overviews, static fn (PresetOverview $overview): bool => $overview->preset->isArchived()));
        $shown = $showArchived ? $overviews : array_values(array_filter($overviews, static fn (PresetOverview $overview): bool => ! $overview->preset->isArchived()));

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
                'archivedAt' => $this->time($overview->preset->archivedAt),
                'urls' => [
                    'show' => route('presets.show', $overview->preset->id, absolute: false),
                    ...$this->actionUrls($overview->preset->id),
                ],
            ], $shown),
            'showArchived' => $showArchived,
            'archivedCount' => $archived,
            'urls' => ['create' => route('presets.create', absolute: false), 'index' => route('presets.index', absolute: false)],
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
                'archivedAt' => $this->time($detail->preset->archivedAt),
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
                'export' => route('presets.export', $presetId, absolute: false),
                ...$this->actionUrls($presetId),
            ],
        ];
    }

    /**
     * The form for a new preset.
     *
     * @param  array<string, mixed>  $starter  the canonical document to start from
     * @param  array<string, mixed>  $options  the values the form offers
     * @return array<string, mixed>
     */
    public function createForm(array $starter, array $options): array
    {
        return [
            'mode' => 'create',
            'preset' => null,
            'baseVersion' => null,
            'configuration' => $this->json($starter),
            'addedSkill' => null,
            'defaults' => ['priority' => 100, 'description' => ''],
            'options' => $options,
            'urls' => [
                'submit' => route('presets.store', absolute: false),
                'preview' => route('presets.preview', absolute: false),
                'cancel' => route('presets.index', absolute: false),
                'terms' => $this->termUrls(),
            ],
        ];
    }

    /**
     * The form that edits a preset, starting from one of its versions.
     *
     * @param  array<string, mixed>  $options  the values the form offers
     * @param  array{name: string, document: array<string, mixed>}|null  $added  that version with a skill already added
     * @return array<string, mixed>
     */
    public function versionForm(PresetDetail $detail, PresetVersion $base, array $options, ?array $added = null): array
    {
        $presetId = $detail->preset->id;

        return [
            'mode' => 'version',
            'preset' => ['id' => $presetId, 'name' => $detail->preset->name],
            'baseVersion' => $base->version,
            'configuration' => $this->json($added['document'] ?? $base->configuration->toCanonicalArray()),
            'addedSkill' => $added['name'] ?? null,
            'defaults' => ['priority' => $detail->preset->priority, 'description' => $detail->preset->description ?? ''],
            'options' => $options,
            'urls' => [
                'submit' => route('presets.update', $presetId, absolute: false),
                'preview' => route('presets.preview', absolute: false),
                'cancel' => route('presets.show', $presetId, absolute: false),
                'terms' => $this->termUrls(),
            ],
        ];
    }

    /**
     * @return array{edit: string, enabled: string, duplicate: string, archive: string}
     */
    private function actionUrls(string $presetId): array
    {
        return [
            'edit' => route('presets.versions.create', $presetId, absolute: false),
            'enabled' => route('presets.enabled.update', $presetId, absolute: false),
            'duplicate' => route('presets.duplicate', $presetId, absolute: false),
            'archive' => route('presets.destroy', $presetId, absolute: false),
        ];
    }

    /**
     * @return array<string, string>
     */
    private function termUrls(): array
    {
        $urls = [];

        foreach (PresetTermOptions::TYPES as $type) {
            $urls[$type] = route('presets.terms', $type, absolute: false);
        }

        return $urls;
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
                fn (string $code, int $count): array => ['code' => $code, 'label' => $this->reasons->label($code), 'count' => $count],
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
            'reasons' => array_map(fn ($reason): array => $this->reasons->reason($reason->toArray()), $sample->result->reasons),
        ];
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
