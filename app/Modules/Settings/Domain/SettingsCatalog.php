<?php

namespace App\Modules\Settings\Domain;

/**
 * Everything the settings page offers. A value that is not listed here stays in
 * the environment: what is needed to reach or restore the database, and the
 * safety limits of docs/09.
 */
final class SettingsCatalog
{
    /** Search terms end up in URL paths, so no slashes, wildcards or query characters. */
    private const SLUG = '/^\.?[\p{L}\p{N}][\p{L}\p{N}+#._-]{0,49}$/u';

    /**
     * For boards whose policy lists each page: the gate compares a path both as
     * sent and decoded, so only characters that are never percent-encoded work.
     */
    private const PAGE_NAME = '/^\.?[A-Za-z0-9][A-Za-z0-9._-]{0,49}$/';

    private const SECRET = '/^\S{10,255}$/';

    /**
     * @return list<SettingDefinition>
     */
    public static function all(): array
    {
        return [...self::collection(), ...self::ai(), ...self::discord()];
    }

    /**
     * @return list<SettingDefinition>
     */
    public static function inGroup(SettingGroup $group): array
    {
        return array_values(array_filter(self::all(), static fn (SettingDefinition $setting): bool => $setting->group === $group));
    }

    /**
     * @return list<SettingDefinition>
     */
    private static function collection(): array
    {
        $narrowing = 'Jobs found only through a term you remove will later show as removed.';

        return [
            self::terms('just_join_it_categories', 'sift.sources.just_join_it.categories', 'SIFT_JUST_JOIN_IT_CATEGORIES', 'Categories', 'Just Join IT', self::SLUG, 'Category names as the board uses them, for example php, javascript, testing. '.$narrowing, lowercase: true),
            self::number('just_join_it_max_fetches', 'sift.sources.just_join_it.max_fetches_per_run', 'SIFT_JUST_JOIN_IT_MAX_FETCHES', 'Job pages per run', 'Just Join IT', 0, 200),
            self::interval('just_join_it', 'SIFT_JUST_JOIN_IT_INTERVAL_MINUTES', 'Just Join IT'),

            self::terms('no_fluff_jobs_lists', 'sift.sources.no_fluff_jobs.lists', 'SIFT_NO_FLUFF_JOBS_LISTS', 'Skill pages', 'No Fluff Jobs', self::PAGE_NAME, 'One word each, naming a page the board has, as in nofluffjobs.com/pl/php. '.$narrowing, lowercase: true, policySource: 'no_fluff_jobs'),
            self::number('no_fluff_jobs_pages', 'sift.sources.no_fluff_jobs.pages_per_list', 'SIFT_NO_FLUFF_JOBS_PAGES_PER_LIST', 'Result pages per skill', 'No Fluff Jobs', 1, 10),
            self::interval('no_fluff_jobs', 'SIFT_NO_FLUFF_JOBS_INTERVAL_MINUTES', 'No Fluff Jobs'),

            self::terms('bulldogjob_lists', 'sift.sources.bulldogjob.lists', 'SIFT_BULLDOGJOB_LISTS', 'Skills', 'Bulldogjob', self::PAGE_NAME, 'One word each, spelled as the board spells it, capitals included, for example TypeScript. '.$narrowing, policySource: 'bulldogjob'),
            self::interval('bulldogjob', 'SIFT_BULLDOGJOB_INTERVAL_MINUTES', 'Bulldogjob'),

            self::terms('the_protocol_keywords', 'sift.sources.the_protocol.slug_keywords', 'SIFT_THE_PROTOCOL_SLUG_KEYWORDS', 'Words in the job address', 'the:protocol', self::SLUG, 'A job is read when its address contains one of these. '.$narrowing, lowercase: true),
            self::number('the_protocol_max_fetches', 'sift.sources.the_protocol.max_fetches_per_run', 'SIFT_THE_PROTOCOL_MAX_FETCHES', 'Job pages per run', 'the:protocol', 0, 200),
            self::interval('the_protocol', 'SIFT_THE_PROTOCOL_INTERVAL_MINUTES', 'the:protocol'),

            self::terms('pracuj_pl_keywords', 'sift.sources.pracuj_pl.keywords', 'SIFT_PRACUJ_PL_KEYWORDS', 'Keywords', 'Pracuj.pl', self::SLUG, 'Searched one by one. '.$narrowing, lowercase: true),
            self::number('pracuj_pl_pages', 'sift.sources.pracuj_pl.pages_per_keyword', 'SIFT_PRACUJ_PL_PAGES_PER_KEYWORD', 'Result pages per keyword', 'Pracuj.pl', 1, 10),
            self::interval('pracuj_pl', 'SIFT_PRACUJ_PL_INTERVAL_MINUTES', 'Pracuj.pl'),
        ];
    }

