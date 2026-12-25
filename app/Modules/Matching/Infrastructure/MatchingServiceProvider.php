<?php

namespace App\Modules\Matching\Infrastructure;

use App\Modules\Matching\Application\Contracts\AgedEvaluationReader;
use App\Modules\Matching\Application\Contracts\CompanyActivityReader;
use App\Modules\Matching\Application\Contracts\EvaluationReader;
use App\Modules\Matching\Application\Contracts\EvaluationRepository;
use App\Modules\Matching\Application\Contracts\EvaluationScheduler;
use App\Modules\Matching\Application\Contracts\FeedLinkReader;
use App\Modules\Matching\Application\Contracts\FeedMatchReader;
use App\Modules\Matching\Application\Contracts\FeedProjectionRepository;
use App\Modules\Matching\Application\Contracts\FeedReader;
use App\Modules\Matching\Application\Contracts\FeedVisits;
use App\Modules\Matching\Application\Contracts\FeedWorkflowStatusWriter;
use App\Modules\Matching\Application\Contracts\PresetOwnerDirectory;
use App\Modules\Matching\Application\Contracts\PresetRepository;
use App\Modules\Matching\Application\Contracts\PresetTemplateSource;
use App\Modules\Matching\Infrastructure\Jobs\QueueEvaluationScheduler;
use App\Modules\Matching\Infrastructure\Persistence\CodePresetTemplateSource;
use App\Modules\Matching\Infrastructure\Persistence\DatabaseAgedEvaluationReader;
use App\Modules\Matching\Infrastructure\Persistence\DatabaseCompanyActivityReader;
use App\Modules\Matching\Infrastructure\Persistence\DatabaseFeedVisits;
use App\Modules\Matching\Infrastructure\Persistence\DatabasePresetOwnerDirectory;
use App\Modules\Matching\Infrastructure\Persistence\EloquentEvaluationReader;
use App\Modules\Matching\Infrastructure\Persistence\EloquentEvaluationRepository;
use App\Modules\Matching\Infrastructure\Persistence\EloquentFeedLinkReader;
use App\Modules\Matching\Infrastructure\Persistence\EloquentFeedMatchReader;
use App\Modules\Matching\Infrastructure\Persistence\EloquentFeedProjectionRepository;
use App\Modules\Matching\Infrastructure\Persistence\EloquentFeedReader;
use App\Modules\Matching\Infrastructure\Persistence\EloquentFeedWorkflowStatusWriter;
use App\Modules\Matching\Infrastructure\Persistence\EloquentPresetRepository;
use Illuminate\Support\ServiceProvider;

/**
 * Wires the Matching application contracts to their Eloquent implementations.
 * It carries no behaviour.
 */
final class MatchingServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(PresetRepository::class, EloquentPresetRepository::class);
        $this->app->bind(PresetTemplateSource::class, CodePresetTemplateSource::class);
        $this->app->bind(PresetOwnerDirectory::class, DatabasePresetOwnerDirectory::class);
        $this->app->bind(EvaluationRepository::class, EloquentEvaluationRepository::class);
        $this->app->bind(AgedEvaluationReader::class, DatabaseAgedEvaluationReader::class);
        $this->app->bind(CompanyActivityReader::class, DatabaseCompanyActivityReader::class);
        $this->app->bind(EvaluationReader::class, EloquentEvaluationReader::class);
        $this->app->bind(FeedMatchReader::class, EloquentFeedMatchReader::class);
        $this->app->bind(FeedProjectionRepository::class, EloquentFeedProjectionRepository::class);
        $this->app->bind(FeedReader::class, EloquentFeedReader::class);
        $this->app->bind(FeedLinkReader::class, EloquentFeedLinkReader::class);
        $this->app->bind(FeedVisits::class, DatabaseFeedVisits::class);
        $this->app->bind(FeedWorkflowStatusWriter::class, EloquentFeedWorkflowStatusWriter::class);
        $this->app->bind(EvaluationScheduler::class, QueueEvaluationScheduler::class);
    }
}
