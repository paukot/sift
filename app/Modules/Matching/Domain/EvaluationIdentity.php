<?php

namespace App\Modules\Matching\Domain;

use DateTimeImmutable;
use DateTimeZone;

/**
 * The deterministic identity of one evaluation (docs/06, section 6): the same
 * snapshot content, preset version, dictionary, rule versions and evaluation
 * time always give the same hash, and changing any one of them gives a
 * different one. A stored evaluation with that hash makes a repeat a no-op.
 *
 * The evaluation time is part of the identity because freshness depends on it;
 * it is cut to whole seconds in UTC, the precision the database keeps.
 */
final class EvaluationIdentity
{
    public static function hash(
        string $snapshotId,
        string $contentHash,
        string $hashVersion,
        string $presetVersionId,
        string $configurationHash,
        string $dictionaryVersion,
        string $matcherVersion,
        string $rankingVersion,
        string $conversionVersion,
        DateTimeImmutable $evaluatedAt,
    ): string {
        $document = [
            'snapshotId' => $snapshotId,
            'contentHash' => $contentHash,
            'hashVersion' => $hashVersion,
            'presetVersionId' => $presetVersionId,
            'configurationHash' => $configurationHash,
            'dictionaryVersion' => $dictionaryVersion,
            'matcherVersion' => $matcherVersion,
            'rankingVersion' => $rankingVersion,
            'conversionVersion' => $conversionVersion,
            'evaluatedAt' => $evaluatedAt->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z'),
        ];

        return hash('sha256', json_encode($document, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
    }
}
