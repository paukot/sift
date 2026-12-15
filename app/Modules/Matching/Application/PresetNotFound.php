<?php

namespace App\Modules\Matching\Application;

use RuntimeException;

/**
 * The preset or version does not exist or belongs to someone else. The two are
 * deliberately not told apart.
 */
final class PresetNotFound extends RuntimeException {}
