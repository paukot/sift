<?php

namespace Tests\Feature\Listings;

use App\Modules\Listings\Application\ApplyListingLifecycle;
use App\Modules\Listings\Application\Contracts\EmployerRepository;
use App\Modules\Listings\Application\Contracts\ListingReadRepository;
use App\Modules\Listings\Application\Contracts\ListingRepository;
use App\Modules\Listings\Application\Contracts\ObservationRepository;
use App\Modules\Listings\Application\Contracts\SnapshotRepository;
use App\Modules\Listings\Application\FindTrackedListings;
use App\Modules\Listings\Application\ListingDetailQuery;
use App\Modules\Listings\Application\ListingInspectionQuery;
use App\Modules\Listings\Application\RecordDiscoveryPresence;
use App\Modules\Listings\Application\RecordListingObservation;
use Tests\TestCase;

class ListingsBindingsTest extends TestCase
{
    public function test_every_listings_contract_and_service_resolves_from_the_container(): void
    {
        foreach ([
            ListingRepository::class,
            ListingReadRepository::class,
            ObservationRepository::class,
            SnapshotRepository::class,
            EmployerRepository::class,
            ListingInspectionQuery::class,
            ListingDetailQuery::class,
            RecordListingObservation::class,
            RecordDiscoveryPresence::class,
            FindTrackedListings::class,
            ApplyListingLifecycle::class,
        ] as $abstract) {
            $this->assertInstanceOf($abstract, $this->app->make($abstract));
        }
    }
}
