<?php

namespace Tests\Unit\Listings;

use App\Modules\Listings\Domain\EmployerLegalForm;
use App\Modules\Taxonomy\Domain\TextNormalizer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class EmployerLegalFormTest extends TestCase
{
    #[DataProvider('companies')]
    public function test_trailing_legal_forms_are_left_out_of_the_match_name(string $published, string $expected): void
    {
        $this->assertSame($expected, (new EmployerLegalForm)->matchName((new TextNormalizer)->forMatching($published)));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function companies(): iterable
    {
        yield 'no legal form' => ['Rublon', 'rublon'];
        yield 'sp. z o.o.' => ['Rublon sp. z o.o.', 'rublon'];
        yield 'spaced capitals' => ['PSE INNOWACJE SP Z O O', 'pse innowacje'];
        yield 'no space inside' => ['Optiveum Sp. z o. o.', 'optiveum'];
        yield 'glued dots' => ['Optiveum Sp.z o.o.', 'optiveum'];
        yield 'written out' => ['Silky Coders Spółka z ograniczoną odpowiedzialnością', 'silky coders'];
        yield 'two forms' => ['Britenet Sp. z o.o. Sp. k.', 'britenet'];
        yield 'limited partnership written out' => ['Britenet spółka z o.o. spółka komandytowa', 'britenet'];
        yield 'S.A.' => ['Comarch S.A.', 'comarch'];
        yield 'SA' => ['Comarch SA', 'comarch'];
        yield 'spółka akcyjna' => ['Asseco Poland Spółka Akcyjna', 'asseco poland'];
        yield 'prosta spółka akcyjna' => ['Scalo Prosta Spółka Akcyjna', 'scalo'];
        yield 'GmbH' => ['Scalable GmbH', 'scalable'];
        yield 'GmbH & Co. KG' => ['Scalable GmbH & Co. KG', 'scalable'];
        yield 'Ltd' => ['Acme, Ltd.', 'acme'];
        yield 'Inc' => ['Acme Inc.', 'acme'];
        yield 'LLC' => ['Acme LLC', 'acme'];
        yield 'B.V.' => ['Acme B.V.', 'acme'];
        yield 'country stays' => ['Sii Polska', 'sii polska'];
        yield 'country before the form stays' => ['Sii Polska sp. z o.o.', 'sii polska'];
        yield 'a form in the middle stays' => ['Inc Research Poland', 'inc research poland'];
        yield 'nothing but a form' => ['S.A.', 's.a'];
        yield 'nothing but a long form' => ['Sp. z o.o.', 'sp z o.o'];
        yield 'nothing but two forms' => ['Sp. z o.o. Sp. k.', 'sp z o.o'];
        yield 'empty' => ['', ''];
    }
}
