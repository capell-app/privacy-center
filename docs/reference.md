# Privacy Centre reference

<!-- prettier-ignore-start -->

Developer reference for `capell-app/privacy-center`. Start with the [README](../README.md) for what the extension does and how to install it.

## Package Details

Privacy Centre is an **Available** Capell package in the **Capell Security & Compliance** product group. It ships as `capell-app/privacy-center` and extends these surfaces: admin, console, frontend.

- Status: Available
- Tier: free
- Bundle: security-compliance
- Composer package: `capell-app/privacy-center`
- Namespace: `Capell\PrivacyCenter`
- Theme key: not applicable

## Technical Shape

### Service providers

- `Capell\PrivacyCenter\Providers\MigrationMetadataServiceProvider`
- `Capell\PrivacyCenter\Providers\PrivacyCenterServiceProvider`
- `Capell\PrivacyCenter\Providers\AdminServiceProvider`

### Config files

- `packages/privacy-center/config/capell-privacy-center.php`

### Migrations

- `packages/privacy-center/database/migrations/2026_05_31_000001_create_privacy_consent_policies_table.php`
- `packages/privacy-center/database/migrations/2026_05_31_000002_create_privacy_consent_records_table.php`
- `packages/privacy-center/database/migrations/2026_05_31_000003_create_privacy_policy_acceptances_table.php`
- `packages/privacy-center/database/migrations/2026_05_31_000004_create_privacy_retention_rules_table.php`
- `packages/privacy-center/database/migrations/2026_05_31_000005_create_privacy_requests_table.php`
- `packages/privacy-center/database/migrations/2026_10_04_000001_remove_implicit_timestamp_updates_from_privacy_center_privacy_consent_records.php`
- `packages/privacy-center/database/migrations/2026_10_04_000002_remove_implicit_timestamp_updates_from_privacy_center_privacy_policy_acceptances.php`
- `packages/privacy-center/database/migrations/2026_10_04_000003_remove_implicit_timestamp_updates_from_privacy_center_privacy_requests.php`
- `packages/privacy-center/database/migrations/2026_10_21_000001_create_privacy_review_candidates_table.php`
- `packages/privacy-center/database/migrations/2026_10_21_000002_create_privacy_review_deliveries_table.php`
- `packages/privacy-center/database/migrations/2026_11_01_000001_add_verification_audit_to_privacy_requests_table.php`
- `packages/privacy-center/database/migrations/2026_11_04_000001_add_consent_id_to_privacy_consent_records_table.php`
- `packages/privacy-center/database/migrations/2026_11_04_000002_create_privacy_export_deliveries_table.php`
- `packages/privacy-center/database/migrations/2026_11_11_000001_rename_unprefixed_privacy_export_deliveries_table.php`
- `packages/privacy-center/database/migrations/2026_11_12_000001_add_overdue_notified_at_to_privacy_requests_table.php`
- `packages/privacy-center/database/migrations/2026_11_12_000002_add_requester_email_to_privacy_requests_table.php`
- `packages/privacy-center/database/migrations/2026_12_26_000001_add_corrected_from_to_privacy_review_candidates_table.php`
- `packages/privacy-center/database/migrations/2026_12_30_000010_index_the_columns_privacy_center_looks_up.php`

### Models

- `ConsentPolicy`
- `ConsentRecord`
- `PolicyAcceptance`
- `PrivacyExportDelivery`
- `PrivacyRequest`
- `PrivacyReviewCandidate`
- `PrivacyReviewDelivery`
- `RetentionRule`

### Filament classes

- `ReviewPrivacyRequestAction`
- `PrivacyCenterCluster`
- `RequestFormNotice`
- `SiteColumn`
- `TechnicalDetails`
- `PrivacyCenterSiteSchemaExtender`
- `RecordedDetailsKeyValue`
- `ConsentPolicyResource`
- `CreateConsentPolicy`
- `EditConsentPolicy`
- `ListConsentPolicies`
- `ConsentRecordResource`
- `ListConsentRecords`
- `ListPolicyAcceptances`
- `PolicyAcceptanceResource`
- `EditPrivacyRequest`
- `ListPrivacyRequests`
- `PrivacyRequestResource`
- `ExportDeliveriesRelationManager`
- `CreateRetentionRule`
- `EditRetentionRule`
- `ListRetentionRules`
- `RetentionRuleResource`
- `PrivacyCenterOverviewFilamentWidget`

### Route files

- `packages/privacy-center/routes/web.php`

### Policies

- `AbstractPrivacyCenterResourcePolicy`
- `ConsentPolicyPolicy`
- `ConsentRecordPolicy`
- `PolicyAcceptancePolicy`
- `PrivacyRequestPolicy`
- `RetentionRulePolicy`

### Actions

