<?php
/**
 * Application configuration.
 *
 * Copy / edit the values below. This file is the single source of truth for
 * Jira credentials and optional MySQL caching. It is intentionally the only
 * place secrets live — the rest of the app reads it through Config.
 *
 * Generate an API token at:
 *   https://id.atlassian.com/manage-profile/security/api-tokens
 */

return [
    // ---- Jira Cloud connection -------------------------------------------
    'jira' => [
        'base_url' => 'https://aecor.atlassian.net',
        'email'    => '',
        'api_token' => '',
    ],

    // Timezone used to bucket worklogs into days/weeks/months.
    'timezone' => 'Asia/Kolkata',

    // ---- Optional MySQL cache --------------------------------------------
    // Set 'enabled' => false to run fully against the live Jira API with no DB.
    'cache' => [
        'enabled'  => false,
        'ttl'      => 600, // seconds a cached payload stays fresh
        'db' => [
            'host'     => '127.0.0.1',
            'port'     => 3306,
            'database' => 'jira_timesheet',
            'username' => 'root',
            'password' => '',
            'charset'  => 'utf8mb4',
        ],
    ],

    // Number of standard work hours per day (used for percentage / styling).
    'work_hours_per_day' => 8,
];
