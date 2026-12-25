<?php

namespace App\Modules\Listings\Domain;

/**
 * The company behind a normalized employer name, without its legal form:
 * boards publish the same company as "Rublon" and "RUBLON sp. z o.o.". The
 * result only links records (duplicates, blocks, repeated postings). It is
 * never an identity: two employers keep their own rows and names.
 *
 * Only forms at the end are removed, and never the whole name. Words that say
 * which company it is ("Polska", "Group") always stay. A change here needs a
 * migration that recalculates `match_name` on employers and employer_blocks.
 */
final readonly class EmployerLegalForm
{
    /**
     * Patterns over the output of EmployerNameNormalizer. The lazy prefix makes the longest one win.
     */
    private const FORMS = [
        'spolka z ograniczona odpowiedzialnoscia',
        '(?:prosta )?spolka akcyjna',
        'spolka komandytowo akcyjna',
        'spolka (?:komandytowa|jawna|partnerska|cywilna)',
        '(?:sp|spolka)[. ]?z ?o\.? ?o',
        'sp[. ]?[kjp]',
        's\.k\.a|p\.s\.a|psa',
        's\.? ?a|s\.[ck]',
        'gmbh(?: co\.? kg)?|ag|kg|se|ug',
        'ltd|limited|llp|plc',
        'inc|incorporated|corp|corporation|l\.?l\.?c',
        'b\.?v|n\.?v',
        's\.?r\.?o|a\.s|s\.?r\.?l|s\.p\.a|s\.?a\.?r\.?l|s\.?a\.?s',
        'ab|oy|aps',
    ];

    public function matchName(string $normalizedName): string
    {
        $pattern = '/^(.+?) (?:'.implode('|', self::FORMS).')$/u';

        while (preg_match($pattern, $normalizedName, $matches) === 1) {
            $normalizedName = $matches[1];
        }

        return $normalizedName;
    }
}
