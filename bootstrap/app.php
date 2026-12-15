<?php

use App\Http\Middleware\HandleInertiaRequests;
use App\Modules\Ingestion\Presentation\Console\DispatchPendingFetchesCommand;
use App\Modules\Ingestion\Presentation\Console\FinalizeStuckRunsCommand;
use App\Modules\Ingestion\Presentation\Console\PollSourceCommand;
use App\Modules\Ingestion\Presentation\Console\PruneRawArtifactsCommand;
use App\Modules\Ingestion\Presentation\Console\ScheduleSourcePollsCommand;
use App\Modules\Sources\Presentation\Console\ProbeSourceCommand;
use App\Modules\Sources\Presentation\Console\PublishSourcePolicyCommand;
use App\Modules\Taxonomy\Presentation\Console\SyncTaxonomyCommand;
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
        PollSourceCommand::class,
        DispatchPendingFetchesCommand::class,
        FinalizeStuckRunsCommand::class,
        PruneRawArtifactsCommand::class,
        ScheduleSourcePollsCommand::class,
        ProbeSourceCommand::class,
        PublishSourcePolicyCommand::class,
        SyncTaxonomyCommand::class,
    ])
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->prepend(AssignCorrelationId::class);
        $middleware->web(append: [
            HandleInertiaRequests::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
