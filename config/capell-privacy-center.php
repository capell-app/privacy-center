<?php

declare(strict_types=1);

return [
    'hash_secret' => env('CAPELL_PRIVACY_CENTER_HASH_SECRET'),

    'tables' => [
        'consent_policies' => 'privacy_consent_policies',
        'consent_records' => 'privacy_consent_records',
        'policy_acceptances' => 'privacy_policy_acceptances',
        'retention_rules' => 'privacy_retention_rules',
        'privacy_requests' => 'privacy_requests',
        'review_candidates' => 'privacy_review_candidates',
        'review_deliveries' => 'privacy_review_deliveries',
        'export_deliveries' => 'privacy_export_deliveries',
    ],

    // Fulfilled access and export requests are sent as a signed download link.
    'exports' => [
        // A private disk: the file is encrypted, but it must never be publicly reachable.
        'disk' => env('CAPELL_PRIVACY_CENTER_EXPORT_DISK', 'local'),
        'expires_after_hours' => (int) env('CAPELL_PRIVACY_CENTER_EXPORT_EXPIRES_AFTER_HOURS', 168),
        'max_downloads' => (int) env('CAPELL_PRIVACY_CENTER_EXPORT_MAX_DOWNLOADS', 3),
    ],

    'consent' => [
        // Adds the consent runtime (window.CapellPrivacy) and banner to every public page.
        'runtime' => env('CAPELL_PRIVACY_CENTER_CONSENT_RUNTIME', true),
        'cookie_lifetime_days' => 180,
        // Third-party purposes that widgets and integrations ask about, mapped to the cookie
        // category a visitor grants or refuses for them.
        'purposes' => [
            'youtube' => 'marketing',
            'openstreetmap' => 'functional',
        ],
    ],

    'privacy_request_due_days' => 30,

    'overview_stats_cache_ttl_seconds' => 300,
];
