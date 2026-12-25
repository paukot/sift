<?php

use App\Console\Commands\CreateUserCommand;
use App\Http\Middleware\AddSecurityHeaders;
use App\Http\Middleware\HandleInertiaRequests;
use App\Modules\Analytics\Presentation\Console\BuildAnalyticsCommand;
use App\Modules\Analytics\Presentation\Console\RebuildAnalyticsCommand;
use App\Modules\Deduplication\Presentation\Console\BackfillClustersCommand;
use App\Modules\Deduplication\Presentation\Console\DedupScanCommand;
use App\Modules\Deduplication\Presentation\Console\DedupStatusCommand;
use App\Modules\Ingestion\Presentation\Console\DispatchPendingFetchesCommand;
use App\Modules\Ingestion\Presentation\Console\FinalizeStuckRunsCommand;
use App\Modules\Ingestion\Presentation\Console\PollSourceCommand;
use App\Modules\Ingestion\Presentation\Console\PruneRawArtifactsCommand;
use App\Modules\Ingestion\Presentation\Console\ScheduleSourcePollsCommand;
use App\Modules\Matching\Presentation\Console\AgeFeedCommand;
use App\Modules\Matching\Presentation\Console\InstallPresetTemplatesCommand;
use App\Modules\Matching\Presentation\Console\RebuildFeedCommand;
use App\Modules\Matching\Presentation\Console\RecalculatePresetsCommand;
use App\Modules\Notifications\Presentation\Console\BuildNotificationDigestsCommand;
use App\Modules\Notifications\Presentation\Console\DispatchDueNotificationsCommand;
use App\Modules\Operations\Presentation\Console\CreateBackupCommand;
use App\Modules\Operations\Presentation\Console\PreflightCommand;
use App\Modules\Operations\Presentation\Console\PurgeRetentionCommand;
use App\Modules\Operations\Presentation\Console\RevokeSourceCommand;
use App\Modules\Operations\Presentation\Console\VerifyBackupCommand;
use App\Modules\Settings\Presentation\Console\ImportEnvSettingsCommand;
use App\Modules\Settings\Presentation\Http\Middleware\ApplySettings;
use App\Modules\Sources\Presentation\Console\ProbeSourceCommand;
use App\Modules\Sources\Presentation\Console\PublishSourcePolicyCommand;
use App\Modules\Summaries\Presentation\Console\DispatchSummariesCommand;
use App\Modules\Taxonomy\Presentation\Console\SyncTaxonomyCommand;
use App\Modules\Workflow\Presentation\Console\ExportWorkflowCommand;
use App\Modules\Workflow\Presentation\Console\KeepAdsCommand;
use App\Shared\Observability\AssignCorrelationId;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withCommands([
        CreateUserCommand::class,
        PollSourceCommand::class,
        DispatchPendingFetchesCommand::class,
        FinalizeStuckRunsCommand::class,
        PruneRawArtifactsCommand::class,
        ScheduleSourcePollsCommand::class,
        ProbeSourceCommand::class,
        PublishSourcePolicyCommand::class,
        SyncTaxonomyCommand::class,
        InstallPresetTemplatesCommand::class,
        BackfillClustersCommand::class,
        DedupScanCommand::class,
        DedupStatusCommand::class,
        AgeFeedCommand::class,
        RebuildFeedCommand::class,
        RecalculatePresetsCommand::class,
        ExportWorkflowCommand::class,
        KeepAdsCommand::class,
        DispatchDueNotificationsCommand::class,
        BuildNotificationDigestsCommand::class,
        DispatchSummariesCommand::class,
        BuildAnalyticsCommand::class,
        RebuildAnalyticsCommand::class,
        PurgeRetentionCommand::class,
        RevokeSourceCommand::class,
        CreateBackupCommand::class,
        VerifyBackupCommand::class,
        PreflightCommand::class,
        ImportEnvSettingsCommand::class,
    ])
    ->withEvents(discover: [
        __DIR__.'/../app/Modules/Deduplication/Application/Listeners',
        __DIR__.'/../app/Modules/Matching/Application/Listeners',
        __DIR__.'/../app/Modules/Summaries/Application/Listeners',
    ])
    ->withMiddleware(function (Middleware $middleware): void {
        $rawProxies = (string) env('TRUSTED_PROXIES', '127.0.0.1,::1');
        $trustedProxies = array_values(array_filter(
            array_map(trim(...), explode(',', $rawProxies)),
            static fn (string $proxy): bool => $proxy !== '' && $proxy !== '*',
        ));

        $middleware->trustProxies(
            at: $trustedProxies !== [] ? $trustedProxies : ['127.0.0.1', '::1'],
            headers: Request::HEADER_X_FORWARDED_FOR
                | Request::HEADER_X_FORWARDED_HOST
                | Request::HEADER_X_FORWARDED_PORT
                | Request::HEADER_X_FORWARDED_PROTO,
        );
        $middleware->prepend(AssignCorrelationId::class);
        $middleware->append(AddSecurityHeaders::class);
        $middleware->web(append: [
            ApplySettings::class,
            HandleInertiaRequests::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Secrets typed on the settings page must not be flashed to the session on a validation error.
        $exceptions->dontFlash(['gemini_api_key', 'discord_bot_token']);
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
