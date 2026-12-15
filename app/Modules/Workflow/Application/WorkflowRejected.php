<?php

namespace App\Modules\Workflow\Application;

use RuntimeException;

/**
 * The workflow refused a change: an invalid transition, tag, note, date or
 * limit. The message says why and is safe to show to the user. It wraps the
 * domain exception so presentation depends on the application layer only.
 */
final class WorkflowRejected extends RuntimeException {}
