<?php

namespace App\Modules\Summaries\Domain;

use RuntimeException;

/**
 * The provider answered, but the answer breaks the schema or the evidence
 * rules. The message names paths and rules only, never output or input text.
 */
final class InvalidSummaryOutput extends RuntimeException {}
