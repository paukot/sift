<?php

namespace App\Modules\Operations\Application;

use RuntimeException;

/**
 * The admin asked for something the source policy does not allow. The message
 * explains why and is safe to show.
 */
final class SourceActionRefused extends RuntimeException {}
