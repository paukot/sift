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

    /** ISO-8601 weekday numbers, 1 (Monday) to 7 (Sunday), held as a sorted list. */
    case Weekdays = 'weekdays';

    /** A local time of day in the 24-hour format `HH:MM`. */
    case TimeOfDay = 'time_of_day';

    /** An IANA timezone identifier such as Europe/Warsaw. */
    case Timezone = 'timezone';
}
