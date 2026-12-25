<?php

namespace App\Modules\Workflow\Application\Data;

/**
 * How the applications sent with one CV went. A reply is any answer from the
 * company, a rejection included; an interview is an application that reached
 * the interviewing or the offer stage, whatever came of it.
 */
final readonly class CvResult
{
    public function __construct(
        public string $cvId,
        public string $name,
        public int $sent,
        public int $replies,
        public int $interviews,
    ) {}
}
