<?php

namespace App\Modules\Listings\Domain;

/**
 * Whether an advertised amount is before or after tax. Ranges with a different
 * basis are never merged or compared (docs/05, section 5).
 */
enum TaxBasis: string
{
    case Gross = 'gross';
    case Net = 'net';
    case NetPlusVat = 'net_plus_vat';
    case Unspecified = 'unspecified';
}
