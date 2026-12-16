<?php

namespace App\Modules\Settings\Domain;

enum SettingType: string
{
    /** A list of search terms, typed comma separated. */
    case Terms = 'terms';

    case Integer = 'integer';

    case Text = 'text';

    /** Stored encrypted and never sent back to the browser. */
    case Secret = 'secret';

    case Toggle = 'toggle';

    /** Typed in US dollars, held in configuration as whole micro-dollars. */
    case Dollars = 'dollars';
}
