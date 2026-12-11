<?php

namespace App\Modules\Taxonomy\Infrastructure;

use App\Modules\Taxonomy\Application\Contracts\DictionarySource;
use App\Modules\Taxonomy\Application\Contracts\NormalizesListingFacets;
use App\Modules\Taxonomy\Application\Contracts\TaxonomyDictionaryStore;
use App\Modules\Taxonomy\Application\Contracts\TaxonomyTermLookup;
use App\Modules\Taxonomy\Application\ListingFacetNormalizer;
use App\Modules\Taxonomy\Infrastructure\Persistence\CodeDictionarySource;
use App\Modules\Taxonomy\Infrastructure\Persistence\EloquentTaxonomyDictionaryStore;
use App\Modules\Taxonomy\Infrastructure\Persistence\EloquentTaxonomyTermLookup;
use Illuminate\Support\ServiceProvider;

/**
 * Wires the Taxonomy application contracts. The dictionary source and the term
 * lookup are singletons so each keeps its in-memory cache for the life of the
 * process (a queue worker loads the dictionary once).
 */
final class TaxonomyServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(DictionarySource::class, CodeDictionarySource::class);
        $this->app->singleton(TaxonomyTermLookup::class, EloquentTaxonomyTermLookup::class);
        $this->app->bind(TaxonomyDictionaryStore::class, EloquentTaxonomyDictionaryStore::class);
        $this->app->singleton(NormalizesListingFacets::class, ListingFacetNormalizer::class);
    }
}
