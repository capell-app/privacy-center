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
];
