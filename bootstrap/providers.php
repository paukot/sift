<?php

use App\Modules\Ingestion\Infrastructure\IngestionServiceProvider;
use App\Modules\Notifications\Infrastructure\NotificationsServiceProvider;
use App\Modules\Sources\Infrastructure\SourcesServiceProvider;
use App\Modules\Summaries\Infrastructure\SummariesServiceProvider;
use App\Providers\AppServiceProvider;
use App\Providers\HorizonServiceProvider;
use App\Shared\SharedServiceProvider;

return [
    AppServiceProvider::class,
    SharedServiceProvider::class,
    SourcesServiceProvider::class,
    IngestionServiceProvider::class,
    SummariesServiceProvider::class,
    NotificationsServiceProvider::class,
    HorizonServiceProvider::class,
];
