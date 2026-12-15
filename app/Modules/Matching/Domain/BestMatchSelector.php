<?php

namespace App\Modules\Matching\Domain;

/**
 * Picks the match that represents a vacancy in one user's feed: the highest
 * score, then the preset with the lower priority number, then the smaller
 * preset id, then the newer evaluation, then the smaller evaluation id. Nothing
 * depends on the order the matches arrive in.
 */
final class BestMatchSelector
{
    /**
     * @param  list<PresetMatch>  $matches
     */
    public function select(array $matches): ?PresetMatch
    {
        if ($matches === []) {
            return null;
        }

        usort($matches, static fn (PresetMatch $a, PresetMatch $b): int => $b->score <=> $a->score
            ?: $a->presetPriority <=> $b->presetPriority
            ?: strcmp($a->presetId, $b->presetId)
            ?: $b->evaluatedAt <=> $a->evaluatedAt
            ?: strcmp($a->evaluationId, $b->evaluationId));

        return $matches[0];
    }
}
