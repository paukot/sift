<?php

use App\Modules\Analytics\Infrastructure\AnalyticsServiceProvider;
use App\Modules\Deduplication\Infrastructure\DeduplicationServiceProvider;
use App\Modules\Ingestion\Infrastructure\IngestionServiceProvider;
use App\Modules\Listings\Infrastructure\ListingsServiceProvider;
use App\Modules\Matching\Infrastructure\MatchingServiceProvider;
use App\Modules\Notifications\Infrastructure\NotificationsServiceProvider;
use App\Modules\Operations\Infrastructure\OperationsServiceProvider;
use App\Modules\Settings\Infrastructure\SettingsServiceProvider;
use App\Modules\Sources\Infrastructure\SourcesServiceProvider;
use App\Modules\Summaries\Infrastructure\SummariesServiceProvider;
use App\Modules\Taxonomy\Infrastructure\TaxonomyServiceProvider;
use App\Modules\Workflow\Infrastructure\WorkflowServiceProvider;
use App\Providers\AppServiceProvider;
use App\Providers\HorizonServiceProvider;
use App\Shared\SharedServiceProvider;

return [
    AppServiceProvider::class,
    SharedServiceProvider::class,
    SettingsServiceProvider::class,
    SourcesServiceProvider::class,
    IngestionServiceProvider::class,
    ListingsServiceProvider::class,
    TaxonomyServiceProvider::class,
    DeduplicationServiceProvider::class,
    MatchingServiceProvider::class,
    WorkflowServiceProvider::class,
    SummariesServiceProvider::class,
    AnalyticsServiceProvider::class,
    NotificationsServiceProvider::class,
    OperationsServiceProvider::class,
    HorizonServiceProvider::class,
];
