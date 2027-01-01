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
        // Cookies and stored entries your own optional scripts leave, by category, removed when a visitor refuses it.
        // The names of common services are known already. A * at the end stands for any ending: 'marketing' => ['shop_pixel_*'].
        'clear' => [],
    ],

    // The public form where visitors ask for their data, its erasure, correction or an
    // objection. Off by default: turn it on here, then for each site on the site's details tab.
    'request_intake' => [
        'enabled' => env('CAPELL_PRIVACY_CENTER_REQUEST_INTAKE', false),
        'types' => ['access', 'delete', 'rectify', 'object'],
        'verification_expires_after_hours' => (int) env('CAPELL_PRIVACY_CENTER_REQUEST_VERIFICATION_EXPIRES_AFTER_HOURS', 24),
    ],

    // Directories or files read by `privacy:scan-consent-scripts`. Empty means the application's views.
    'scanner' => [
        'paths' => [],
    ],

    // The accounts staff may link to a request that arrived with only an email address, such as one
    // from the public form. Only an account whose email matches the requester's address is offered.
    // Null uses the application's user model.
    'request_subjects' => [
        'model' => null,
        'email_column' => 'email',
    ],

    'privacy_request_due_days' => 30,

    // Days a fulfilled or rejected request keeps the requester's email address, to confirm the
    // outcome to them. `privacy:apply-retention` then removes it, with or without retention rules.
    // An unconfirmed public request loses it, and is cancelled, once its link has expired.
    'request_contact_retention_days' => (int) env('CAPELL_PRIVACY_CENTER_REQUEST_CONTACT_RETENTION_DAYS', 30),

    // A daily email listing requests that have passed their deadline. The addresses below receive
    // every site's requests; a site can also name its own contacts on its details tab, and they
    // receive only that site's requests. A request is announced once, and again only if its
    // deadline is later moved past that announcement. Nothing is sent, and the log records a
    // warning, while a request has no recipient from either list.
    'overdue_alerts' => [
        'enabled' => filter_var(env('CAPELL_PRIVACY_CENTER_OVERDUE_ALERTS', true), FILTER_VALIDATE_BOOLEAN),
        'recipients' => array_values(array_filter(array_map(
            trim(...),
            explode(',', (string) env('CAPELL_PRIVACY_CENTER_OVERDUE_ALERT_RECIPIENTS', '')),
        ))),
    ],

    'overview_stats_cache_ttl_seconds' => 300,
];
