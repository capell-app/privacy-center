# Personal-data privacy contributor opt-out

## Decision

The privacy-center package does not register a Core privacy exporter and eraser, although its migrations create personal-data columns (email_hash, requester_email, user_agent_hash).

## Reason

Handles privacy requests: its own consent, policy-acceptance and request records are exported by BuildPrivacyExportAction and anonymised by AnonymizePrivacySubjectAction.
