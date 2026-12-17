<?php

/**
 * Template "php-laravel-poland-remote": the PHP / Laravel preset of docs/06,
 * section 2, expressed in the canonical taxonomy codes of dictionary core-4.
 *
 * Shape: code, description, priority and the preset `configuration` document
 * that PresetConfigurationParser validates. Editing this file does not change an
 * installed preset: the installer only creates a preset that does not exist yet,
 * and a preset's own history lives in its immutable versions.
 */

return [
    'code' => 'php-laravel-poland-remote',
    'description' => 'Backend and full-stack PHP / Laravel roles in Poland, remote or at most one office day a week. WordPress, Magento and Drupal roles are excluded.',
    'priority' => 100,
    'configuration' => [
        'schemaVersion' => 2,
        'name' => 'PHP / Laravel Poland Remote',
        'roles' => ['backend', 'fullstack'],
        'titleIncludeAny' => ['PHP', 'Laravel', 'Backend Developer', 'Software Engineer'],
        'titleExcludeAny' => ['WordPress', 'Magento', 'Drupal'],
        'skills' => [
            'requiredAny' => ['php', 'laravel'],
            'preferred' => ['php-8', 'postgresql', 'redis', 'docker', 'rest-api', 'testing'],
            'excludedRequiredSkills' => ['wordpress', 'magento', 'drupal'],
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
            'role' => 25,
            'skills' => 25,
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