- `AnonymizePrivacySubjectAction`
- `ApplyRetentionRuleAction`
- `ApplyRetentionRulesAction`
- `BuildConsentRuntimeConfigAction`
- `BuildPrivacyCenterOverviewStatsAction`
- `BuildPrivacyExportAction`
- `BuildPrivacyRequestReviewAction`
- `ClearPrivacyRequestContactsAction`
- `ClosePrivacyRequestWithoutMatchAction`
- `CreatePrivacyExportDeliveryAction`
- `CreateRetentionRuleAction`
- `KeepVisitorConsentOutOfStoredPagesAction`
- `LinkPrivacyRequestSubjectAction`
- `ListOpenCookiePoliciesAction`
- `MarkPrivacyRequestFulfilledAction`
- `MarkPrivacyRequestVerifiedAction`
- `NotifyOverduePrivacyRequestsAction`
- `NotifyPrivacyRequesterOfCompletionAction`
- `OpenPrivacyRequestAction`
- `PurgePrivacyExportDeliveriesAction`
- `RecordConsentAction`
- `RecordPolicyAcceptanceAction`
- `RecordPrivacyReviewDeliveryAction`
- `RecordRetainedRecordsErasedAction`
- `RegisterConsentPolicyAction`
- `RegisterPrivacyCenterFrontendRenderHooksAction`
- `RegisterPrivacyReviewCandidatesAction`
- `RejectPrivacyRequestAction`
- `ResolveConsentSaveSiteAction`
- `ResolveConsentSiteIdAction`
- `ResolveCurrentCookiePolicyAction`
- `ResolveCurrentCookiePolicyVersionAction`
- `ResolvePrivacyReviewCandidateAction`
- `SaveConsentPreferencesAction`
- `ScanConsentScriptsAction`
- `SeedPrivacyCenterScreenshotFixtureAction`
- `SubmitPrivacyRequestReviewAction`
- `SubmitPublicPrivacyRequestAction`
- `VerifyPublicPrivacyRequestAction`

### Data objects

- `ConsentPolicyData`
- `ConsentPreferencesData`
- `ConsentRecordData`
- `ConsentScriptFindingData`
- `ConsentScriptInventoryData`
- `ConsentStateData`
- `OverduePrivacyRequestAlertResultData`
- `PolicyAcceptanceData`
- `PrivacyExportData`
- `PrivacyExportDeliveryLinkData`
- `PrivacyRequestData`
- `PrivacyReviewCandidateData`
- `PrivacyReviewDecisionData`
- `PrivacyReviewItemData`
- `PublicPrivacyRequestData`
- `RetentionExecutionResultData`
- `RetentionRuleData`

### Command signatures

- `privacy:apply-retention`
- `privacy:notify-overdue`
- `privacy:purge-export-deliveries`
- `privacy:review-candidates`
- `privacy:review-resolve`
- `privacy:scan-consent-scripts`

### Manifest action API

- `anonymizePrivacySubject: Capell\PrivacyCenter\Actions\AnonymizePrivacySubjectAction`
- `applyRetentionRule: Capell\PrivacyCenter\Actions\ApplyRetentionRuleAction`
- `applyRetentionRules: Capell\PrivacyCenter\Actions\ApplyRetentionRulesAction`
- `buildPrivacyCenterOverviewStats: Capell\PrivacyCenter\Actions\BuildPrivacyCenterOverviewStatsAction`
- `buildPrivacyExport: Capell\PrivacyCenter\Actions\BuildPrivacyExportAction`
- `createPrivacyExportDelivery: Capell\PrivacyCenter\Actions\CreatePrivacyExportDeliveryAction`
- `createRetentionRule: Capell\PrivacyCenter\Actions\CreateRetentionRuleAction`
- `markPrivacyRequestFulfilled: Capell\PrivacyCenter\Actions\MarkPrivacyRequestFulfilledAction`
- `openPrivacyRequest: Capell\PrivacyCenter\Actions\OpenPrivacyRequestAction`
- `recordConsent: Capell\PrivacyCenter\Actions\RecordConsentAction`
- `recordPolicyAcceptance: Capell\PrivacyCenter\Actions\RecordPolicyAcceptanceAction`
- `registerConsentPolicy: Capell\PrivacyCenter\Actions\RegisterConsentPolicyAction`
- `submitPublicPrivacyRequest: Capell\PrivacyCenter\Actions\SubmitPublicPrivacyRequestAction`
- `verifyPublicPrivacyRequest: Capell\PrivacyCenter\Actions\VerifyPublicPrivacyRequestAction`

### Scheduled commands

- `privacy:apply-retention (daily; package registered)`
- `privacy:notify-overdue (daily; package registered)`
- `privacy:purge-export-deliveries (hourly; package registered)`

### Console command classes

- `ApplyRetentionRulesCommand`
- `ListPrivacyReviewCandidatesCommand`
- `NotifyOverduePrivacyRequestsCommand`
- `PurgePrivacyExportDeliveriesCommand`
- `ResolvePrivacyReviewCandidateCommand`
- `ScanConsentScriptsCommand`
- `SeedPrivacyCenterScreenshotFixtureCommand`

### Manifest contributions

