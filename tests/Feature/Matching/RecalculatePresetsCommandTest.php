<?php

namespace Tests\Feature\Matching;

use App\Models\User;
use App\Modules\Matching\Application\ActivatePresetVersion;
use App\Modules\Matching\Application\Contracts\PresetRepository;
use App\Modules\Matching\Application\CreatePreset;
use App\Modules\Matching\Application\Data\PresetVersion;
use App\Modules\Matching\Infrastructure\Jobs\RecalculatePresetVersionJob;
use DateTimeImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class RecalculatePresetsCommandTest extends TestCase
{
    use RefreshDatabase;

    private function activePreset(User $owner, string $name): PresetVersion
    {
        $version = $this->app->make(CreatePreset::class)($owner->tenant_id, $owner->id, [
            'name' => $name,
            'titleIncludeAny' => [$name],
            'unknownPolicies' => ['salary' => 'allow', 'seniority' => 'allow', 'workMode' => 'allow', 'contract' => 'allow', 'location' => 'allow'],
        ]);
        $this->app->make(ActivatePresetVersion::class)($version->presetId, $version->id);

        return $version;
    }

    public function test_every_active_version_of_an_enabled_preset_is_queued_once_at_one_evaluation_time(): void
    {
        $owner = User::factory()->create();
        $php = $this->activePreset($owner, 'PHP');
        $qa = $this->activePreset($owner, 'QA');
        $disabled = $this->activePreset($owner, 'Go');
        $this->app->make(PresetRepository::class)->setEnabled($disabled->presetId, false, new DateTimeImmutable);
        Queue::fake();

        $this->assertSame(0, Artisan::call('presets:recalculate'));
        $this->assertStringContainsString('Queued 2 active preset version(s) for recalculation.', Artisan::output());

        $queued = Queue::pushed(RecalculatePresetVersionJob::class);
        $this->assertEqualsCanonicalizing([$php->id, $qa->id], $queued->map(fn (RecalculatePresetVersionJob $job): string => $job->presetVersionId)->all());
        $this->assertCount(1, $queued->map(fn (RecalculatePresetVersionJob $job): string => $job->evaluatedAt)->unique());
    }

    public function test_with_no_active_preset_nothing_is_queued(): void
    {
        Queue::fake();

        $this->assertSame(0, Artisan::call('presets:recalculate'));

        Queue::assertNotPushed(RecalculatePresetVersionJob::class);
    }
}
