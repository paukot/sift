<?php

namespace App\Modules\Sources\Infrastructure\Adapters\Fake;

/**
 * In-memory listings served by FakeSourceAdapter. The data is invented, holds
 * no description text and no personal data, and the host does not exist.
 */
final class FakeListingFixtures
{
    public const HOST = 'fake-source.test';

    /**
     * Identifiers returned by discovery, in a stable order.
     *
     * @return list<string>
     */
    public static function discoverableIds(): array
    {
        return ['fake-001', 'fake-002', 'fake-003'];
    }

    public static function urlFor(string $externalId): string
    {
        return 'https://'.self::HOST.'/jobs/'.$externalId;
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function find(string $externalId): ?array
    {
        return self::all()[$externalId] ?? null;
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private static function all(): array
    {
        return [
            'fake-001' => [
                'title' => 'Senior Backend Developer (PHP)',
                'company' => 'Acme Fake Ltd',
                'city' => 'Warsaw',
                'work_mode' => 'hybrid',
                'seniority' => 'senior',
                'contract' => 'b2b',
                'salary_from' => 2_000_000,
                'salary_to' => 2_800_000,
                'currency' => 'PLN',
                'period' => 'month',
                'technologies' => ['php', 'laravel', 'postgresql'],
                'published_at' => '2026-12-08T09:00:00Z',
            ],
            'fake-002' => [
                'title' => 'Frontend Engineer (React)',
                'company' => 'Globex Test SA',
                'city' => null,
                'work_mode' => 'remote',
                'seniority' => 'mid',
                'contract' => 'employment',
                'salary_from' => null,
                'salary_to' => null,
                'currency' => null,
                'period' => null,
                'technologies' => ['typescript', 'react'],
                'published_at' => '2026-12-09T12:30:00Z',
            ],
            'fake-003' => [
                'title' => 'DevOps Engineer',
                'company' => 'Initech Example',
                'city' => 'Krakow',
                'work_mode' => 'onsite',
                'seniority' => null,
                'contract' => null,
                'salary_from' => 1_500_000,
                'salary_to' => null,
                'currency' => 'PLN',
                'period' => 'month',
                'technologies' => ['kubernetes', 'terraform'],
                'published_at' => null,
            ],
            'fake-invalid' => [
                'title' => '   ',
                'company' => 'Broken Fixture Inc',
                'city' => null,
                'work_mode' => 'remote',
                'seniority' => null,
                'contract' => null,
                'salary_from' => null,
                'salary_to' => null,
                'currency' => null,
                'period' => null,
                'technologies' => [],
                'published_at' => null,
            ],
        ];
    }
}