- `admin-page: Capell\PrivacyCenter\Manifest\PrivacyCenterClusterContribution`
- `admin-resource: Capell\PrivacyCenter\Manifest\ConsentPolicyResourceContribution`
- `admin-resource: Capell\PrivacyCenter\Manifest\ConsentRecordResourceContribution`
- `admin-resource: Capell\PrivacyCenter\Manifest\PolicyAcceptanceResourceContribution`
- `admin-resource: Capell\PrivacyCenter\Manifest\PrivacyRequestResourceContribution`
- `admin-resource: Capell\PrivacyCenter\Manifest\RetentionRuleResourceContribution`
- `console-command: Capell\PrivacyCenter\Manifest\PrivacyCenterConsoleCommandsContribution`
- `dashboard-widget: Capell\PrivacyCenter\Manifest\PrivacyCenterOverviewFilamentWidgetContribution`
- `health-check: Capell\PrivacyCenter\Manifest\PrivacyCenterHealthContribution`
- `migration: Capell\PrivacyCenter\Manifest\PrivacyCenterMigrationsContribution`
- `model: Capell\PrivacyCenter\Manifest\PrivacyCenterModelsContribution`
- `render-hook: Capell\PrivacyCenter\Manifest\PrivacyCenterRenderHookContribution`
- `route: Capell\PrivacyCenter\Manifest\PrivacyCenterRoutesContribution`
- `scheduled-job: Capell\PrivacyCenter\Manifest\PrivacyExportPurgeScheduleContribution`
- `scheduled-job: Capell\PrivacyCenter\Manifest\PrivacyOverdueAlertScheduleContribution`
- `scheduled-job: Capell\PrivacyCenter\Manifest\PrivacyRetentionScheduleContribution`
- `schema-extender: Capell\PrivacyCenter\Manifest\PrivacyCenterSiteSchemaExtenderContribution`

### Health checks

- `Capell\PrivacyCenter\Health\PrivacyCenterHealthCheck`

### Blade views

- `packages/privacy-center/resources/views/consent/banner.blade.php`
- `packages/privacy-center/resources/views/consent/preferences.blade.php`
- `packages/privacy-center/resources/views/consent/settings.blade.php`
- `packages/privacy-center/resources/views/exports/download.blade.php`
- `packages/privacy-center/resources/views/filament/request-form-steps.blade.php`
- `packages/privacy-center/resources/views/filament/review-candidates.blade.php`
- `packages/privacy-center/resources/views/layouts/plain.blade.php`
- `packages/privacy-center/resources/views/requests/intake.blade.php`
- `packages/privacy-center/resources/views/requests/verify.blade.php`

### Cache tags

- `privacy-center`


## Data Model

- Required tables: `privacy_consent_policies`, `privacy_consent_records`, `privacy_policy_acceptances`, `privacy_retention_rules`, `privacy_requests`, `privacy_review_candidates`, `privacy_review_deliveries`, `privacy_export_deliveries`.
- Models: `ConsentPolicy`, `ConsentRecord`, `PolicyAcceptance`, `PrivacyExportDelivery`, `PrivacyRequest`, `PrivacyReviewCandidate`, `PrivacyReviewDelivery`, `RetentionRule`.
- Core record references in migrations: `sites via site_id`.
- Migration files: `2026_05_31_000001_create_privacy_consent_policies_table.php`, `2026_05_31_000002_create_privacy_consent_records_table.php`, `2026_05_31_000003_create_privacy_policy_acceptances_table.php`, `2026_05_31_000004_create_privacy_retention_rules_table.php`, `2026_05_31_000005_create_privacy_requests_table.php`, `2026_10_04_000001_remove_implicit_timestamp_updates_from_privacy_center_privacy_consent_records.php`, `2026_10_04_000002_remove_implicit_timestamp_updates_from_privacy_center_privacy_policy_acceptances.php`, `2026_10_04_000003_remove_implicit_timestamp_updates_from_privacy_center_privacy_requests.php`, `2026_10_21_000001_create_privacy_review_candidates_table.php`, `2026_10_21_000002_create_privacy_review_deliveries_table.php`, `2026_11_01_000001_add_verification_audit_to_privacy_requests_table.php`, `2026_11_04_000001_add_consent_id_to_privacy_consent_records_table.php`, `2026_11_04_000002_create_privacy_export_deliveries_table.php`, `2026_11_11_000001_rename_unprefixed_privacy_export_deliveries_table.php`, `2026_11_12_000001_add_overdue_notified_at_to_privacy_requests_table.php`, `2026_11_12_000002_add_requester_email_to_privacy_requests_table.php`, `2026_12_26_000001_add_corrected_from_to_privacy_review_candidates_table.php`, `2026_12_30_000010_index_the_columns_privacy_center_looks_up.php`.
- Migration impact: run host migrations through the package install flow before opening package surfaces.
- Deletion/retention behaviour: migrations declare cascade-on-delete relationships and null-on-delete relationships; retention is scheduled through `privacy:apply-retention` (daily; registered by the package provider) and `privacy:purge-export-deliveries` (hourly; registered by the package provider).

<!-- prettier-ignore-end -->