    /**
     * @return list<SettingDefinition>
     */
    private static function ai(): array
    {
        return [
            new SettingDefinition('gemini_api_key', 'sift.ai.api_key', 'SIFT_GEMINI_API_KEY', SettingGroup::Ai, SettingType::Secret, 'Gemini API key', pattern: self::SECRET),
            new SettingDefinition('gemini_model', 'sift.ai.model', 'SIFT_GEMINI_MODEL', SettingGroup::Ai, SettingType::Text, 'Model', pattern: '/^[A-Za-z0-9._-]{1,80}$/'),
            new SettingDefinition('ai_language', 'sift.ai.language', 'SIFT_AI_LANGUAGE', SettingGroup::Ai, SettingType::Text, 'Summary language', help: 'A language code such as en or pl.', pattern: '/^[a-z]{2}(-[A-Z]{2})?$/'),
            new SettingDefinition('ai_requests_per_day', 'sift.ai.budget.requests_per_day', 'SIFT_AI_REQUESTS_PER_DAY', SettingGroup::Ai, SettingType::Integer, 'Requests per day', section: 'Daily limits', min: 0, max: 100_000),
            new SettingDefinition('ai_input_tokens_per_day', 'sift.ai.budget.input_tokens_per_day', 'SIFT_AI_INPUT_TOKENS_PER_DAY', SettingGroup::Ai, SettingType::Integer, 'Input tokens per day', section: 'Daily limits', min: 0, max: 100_000_000),
            new SettingDefinition('ai_cost_per_day', 'sift.ai.budget.cost_micro_usd_per_day', 'SIFT_AI_COST_MICRO_USD_PER_DAY', SettingGroup::Ai, SettingType::Dollars, 'Cost per day (USD)', section: 'Daily limits', help: 'Works only when the prices below are filled in.'),
            new SettingDefinition('ai_input_price', 'sift.ai.price.input_micro_usd_per_million_tokens', 'SIFT_AI_INPUT_PRICE_MICRO_USD', SettingGroup::Ai, SettingType::Dollars, 'Input price (USD per million tokens)', section: 'Prices'),
            new SettingDefinition('ai_output_price', 'sift.ai.price.output_micro_usd_per_million_tokens', 'SIFT_AI_OUTPUT_PRICE_MICRO_USD', SettingGroup::Ai, SettingType::Dollars, 'Output price (USD per million tokens)', section: 'Prices'),
        ];
    }

    /**
     * @return list<SettingDefinition>
     */
    private static function discord(): array
    {
        return [
            new SettingDefinition('discord_test_mode', 'sift.fakes.discord', 'SIFT_FAKE_DISCORD', SettingGroup::Discord, SettingType::Toggle, 'Test mode: send nothing to Discord', help: 'Turn this off to receive real messages.'),
            new SettingDefinition('discord_bot_token', 'sift.discord.bot_token', 'SIFT_DISCORD_BOT_TOKEN', SettingGroup::Discord, SettingType::Secret, 'Bot token', help: 'Needed for direct messages only; webhook channels work without it.', pattern: self::SECRET),
        ];
    }

    private static function terms(string $field, string $key, string $env, string $label, string $section, string $pattern, string $help, bool $lowercase = false, ?string $policySource = null): SettingDefinition
    {
        return new SettingDefinition($field, $key, $env, SettingGroup::Collection, SettingType::Terms, $label, $section, $help, 1, 20, $pattern, $lowercase, $policySource);
    }

    private static function number(string $field, string $key, string $env, string $label, string $section, int $min, int $max, ?string $help = null): SettingDefinition
    {
        return new SettingDefinition($field, $key, $env, SettingGroup::Collection, SettingType::Integer, $label, $section, $help, $min, $max);
    }

    private static function interval(string $sourceCode, string $env, string $section): SettingDefinition
    {
        return self::number($sourceCode.'_interval', 'sift.schedule.intervals.'.$sourceCode, $env, 'Minutes between scheduled runs', $section, 15, 10_080);
    }
}
