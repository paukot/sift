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
            ...self::window('collection_window', 'sift.collection.window', 'SIFT_COLLECTION_WINDOW', 'Collection window', SettingDefinition::ALL_SOURCES, ownToggle: false),
            self::number('raw_body_retention_days', 'sift.collection.raw_body_retention_days', 'SIFT_RAW_BODY_RETENTION_DAYS', 'Days to keep fetched pages', 'Fetched pages', 0, 90, 'Kept to debug a board whose pages changed. 0 keeps none.', SettingDefinition::ALL_SOURCES),

            self::terms('just_join_it_categories', 'sift.sources.just_join_it.categories', 'SIFT_JUST_JOIN_IT_CATEGORIES', 'Categories', 'Just Join IT', self::SLUG, 'Category names as the board uses them, for example php, javascript, testing. '.$narrowing, lowercase: true),
            self::number('just_join_it_max_fetches', 'sift.sources.just_join_it.max_fetches_per_run', 'SIFT_JUST_JOIN_IT_MAX_FETCHES', 'Job pages per run', 'Just Join IT', 0, 200),
            self::interval('just_join_it', 'SIFT_JUST_JOIN_IT_INTERVAL_MINUTES', 'Just Join IT'),
            ...self::boardControls('just_join_it', 'JUST_JOIN_IT', 'Just Join IT'),

            self::terms('no_fluff_jobs_lists', 'sift.sources.no_fluff_jobs.lists', 'SIFT_NO_FLUFF_JOBS_LISTS', 'Skill pages', 'No Fluff Jobs', self::PAGE_NAME, 'One word each, naming a page the board has, as in nofluffjobs.com/pl/php. '.$narrowing, lowercase: true),
            self::number('no_fluff_jobs_pages', 'sift.sources.no_fluff_jobs.pages_per_list', 'SIFT_NO_FLUFF_JOBS_PAGES_PER_LIST', 'Result pages per skill', 'No Fluff Jobs', 1, 10),
            self::interval('no_fluff_jobs', 'SIFT_NO_FLUFF_JOBS_INTERVAL_MINUTES', 'No Fluff Jobs'),
            ...self::boardControls('no_fluff_jobs', 'NO_FLUFF_JOBS', 'No Fluff Jobs'),

            self::terms('bulldogjob_lists', 'sift.sources.bulldogjob.lists', 'SIFT_BULLDOGJOB_LISTS', 'Skills', 'Bulldogjob', self::PAGE_NAME, 'One word each, spelled as the board spells it, capitals included, for example TypeScript. '.$narrowing),
            self::interval('bulldogjob', 'SIFT_BULLDOGJOB_INTERVAL_MINUTES', 'Bulldogjob'),
            ...self::boardControls('bulldogjob', 'BULLDOGJOB', 'Bulldogjob'),

            self::terms('the_protocol_keywords', 'sift.sources.the_protocol.slug_keywords', 'SIFT_THE_PROTOCOL_SLUG_KEYWORDS', 'Words in the job address', 'the:protocol', self::SLUG, 'A job is read when its address contains one of these. '.$narrowing, lowercase: true),
            self::number('the_protocol_max_fetches', 'sift.sources.the_protocol.max_fetches_per_run', 'SIFT_THE_PROTOCOL_MAX_FETCHES', 'Job pages per run', 'the:protocol', 0, 200),
            self::interval('the_protocol', 'SIFT_THE_PROTOCOL_INTERVAL_MINUTES', 'the:protocol'),
            ...self::boardControls('the_protocol', 'THE_PROTOCOL', 'the:protocol'),

            self::terms('pracuj_pl_keywords', 'sift.sources.pracuj_pl.keywords', 'SIFT_PRACUJ_PL_KEYWORDS', 'Keywords', 'Pracuj.pl', self::SLUG, 'Searched one by one. '.$narrowing, lowercase: true),
            self::number('pracuj_pl_pages', 'sift.sources.pracuj_pl.pages_per_keyword', 'SIFT_PRACUJ_PL_PAGES_PER_KEYWORD', 'Result pages per keyword', 'Pracuj.pl', 1, 10),
            self::interval('pracuj_pl', 'SIFT_PRACUJ_PL_INTERVAL_MINUTES', 'Pracuj.pl'),
            ...self::boardControls('pracuj_pl', 'PRACUJ_PL', 'Pracuj.pl'),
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
            new SettingDefinition(
                'discord_application_id',
                'sift.discord.application_id',
                'SIFT_DISCORD_APPLICATION_ID',
                SettingGroup::Discord,
                SettingType::Text,
                'Bot Application ID',
                help: 'Found in Discord Developer Portal under General Information. Shows a one-click invite link on Notifications so users can add the bot to their apps or a server.',
                pattern: '/^[0-9]{17,22}$/',
                nullable: true,
            ),
        ];
    }

    private static function terms(string $field, string $key, string $env, string $label, string $section, string $pattern, string $help, bool $lowercase = false, ?string $policySource = null): SettingDefinition
    {
        return new SettingDefinition($field, $key, $env, SettingGroup::Collection, SettingType::Terms, $label, $section, $help, 1, 20, $pattern, $lowercase, $policySource);
    }

    private static function number(string $field, string $key, string $env, string $label, string $section, int $min, int $max, ?string $help = null, ?string $policySource = null): SettingDefinition
    {
        return new SettingDefinition($field, $key, $env, SettingGroup::Collection, SettingType::Integer, $label, $section, $help, $min, $max, policySource: $policySource);
    }

    /**
     * How fast one board is asked, and when, if not in the collection window.
     * Each value is part of the board's policy, so a change publishes a new version.
     *
     * @return list<SettingDefinition>
     */
    private static function boardControls(string $sourceCode, string $env, string $section): array
    {
        $key = 'sift.sources.'.$sourceCode;

        return [
            self::number($sourceCode.'_requests_per_minute', $key.'.requests_per_minute', 'SIFT_'.$env.'_REQUESTS_PER_MINUTE', 'Requests per minute', $section, 1, 30, 'At most this many pages a minute. 6 is gentle; a higher rate risks being blocked.', $sourceCode),
            self::number($sourceCode.'_max_concurrency', $key.'.max_concurrency', 'SIFT_'.$env.'_MAX_CONCURRENCY', 'Requests at the same time', $section, 1, 5, policySource: $sourceCode),
            ...self::window($sourceCode.'_window', $key.'.window', 'SIFT_'.$env.'_WINDOW', $section, $sourceCode, ownToggle: true),
        ];
    }

    /**
     * The days and hours in which boards may be contacted. A board's own
     * window starts with a toggle; its fields show only while it is on.
     *
     * @return list<SettingDefinition>
     */
    private static function window(string $field, string $key, string $env, string $section, string $policySource, bool $ownToggle): array
    {
        $own = $ownToggle ? [$field.'_own' => true] : [];
        $shownTimes = [...$own, $field.'_any_time' => false];
        $setting = static fn (string $suffix, SettingType $type, string $label, array $visibleWhen, ?string $help = null, ?string $laterThan = null): SettingDefinition => new SettingDefinition(
            $field.'_'.$suffix,
            $key.'.'.$suffix,
            $env.'_'.strtoupper($suffix),
            SettingGroup::Collection,
            $type,
            $label,
            $section,
            $help,
            policySource: $policySource,
            visibleWhen: $visibleWhen,
            laterThan: $laterThan === null ? null : $field.'_'.$laterThan,
        );

        return [
            ...($ownToggle ? [$setting('own', SettingType::Toggle, 'Use its own collection window', [], 'Otherwise the collection window above applies.')] : []),
            $setting('any_time', SettingType::Toggle, 'Any time, day or night', $own, $ownToggle ? null : 'Boards are then asked whenever a run is due.'),
            $setting('days', SettingType::Weekdays, 'Days', $shownTimes),
            $setting('start', SettingType::TimeOfDay, 'From', $shownTimes),
            $setting('end', SettingType::TimeOfDay, 'Until', $shownTimes, 'Not included, and later than the start: a window cannot cross midnight.', 'start'),
            $setting('timezone', SettingType::Timezone, 'Timezone', $shownTimes, $ownToggle ? null : 'Follows your timezone while the two are the same.'),
        ];
    }

    private static function interval(string $sourceCode, string $env, string $section): SettingDefinition
    {
        return self::number($sourceCode.'_interval', 'sift.schedule.intervals.'.$sourceCode, $env, 'Minutes between scheduled runs', $section, 15, 10_080);
    }
}
