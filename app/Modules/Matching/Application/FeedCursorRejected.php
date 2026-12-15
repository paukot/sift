<?php

namespace App\Modules\Matching\Application;

use RuntimeException;

/**
 * The page link in the URL is not one the feed issued, or is garbled.
 */
final class FeedCursorRejected extends RuntimeException {}
