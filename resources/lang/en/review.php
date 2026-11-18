<?php

declare(strict_types=1);

return [
    'title' => 'Review privacy holds',
    'guidance' => 'Review identifiers against independent ownership and case evidence before recording a decision. Decisions do not perform linking, delivery or erasure. Unresolved candidates and other requests remain protected by their existing holds.',
    'empty' => 'No review candidates are available within your permissions for this request.',
    'candidate' => 'Review candidate',
    'decision' => 'Verified outcome',
    'decision_help' => 'Unrelated and erased are durable decisions. Retain releases Delete only when the contributor supports it. Delivery applies only to this active Access/Export request. Linking requires the existing ownership-verification workflow.',
    'unrelated' => 'Independently verified as unrelated to the subject',
    'erased' => 'Supplemental erasure independently verified',
    'retain' => 'Retain this candidate under the recorded case basis',
    'delivered' => 'Supplemental delivery completed for this request',
    'case_reference' => 'Restricted case reference',
    'case_help' => 'Use a case-reference token of up to 500 letters, numbers, dots, underscores, colons, slashes, hashes or hyphens. Keep personal evidence in the restricted case file.',
    'confirmed' => 'I have verified the outcome and its case evidence for this subject and request.',
    'saved' => 'Review evidence recorded. Retry fulfilment when all holds for this operation are clear.',
    'invalid' => 'The decision cannot be recorded. Check the active request, supported outcome and case reference; refresh if another operator has already recorded evidence.',
    'blocked' => 'Blocked operations for this request',
    'clear' => 'None',
    'audit' => 'Resolution audit',
    'audit_entry' => ':resolution · :operator · :via · :case · :at',
    'delivery_audit' => 'Delivery #:id · :request · :operator · :case · :at · consumed: :consumed',
    'deliveries' => 'Delivery audit for this request',
    'unresolved' => 'Unresolved',
    'reasons' => [
        'email_match' => [
            'label' => 'Matched by email address only',
            'hint' => 'This record shares the subject\'s email address but is not linked to them, so it is held from export and deletion. Confirm who owns it from independent evidence, then record it as unrelated or link it through ownership verification.',
        ],
        'foreign_descendant' => [
            'label' => 'Linked to someone else\'s data',
            'hint' => 'Deleting or exporting this record would also affect data that belongs to another person, so it is held. Check what is shared, then record a retain decision with its case basis or complete a separate erasure and record it as erased.',
        ],
        'external_copy' => [
            'label' => 'Copy held in another system',
            'hint' => 'A copy of this data is held outside Capell, such as by a mailing provider, so deletion is not complete until that system confirms it. Check the erasure in that system, then record it as erased.',
        ],
        'unscoped' => [
            'label' => 'Contributor cannot say which records are affected',
            'hint' => 'This package reports that it holds data for the subject but cannot identify the records, so every operation is held. Check the package\'s data directly, then record it as unrelated or erased.',
        ],
        'unknown' => [
            'label' => 'Needs review',
            'hint' => 'The contributing package gave a reason this screen does not recognise, so the record stays held. Ask the person who manages the package what it means before recording a decision.',
        ],
    ],
];
