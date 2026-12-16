<?php

namespace App\Modules\Sources\Domain;

use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use InvalidArgumentException;

/**
 * The content of one source policy version: what is allowed, how fast, for how
 * long and until when the decision holds (docs/02, sections 4 and 5).
 */
final readonly class SourcePolicyTerms
{
    /** @var list<string> */
    public array $allowedHosts;

    /**
     * @param  list<string>  $allowedHosts  Exact host names; no wildcards.
     * @param  list<AllowedPath>  $allowedPaths  Glob allowlist per host. Empty means no path is allowed.
     * @param  list<string>  $forbiddenPaths  Robots-style patterns that apply on every allowed host.
     * @param  array<string, mixed>  $robotsSignals  Evidence recorded from robots.txt; informational only.
     * @param  PollingWindow|null  $pollingWindow  When the source may be contacted; null means at any time and is only meant for the fake source.
     */
    public function __construct(
        public SourcePolicyStatus $status,
        public string $acquisitionMethod,
        public SourcePermissions $permissions,
        array $allowedHosts,
        public array $allowedPaths,
        public array $forbiddenPaths,
        public array $robotsSignals,
        public int $requestsPerMinute,
        public int $maxConcurrency,
        public int $rawBodyRetentionDays,
        public int $normalizedHistoryRetentionDays,
        public bool $linkBackRequired,
        public bool $showSourceName,
        public ?DateTimeImmutable $robotsReviewedAt,
        public ?DateTimeImmutable $termsReviewedAt,
        public ?DateTimeImmutable $nextReviewAt,
        public ?string $reviewer = null,
        public ?string $decisionNotes = null,
        public ?PollingWindow $pollingWindow = null,
    ) {
        if ($requestsPerMinute < 1 || $maxConcurrency < 1) {
            throw new InvalidArgumentException('A policy needs at least one request per minute and one concurrent request.');
        }

        $this->allowedHosts = array_values(array_unique(array_map(
            static fn (string $host): string => strtolower($host),
            $allowedHosts,
        )));
    }

    /**
     * A policy without a next review date never counts as reviewed, so it fails closed.
     */
    public function isReviewExpired(DateTimeInterface $now): bool
    {
        return $this->nextReviewAt === null || $this->nextReviewAt <= $now;
    }

    public function allowsHost(string $host): bool
    {
        return in_array(strtolower($host), $this->allowedHosts, true);
    }

    public function forbidsPath(RequestTarget $target): bool
    {
        foreach ($this->forbiddenPaths as $pattern) {
            $rule = PathPattern::forbidden($pattern);

            foreach ($target->candidates as $candidate) {
                if ($rule->matches($candidate)) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * True when an allowlist entry for the target host matches every form of
     * the path. An empty allowlist allows nothing.
     */
    public function allowsPath(RequestTarget $target): bool
    {
        foreach ($this->allowedPaths as $allowedPath) {
            if ($allowedPath->host !== $target->host) {
                continue;
            }

            $rule = PathPattern::allowed($allowedPath->path);
            $matchesEveryForm = true;

            foreach ($target->candidates as $candidate) {
                $matchesEveryForm = $matchesEveryForm && $rule->matches($candidate);
            }

            if ($matchesEveryForm) {
                return true;
            }
        }

        return false;
    }

    public function equals(self $other): bool
    {
        return $this->toArray() === $other->toArray();
    }

    /**
     * The same terms with another polling window.
     */
    public function withPollingWindow(?PollingWindow $pollingWindow): self
    {
        return new self(
            $this->status,
            $this->acquisitionMethod,
            $this->permissions,
            $this->allowedHosts,
            $this->allowedPaths,
            $this->forbiddenPaths,
            $this->robotsSignals,
            $this->requestsPerMinute,
            $this->maxConcurrency,
            $this->rawBodyRetentionDays,
            $this->normalizedHistoryRetentionDays,
            $this->linkBackRequired,
            $this->showSourceName,
            $this->robotsReviewedAt,
            $this->termsReviewedAt,
            $this->nextReviewAt,
            $this->reviewer,
            $this->decisionNotes,
            $pollingWindow,
        );
    }

    /**
     * The same terms with other permissions.
     */
    public function withPermissions(SourcePermissions $permissions): self
    {
        return new self(
            $this->status,
            $this->acquisitionMethod,
            $permissions,
            $this->allowedHosts,
            $this->allowedPaths,
            $this->forbiddenPaths,
            $this->robotsSignals,
            $this->requestsPerMinute,
            $this->maxConcurrency,
            $this->rawBodyRetentionDays,
            $this->normalizedHistoryRetentionDays,
            $this->linkBackRequired,
            $this->showSourceName,
            $this->robotsReviewedAt,
            $this->termsReviewedAt,
            $this->nextReviewAt,
            $this->reviewer,
            $this->decisionNotes,
            $this->pollingWindow,
        );
    }

    /**
     * The terms after access is withdrawn: nothing is permitted any more. The
     * reason is kept as the decision note, so the audit trail explains itself.
     */
    public function revoked(string $reason, DateTimeImmutable $at): self
    {
        return new self(
            SourcePolicyStatus::Revoked,
            $this->acquisitionMethod,
            new SourcePermissions,
            $this->allowedHosts,
            [],
            $this->forbiddenPaths,
            $this->robotsSignals,
            $this->requestsPerMinute,
            $this->maxConcurrency,
            0,
            $this->normalizedHistoryRetentionDays,
            $this->linkBackRequired,
            $this->showSourceName,
            $this->robotsReviewedAt,
            $at,
            null,
            $this->reviewer,
            $reason,
            $this->pollingWindow,
        );
    }

    /**
     * Canonical form used to detect unchanged content: maps are key-sorted and
     * dates are UTC strings, so a database round trip compares equal.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $robotsSignals = $this->robotsSignals;
        self::sortRecursively($robotsSignals);

        return [
            'status' => $this->status->value,
            'acquisition_method' => $this->acquisitionMethod,
            'permissions' => $this->permissions->toArray(),
            'allowed_hosts' => $this->allowedHosts,
            'allowed_paths' => array_map(static fn (AllowedPath $path): array => $path->toArray(), $this->allowedPaths),
            'forbidden_paths' => $this->forbiddenPaths,
            'robots_signals' => $robotsSignals,
            'requests_per_minute' => $this->requestsPerMinute,
            'max_concurrency' => $this->maxConcurrency,
            'raw_body_retention_days' => $this->rawBodyRetentionDays,
            'normalized_history_retention_days' => $this->normalizedHistoryRetentionDays,
            'link_back_required' => $this->linkBackRequired,
            'show_source_name' => $this->showSourceName,
            'robots_reviewed_at' => self::formatUtc($this->robotsReviewedAt),
            'terms_reviewed_at' => self::formatUtc($this->termsReviewedAt),
            'next_review_at' => self::formatUtc($this->nextReviewAt),
            'reviewer' => $this->reviewer,
            'decision_notes' => $this->decisionNotes,
            'polling_window' => $this->pollingWindow?->toArray(),
        ];
    }

    /**
     * @param  array<array-key, mixed>  $value
     */
    private static function sortRecursively(array &$value): void
    {
        foreach ($value as &$item) {
            if (is_array($item)) {
                self::sortRecursively($item);
            }
        }

        unset($item);

        if (! array_is_list($value)) {
            ksort($value);
        }
    }

    private static function formatUtc(?DateTimeImmutable $moment): ?string
    {
        return $moment?->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z');
    }
}
