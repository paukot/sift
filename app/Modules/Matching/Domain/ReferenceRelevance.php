<?php

namespace App\Modules\Matching\Domain;

/**
 * How promising an offer looks to the active presets, from its discovery
 * signals alone (0-100), so ingestion fetches the likely matches first. It is
 * a ranking hint for the fetch backlog, never an eligibility decision: a low
 * score only delays a fetch.
 *
 * Per preset: a `titleIncludeAny` phrase in the text adds TITLE_HIT; a term
 * covering one of the preset's required or preferred skills adds SKILL_HIT; a
 * seniority the preset wants adds SENIORITY_HIT; a `titleExcludeAny` phrase
 * subtracts TITLE_EXCLUDED. The score is the best preset's total, clamped to
 * 0-100; with no preset it is 0. Versioned as MatchingVersions::RELEVANCE.
 */
final class ReferenceRelevance
{
    public const TITLE_HIT = 50;

    public const SKILL_HIT = 30;

    public const SENIORITY_HIT = 20;

    public const TITLE_EXCLUDED = 40;

    /**
     * @param  list<PresetConfiguration>  $presets
     */
    public static function score(ReferenceProfile $profile, array $presets): int
    {
        $best = 0;

        foreach ($presets as $preset) {
            $best = max($best, self::forPreset($profile, $preset));
        }

        return max(0, min(100, $best));
    }

    private static function forPreset(ReferenceProfile $profile, PresetConfiguration $preset): int
    {
        $score = 0;

        if (self::anyPhrase($profile->text, $preset->titleIncludeAny)) {
            $score += self::TITLE_HIT;
        }

        if (self::coversASkill($profile->terms, [...$preset->skills->requiredAny, ...$preset->skills->requiredAll, ...$preset->skills->preferred])) {
            $score += self::SKILL_HIT;
        }

        if (array_intersect($profile->seniorityCodes, $preset->seniority) !== []) {
            $score += self::SENIORITY_HIT;
        }

        if (self::anyPhrase($profile->text, $preset->titleExcludeAny)) {
            $score -= self::TITLE_EXCLUDED;
        }

        return $score;
    }

    /**
     * @param  list<string>  $phrases
     */
    private static function anyPhrase(string $text, array $phrases): bool
    {
        if ($text === '') {
            return false;
        }

        foreach ($phrases as $phrase) {
            if (TextFolder::containsPhrase($text, $phrase)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  list<InputTerm>  $terms
     * @param  list<string>  $codes
     */
    private static function coversASkill(array $terms, array $codes): bool
    {
        foreach ($terms as $term) {
            foreach ($codes as $code) {
                if ($term->covers($code)) {
                    return true;
                }
            }
        }

        return false;
    }
}
