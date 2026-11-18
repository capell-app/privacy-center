<?php

declare(strict_types=1);

return [
    'ConsentPolicyResource' => [
        'site_id' => 'Enter a site number, or leave blank for a record without a site restriction.',
        'metadata' => 'Store additional details as named values for this record.',
        'key' => 'Use a stable reference to identify the policy across its versions.',
        'version' => 'Enter the version reference recorded with consent for this policy.',
        'type' => 'Choose the category of policy being recorded.',
        'content_hash' => 'Record the content fingerprint used to identify this version of the policy.',
        'effective_at' => 'Record when this policy version takes effect.',
        'published_at' => 'Record when this policy version was published.',
        'retired_at' => 'Record when this policy version was retired.',
    ],
    'ConsentRecordResource' => [
        'site_id' => 'Review the site number associated with this consent record.',
        'subject_type' => 'Review the kind of person or record this consent relates to.',
        'subject_id' => 'Review the reference of the person or record this consent relates to.',
        'policy_version' => 'Review the policy version recorded when this choice was made.',
        'category' => 'Review which category of consent this choice covers.',
        'decision' => 'Review whether consent was granted or denied.',
        'jurisdiction' => 'Review the jurisdiction recorded with this consent.',
        'metadata' => 'Review the additional details stored with this consent record.',
    ],
    'PolicyAcceptanceResource' => [
        'site_id' => 'Review the site number associated with this acceptance.',
        'subject_type' => 'Review the kind of person or record that accepted the policy.',
        'subject_id' => 'Review the reference of the person or record that accepted the policy.',
        'policy_type' => 'Review the category of policy that was accepted.',
        'policy_key' => 'Review the reference of the policy that was accepted.',
        'policy_version' => 'Review the version of the policy that was accepted.',
        'context' => 'Review the context recorded when the policy was accepted.',
        'metadata' => 'Review the additional details stored with this acceptance.',
    ],
    'RetentionRuleResource' => [
        'site_id' => 'Enter a site number, or leave blank for a record without a site restriction.',
        'metadata' => 'Store additional details as named values for this record.',
        'data_domain' => 'Name the data category for reference and retention review records; this does not filter which records are selected.',
        'record_type' => 'Choose the kind of stored records this rule processes.',
        'retention_days' => 'Process records this many days old or older, using their consent, acceptance, submission or creation date.',
        'action' => 'Choose whether matching records are deleted, anonymised or marked for review.',
        'legal_basis' => 'Record the reason for keeping this data for the chosen period.',
        'is_active' => 'Include this rule when the retention process runs.',
    ],
    'PrivacyRequestResource' => [
        'requester_email' => 'Reply to this address about the request and send any download link to it. It is stored encrypted and removed automatically once the request has been closed for the configured period.',
        'linked_account' => 'Only accounts whose email matches the requester\'s address are listed.',
        'email_hash' => 'Review the fingerprint used to match the requester email without storing it here in plain text.',
        'due_at' => 'Set the deadline used to identify overdue requests.',
        'due_at_verifying' => 'The deadline starts when the requester confirms the request, so there is nothing to set yet.',
        'verification_method' => 'Choose how you confirmed the requester is the data subject or acts for them.',
        'verification_evidence' => 'Describe the check you performed so the decision can be audited later. Do not paste copies of identity documents.',
        'workflow_payload' => 'Store request processing details; existing export and manual review details are also kept here.',
        'metadata' => 'Store additional details as named values for this request.',
        'reason' => 'Record why the request is being rejected.',
    ],
];
