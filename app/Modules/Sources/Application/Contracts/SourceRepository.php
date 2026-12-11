<?php

namespace App\Modules\Sources\Application\Contracts;

use App\Modules\Sources\Domain\UnknownSource;

interface SourceRepository
{
    /**
     * @throws UnknownSource
     */
    public function setEnabled(string $sourceCode, bool $enabled): void;
}
