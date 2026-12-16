<?php

namespace App\Modules\Deduplication\Application;

use RuntimeException;

/**
 * Thrown when a cluster merge, split or override is rejected by domain or
 * invariant checks (for example, stale candidate or splitting the sole member).
 */
final class DeduplicationRejected extends RuntimeException {}
