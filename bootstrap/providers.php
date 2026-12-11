<?php

use App\Modules\Sources\Infrastructure\SourcesServiceProvider;
use App\Providers\AppServiceProvider;
use App\Providers\HorizonServiceProvider;
use App\Shared\SharedServiceProvider;

return [
    AppServiceProvider::class,
    SharedServiceProvider::class,
    SourcesServiceProvider::class,
    HorizonServiceProvider::class,
];
