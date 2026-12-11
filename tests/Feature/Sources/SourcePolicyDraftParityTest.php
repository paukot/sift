<?php

namespace Tests\Feature\Sources;

use App\Modules\Sources\Application\GetEffectivePolicy;
use App\Modules\Sources\Domain\AllowedPath;
use App\Modules\Sources\Domain\SourcePolicy;
use DateTimeInterface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Yaml\Yaml;
use Tests\Support\OperatesSources;
use Tests\TestCase;

/**
 * The Phase 0 YAML drafts under documentation/source-policies are the reviewed
 * record; `SourceSeeder` is what the application runs. Nothing reads the YAML
 * at runtime, so this test is what keeps the two from drifting apart.
 */
class SourcePolicyDraftParityTest extends TestCase
{
    use OperatesSources, RefreshDatabase;

    /**
     * @return array<string, array{string}>
     */
    public static function boards(): array
    {
        return [
            'no_fluff_jobs' => ['no_fluff_jobs'],
            'just_join_it' => ['just_join_it'],
            'the_protocol' => ['the_protocol'],
            'bulldogjob' => ['bulldogjob'],
            'pracuj_pl' => ['pracuj_pl'],
        ];
    }

    #[DataProvider('boards')]
    public function test_the_seeded_policy_matches_the_yaml_draft(string $code): void
    {
        $this->freezeClockAt('2026-12-11 12:00:00');
        $this->seedSources();

        $draft = $this->draft($code);
        $policy = $this->app->make(GetEffectivePolicy::class)($code);

        $this->assertInstanceOf(SourcePolicy::class, $policy);
        $terms = $policy->terms;

        $this->assertSame($draft['source'], $policy->sourceCode);
        $this->assertSame($draft['name'], $this->source($code)->name);
        $this->assertSame($draft['base_url'], $this->source($code)->base_url);
        $this->assertSame($draft['status'], $terms->status->value);
        $this->assertSame($draft['acquisition_method'], $terms->acquisitionMethod);
        $this->assertSame($draft['allowed_hosts'], $terms->allowedHosts);
        $this->assertSame($draft['allowed_paths'], array_map(fn (AllowedPath $path): array => $path->toArray(), $terms->allowedPaths));
        $this->assertSame($draft['forbidden_paths'], $terms->forbiddenPaths);
        $this->assertSame($this->sorted($draft['robots_signals']), $this->sorted($terms->robotsSignals));

        $permissions = $draft['permissions'];
        $this->assertSame($permissions['automated_access'], $terms->permissions->automatedAccess);
        $this->assertSame($permissions['store_raw_body'], $terms->permissions->storeRawBody);
        $this->assertSame($permissions['store_description'], $terms->permissions->storeDescription);
        $this->assertSame($permissions['display_description_locally'], $terms->permissions->displayDescriptionLocally);
        $this->assertSame($permissions['third_party_ai'], $terms->permissions->thirdPartyAi);
        $this->assertSame(
            $this->sorted($permissions['store_metadata']),
            $this->sorted($terms->permissions->toArray()['metadata']),
        );

        $this->assertSame($draft['rate']['requests_per_minute'], $terms->requestsPerMinute);
        $this->assertSame($draft['rate']['max_concurrency'], $terms->maxConcurrency);
        $this->assertArrayHasKey('polling_window', $draft, 'Every draft states its polling window.');
        $this->assertSame(
            $this->sorted($draft['polling_window']),
            $this->sorted($terms->pollingWindow?->toArray() ?? []),
        );
        $this->assertSame($draft['retention']['raw_body_days'], $terms->rawBodyRetentionDays);
        $this->assertSame($draft['retention']['normalized_history_days'], $terms->normalizedHistoryRetentionDays);
        $this->assertSame($draft['attribution']['link_back_required'], $terms->linkBackRequired);
        $this->assertSame($draft['attribution']['show_source_name'], $terms->showSourceName);

        $this->assertSame($this->day($draft['robots_reviewed_at']), $terms->robotsReviewedAt?->format('Y-m-d'));
        $this->assertSame($this->day($draft['terms_reviewed_at']), $terms->termsReviewedAt?->format('Y-m-d'));
        $this->assertSame($this->day($draft['next_review_at']), $terms->nextReviewAt?->format('Y-m-d'));
        $this->assertSame($this->day($draft['effective_from']), $policy->effectiveFrom->format('Y-m-d'));
        $this->assertSame($draft['reviewer'], $terms->reviewer);
    }

    public function test_every_yaml_draft_has_a_seeded_board(): void
    {
        $files = array_map(
            static fn (string $path): string => basename($path, '.yaml'),
            glob(base_path('documentation/source-policies/*.yaml')) ?: [],
        );
        $cases = array_keys(self::boards());
        sort($files);
        sort($cases);

        $this->assertSame($cases, $files, 'A draft without a case here, or a board without a draft, means the two have drifted.');
    }

    /**
     * @return array<string, mixed>
     */
    private function draft(string $code): array
    {
        $parsed = Yaml::parseFile(base_path("documentation/source-policies/{$code}.yaml"), Yaml::PARSE_DATETIME);

        $this->assertIsArray($parsed);

        return $parsed;
    }

    private function day(mixed $value): ?string
    {
        return $value instanceof DateTimeInterface ? $value->format('Y-m-d') : null;
    }

    /**
     * @param  array<array-key, mixed>  $value
     * @return array<array-key, mixed>
     */
    private function sorted(array $value): array
    {
        foreach ($value as &$item) {
            if (is_array($item)) {
                $item = $this->sorted($item);
            }
        }

        unset($item);

        if (! array_is_list($value)) {
            ksort($value);
        }

        return $value;
    }
}
