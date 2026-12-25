<?php

namespace App\Modules\Workflow\Infrastructure;

use App\Modules\Workflow\Application\Contracts\BlockedEmployers;
use App\Modules\Workflow\Application\Contracts\ClusterWorkflowReconciler;
use App\Modules\Workflow\Application\Contracts\CvRepository;
use App\Modules\Workflow\Application\Contracts\ExternalApplicationRepository;
use App\Modules\Workflow\Application\Contracts\FollowUpSettings;
use App\Modules\Workflow\Application\Contracts\JobNoteRepository;
use App\Modules\Workflow\Application\Contracts\JobStateRepository;
use App\Modules\Workflow\Application\Contracts\JobStatusReader;
use App\Modules\Workflow\Application\Contracts\JobTagRepository;
use App\Modules\Workflow\Application\Contracts\KeptAdRepository;
use App\Modules\Workflow\Application\Contracts\SavedAnswerRepository;
use App\Modules\Workflow\Application\ReconcileWorkflowOnClusterMerge;
use App\Modules\Workflow\Infrastructure\Persistence\DatabaseCvRepository;
use App\Modules\Workflow\Infrastructure\Persistence\DatabaseFollowUpSettings;
use App\Modules\Workflow\Infrastructure\Persistence\DatabaseKeptAdRepository;
use App\Modules\Workflow\Infrastructure\Persistence\DatabaseSavedAnswerRepository;
use App\Modules\Workflow\Infrastructure\Persistence\EloquentBlockedEmployers;
use App\Modules\Workflow\Infrastructure\Persistence\EloquentExternalApplicationRepository;
use App\Modules\Workflow\Infrastructure\Persistence\EloquentJobNoteRepository;
use App\Modules\Workflow\Infrastructure\Persistence\EloquentJobStateRepository;
use App\Modules\Workflow\Infrastructure\Persistence\EloquentJobTagRepository;
use Illuminate\Support\ServiceProvider;

/**
 * Wires the Workflow application contracts to their Eloquent implementations.
 * It carries no behaviour.
 */
final class WorkflowServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(BlockedEmployers::class, EloquentBlockedEmployers::class);
        $this->app->bind(FollowUpSettings::class, DatabaseFollowUpSettings::class);
        $this->app->bind(JobStateRepository::class, EloquentJobStateRepository::class);
        $this->app->bind(JobStatusReader::class, EloquentJobStateRepository::class);
        $this->app->bind(JobNoteRepository::class, EloquentJobNoteRepository::class);
        $this->app->bind(JobTagRepository::class, EloquentJobTagRepository::class);
        $this->app->bind(ClusterWorkflowReconciler::class, ReconcileWorkflowOnClusterMerge::class);
        $this->app->bind(ExternalApplicationRepository::class, EloquentExternalApplicationRepository::class);
        $this->app->bind(KeptAdRepository::class, DatabaseKeptAdRepository::class);
        $this->app->bind(SavedAnswerRepository::class, DatabaseSavedAnswerRepository::class);
        $this->app->bind(CvRepository::class, DatabaseCvRepository::class);
    }
}
