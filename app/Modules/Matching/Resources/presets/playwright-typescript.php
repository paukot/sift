<?php

/**
 * Template "playwright-typescript": test-automation roles that use Playwright
 * with TypeScript (docs/06, section 2). Playwright is a REQUIRED term, so a
 * listing that only lists it as a nice-to-have does not cover it and is not
 * eligible; TypeScript is preferred. Both are canonical taxonomy codes, never
 * raw substrings. See the php-laravel template for the file shape.
 */

return [
    'code' => 'playwright-typescript',
    'description' => 'QA automation, SDET and front-end roles that require Playwright, ideally with TypeScript. Roles where Playwright is only a bonus are not eligible.',
    'priority' => 90,
    'configuration' => [
        'schemaVersion' => 2,
        'name' => 'Playwright / TypeScript',
        'roles' => ['qa', 'frontend', 'fullstack'],
        'titleIncludeAny' => ['Playwright', 'SDET', 'QA Automation', 'Test Automation', 'Automation Engineer', 'Quality Engineer'],
        'titleExcludeAny' => ['Manual Tester', 'Manual QA'],
        'skills' => [
            'requiredAny' => ['playwright'],
            'preferred' => ['typescript', 'javascript', 'cicd', 'github-actions', 'docker', 'testing'],
            'neutral' => ['cypress', 'selenium', 'jest'],
        ],
        'seniority' => ['mid', 'senior'],
        'workModes' => ['remote', 'hybrid'],
        'countries' => ['PL'],
        'maxOfficeDaysPerWeek' => 1,
        'contracts' => ['b2b', 'employment'],
        'unknownPolicies' => [
            'salary' => 'penalize',
            'seniority' => 'allow',
            'workMode' => 'reject',
            'contract' => 'reject',
            'location' => 'allow',
            'officeFrequency' => 'penalize',
        ],
        'weights' => [
            'role' => 20,
            'skills' => 30,
            'seniority' => 10,
            'salary' => 15,
            'location' => 10,
            'contract' => 5,
            'freshness' => 5,
            'completeness' => 5,
        ],
        'eligibilityThreshold' => 50,
        'notificationThreshold' => 75,
    ],
];
