<?php

namespace Tests\Feature\Taxonomy;

use App\Modules\Taxonomy\Application\Contracts\TaxonomyTermLookup;
use App\Modules\Taxonomy\Domain\TaxonomyType;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Str;
use Tests\TestCase;

class TaxonomyAncestorCodesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->assertSame(0, Artisan::call('taxonomy:sync'));
    }

    private function id(string $code): string
    {
        $id = app(TaxonomyTermLookup::class)->termId(TaxonomyType::Technology, $code);

        $this->assertNotNull($id);

        return $id;
    }

    public function test_a_child_term_lists_its_parent_chain_nearest_first(): void
    {
        $chains = app(TaxonomyTermLookup::class)->ancestorCodes([$this->id('php-8'), $this->id('laravel')]);

        $this->assertSame(['php'], $chains[$this->id('php-8')]);
        $this->assertSame(['php'], $chains[$this->id('laravel')]);
    }

    public function test_a_root_term_has_an_empty_chain(): void
    {
        $chains = app(TaxonomyTermLookup::class)->ancestorCodes([$this->id('php')]);

        $this->assertSame([$this->id('php') => []], $chains);
    }

    public function test_an_unknown_or_empty_id_is_left_out(): void
    {
        $lookup = app(TaxonomyTermLookup::class);

        $this->assertSame([], $lookup->ancestorCodes([]));
        $this->assertSame([], $lookup->ancestorCodes(['', (string) Str::uuid()]));
    }
}
