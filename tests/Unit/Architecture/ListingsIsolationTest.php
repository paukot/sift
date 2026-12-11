<?php

namespace Tests\Unit\Architecture;

use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * The Listings module is mapped into by Ingestion and must not know about the
 * modules that feed it. Deptrac enforces this on layers; this test keeps the
 * rule visible next to the code that depends on it.
 */
class ListingsIsolationTest extends TestCase
{
    public function test_listings_does_not_import_sources_or_ingestion(): void
    {
        $root = dirname(__DIR__, 3).'/app/Modules/Listings';
        $offences = [];

        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, RecursiveDirectoryIterator::SKIP_DOTS)) as $file) {
            if ($file->getExtension() !== 'php') {
                continue;
            }

            $source = (string) file_get_contents($file->getPathname());

            if (preg_match('/App\\\\Modules\\\\(Sources|Ingestion)\\\\/', $source) === 1) {
                $offences[] = $file->getPathname();
            }
        }

        $this->assertSame([], $offences, 'Ingestion maps Sources data into Listings, never the other way round.');
    }
}
