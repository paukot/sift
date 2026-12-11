<?php

namespace App\Modules\Listings\Domain;

/**
 * How strongly a listing asks for a term. A board that does not say reports
 * `mentioned`; nothing is promoted to `required` by guessing.
 */
enum TermRequirement: string
{
    case Required = 'required';
    case Preferred = 'preferred';
    case Optional = 'optional';
    case Mentioned = 'mentioned';
    case Excluded = 'excluded';
}
