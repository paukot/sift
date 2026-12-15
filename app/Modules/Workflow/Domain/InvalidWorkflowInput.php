<?php

namespace App\Modules\Workflow\Domain;

use InvalidArgumentException;

/**
 * A note, tag, date or text the workflow cannot accept.
 */
final class InvalidWorkflowInput extends InvalidArgumentException {}
