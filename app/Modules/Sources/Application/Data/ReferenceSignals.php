<?php

namespace App\Modules\Sources\Application\Data;

/**
 * What a list page or sitemap already says about an offer, in one shape for
 * every board, so ingestion can rank its fetch backlog before any detail page
 * is read. An adapter stores it under the `signals` hint of a reference.
 *
 * `title` is the card title, or the slug's words where a board shows nothing
 * else; `technologies` and `seniority` are the board's raw labels; `category`
 * is the board's category slug. Everything is optional.
 *
 * Signals are derived data: adapters add them AFTER computing the
 * `list_fingerprint`, so they never make a listing look changed.
 */
final readonly class ReferenceSignals
{
    public const HINT = 'signals';

    /**
     * @param  list<string>  $technologies
     * @param  list<string>  $seniority
     */
    public function __construct(
        public ?string $title = null,
        public array $technologies = [],
        public array $seniority = [],
        public ?string $category = null,
    ) {}

    /**
     * The words of a slug, without a trailing 8-hex id: the only title a
     * sitemap-only board offers.
     */
    public static function fromSlug(string $slug, ?string $category = null): self
    {
        $tokens = array_values(array_filter(explode('-', strtolower($slug)), static fn (string $token): bool => $token !== ''));

        if (count($tokens) > 1 && preg_match('/^[0-9a-f]{8}$/', $tokens[array_key_last($tokens)]) === 1) {
            array_pop($tokens);
        }

        return new self(title: $tokens === [] ? null : implode(' ', $tokens), category: $category);
    }

    public static function of(ListingReference $reference): self
    {
        $signals = $reference->hints[self::HINT] ?? null;

        if (! is_array($signals)) {
            return new self;
        }

        return new self(
            title: self::text($signals['title'] ?? null),
            technologies: self::texts($signals['technologies'] ?? null),
            seniority: self::texts($signals['seniority'] ?? null),
            category: self::text($signals['category'] ?? null),
        );
    }

    /**
     * @return array{title: ?string, technologies: list<string>, seniority: list<string>, category: ?string}
     */
    public function toHint(): array
    {
        return [
            'title' => $this->title,
            'technologies' => $this->technologies,
            'seniority' => $this->seniority,
            'category' => $this->category,
        ];
    }

    private static function text(mixed $value): ?string
    {
        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }

    /**
     * @return list<string>
     */
    private static function texts(mixed $value): array
    {
        if (is_string($value)) {
            $value = [$value];
        }

        return is_array($value) ? array_values(array_filter(array_map(self::text(...), $value), is_string(...))) : [];
    }
}
