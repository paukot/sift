<?php

namespace App\Modules\Workflow\Application;

use RuntimeException;

/**
 * A vacancy, note or tag that does not exist or is not the user's.
 */
final class WorkflowItemNotFound extends RuntimeException {}
