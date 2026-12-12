<?php

namespace App\Modules\Ingestion\Domain;

/**
 * What a finished (`done`) fetch task left behind. Created, Changed and
 * Unchanged are the observation outcomes of the detail fetch; Replayed means
 * the same run had already recorded that detail observation (it is not counted
 * again); Unavailable means the board answered 404 or 410 for the page.
 */
enum FetchTaskOutcome: string
{
    case Created = 'created';
    case Changed = 'changed';
    case Unchanged = 'unchanged';
    case Replayed = 'replayed';
    case Unavailable = 'unavailable';
}
