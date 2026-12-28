<?php

declare(strict_types=1);

use Capell\Core\Contracts\Extensions\ChecksExtensionHealth;
use Capell\Core\Contracts\Extensions\ExtensionContribution;
use Capell\Core\Contracts\Extensions\RegistersExtensionAdminResource;
use Capell\Core\Contracts\Extensions\RegistersExtensionFilamentWidget;
use Capell\Core\Contracts\Extensions\RegistersExtensionRoute;
use Capell\Core\Contracts\Extensions\RunsScheduledExtensionJob;
use Capell\PrivacyCenter\Actions\AnonymizePrivacySubjectAction;
use Capell\PrivacyCenter\Actions\ApplyRetentionRulesAction;
use Capell\PrivacyCenter\Actions\BuildPrivacyCenterOverviewStatsAction;
use Capell\PrivacyCenter\Actions\BuildPrivacyExportAction;
use Capell\PrivacyCenter\Actions\CreateRetentionRuleAction;
use Capell\PrivacyCenter\Actions\MarkPrivacyRequestFulfilledAction;
use Capell\PrivacyCenter\Actions\OpenPrivacyRequestAction;
use Capell\PrivacyCenter\Actions\RecordConsentAction;
use Capell\PrivacyCenter\Actions\RecordPolicyAcceptanceAction;
use Capell\PrivacyCenter\Actions\RegisterConsentPolicyAction;
use Capell\PrivacyCenter\Console\Commands\ApplyRetentionRulesCommand;
use Capell\PrivacyCenter\Console\Commands\ListPrivacyReviewCandidatesCommand;
use Capell\PrivacyCenter\Console\Commands\NotifyOverduePrivacyRequestsCommand;
use Capell\PrivacyCenter\Console\Commands\PurgePrivacyExportDeliveriesCommand;
use Capell\PrivacyCenter\Console\Commands\ResolvePrivacyReviewCandidateCommand;
use Capell\PrivacyCenter\Console\Commands\ScanConsentScriptsCommand;
use Capell\PrivacyCenter\Enums\CookieCategory;
use Capell\PrivacyCenter\Filament\Resources\ConsentPolicies\ConsentPolicyResource;
use Capell\PrivacyCenter\Filament\Resources\ConsentRecords\ConsentRecordResource;
use Capell\PrivacyCenter\Filament\Resources\PolicyAcceptances\PolicyAcceptanceResource;
use Capell\PrivacyCenter\Filament\Resources\PrivacyRequests\PrivacyRequestResource;
use Capell\PrivacyCenter\Filament\Resources\RetentionRules\RetentionRuleResource;
use Capell\PrivacyCenter\Filament\Widgets\PrivacyCenterOverviewFilamentWidget;
use Capell\PrivacyCenter\Health\PrivacyCenterHealthCheck;
use Capell\PrivacyCenter\Manifest\ConsentPolicyResourceContribution;
use Capell\PrivacyCenter\Manifest\ConsentRecordResourceContribution;
use Capell\PrivacyCenter\Manifest\PolicyAcceptanceResourceContribution;
use Capell\PrivacyCenter\Manifest\PrivacyCenterConsoleCommandsContribution;
use Capell\PrivacyCenter\Manifest\PrivacyCenterHealthContribution;
use Capell\PrivacyCenter\Manifest\PrivacyCenterModelsContribution;
use Capell\PrivacyCenter\Manifest\PrivacyCenterOverviewFilamentWidgetContribution;
use Capell\PrivacyCenter\Manifest\PrivacyCenterRoutesContribution;
use Capell\PrivacyCenter\Manifest\PrivacyRequestResourceContribution;
use Capell\PrivacyCenter\Manifest\PrivacyRetentionScheduleContribution;
use Capell\PrivacyCenter\Manifest\RetentionRuleResourceContribution;
use Capell\PrivacyCenter\Models\ConsentPolicy;
use Capell\PrivacyCenter\Models\ConsentRecord;
use Capell\PrivacyCenter\Models\PolicyAcceptance;
use Capell\PrivacyCenter\Models\PrivacyExportDelivery;
use Capell\PrivacyCenter\Models\PrivacyRequest;
use Capell\PrivacyCenter\Models\PrivacyReviewCandidate;
use Capell\PrivacyCenter\Models\PrivacyReviewDelivery;
use Capell\PrivacyCenter\Models\RetentionRule;
use Capell\PrivacyCenter\Providers\AdminServiceProvider;
use Capell\PrivacyCenter\Tests\PrivacyCenterTestCase;

require_once dirname(__DIR__) . '/autoload.php';

uses(PrivacyCenterTestCase::class);

it('declares privacy center manifest ownership and cache safety', function (): void {
    $manifest = capell_json_file_array(dirname(__DIR__, 2) . '/capell.json');

    expect($manifest)->toBeArray()
        ->and($manifest['name'])->toBe('capell-app/privacy-center')
        ->and($manifest['namespace'])->toBe('Capell\\PrivacyCenter')
        ->and(data_get($manifest, 'database.requiredTables'))->toContain('privacy_consent_records')
        ->and(data_get($manifest, 'performance.frontendRenderBudgetMs'))->toBe(40)
        ->and(data_get($manifest, 'performance.cacheSafety.cacheable'))->toBeTrue()
        ->and(data_get($manifest, 'performance.cacheSafety.sensitiveOutput'))->toBeFalse()
        ->and(data_get($manifest, 'dependencies.requires'))->toContain('capell-app/admin')
        ->and(data_get($manifest, 'providers.admin'))->toBe([AdminServiceProvider::class])
        ->and(data_get($manifest, 'commands.reviewCandidates'))->toBe('privacy:review-candidates')
        ->and(data_get($manifest, 'commands.reviewResolve'))->toBe('privacy:review-resolve')
        ->and(data_get($manifest, 'commands.retention'))->toBe('privacy:apply-retention')
        ->and(data_get($manifest, 'surfaces'))->toContain('frontend')
        ->and(data_get($manifest, 'capabilities'))->toBe(['insights-privacy-center-mirror', 'frontend-surface', 'render-hook'])
        ->and(data_get($manifest, 'contributes'))->toContain([
            'type' => 'admin-resource',
            'label' => 'Consent policies',
            'class' => ConsentPolicyResourceContribution::class,
            'resourceClass' => ConsentPolicyResource::class,
        ])
        ->and(data_get($manifest, 'contributes'))->toContain([
            'type' => 'admin-resource',
            'label' => 'Consent records',
            'class' => ConsentRecordResourceContribution::class,
            'resourceClass' => ConsentRecordResource::class,
        ])
        ->and(data_get($manifest, 'contributes'))->toContain([
            'type' => 'admin-resource',
            'label' => 'Policy acceptances',
            'class' => PolicyAcceptanceResourceContribution::class,
            'resourceClass' => PolicyAcceptanceResource::class,
        ])
        ->and(data_get($manifest, 'contributes'))->toContain([
            'type' => 'admin-resource',
            'label' => 'Privacy requests',
            'class' => PrivacyRequestResourceContribution::class,
            'resourceClass' => PrivacyRequestResource::class,
        ])
        ->and(data_get($manifest, 'contributes'))->toContain([
            'type' => 'admin-resource',
            'label' => 'Retention rules',
            'class' => RetentionRuleResourceContribution::class,
            'resourceClass' => RetentionRuleResource::class,
        ])
        ->and(data_get($manifest, 'contributes'))->toContain([
            'type' => 'dashboard-widget',
            'class' => PrivacyCenterOverviewFilamentWidgetContribution::class,
            'widgetClass' => PrivacyCenterOverviewFilamentWidget::class,
        ])
        ->and(data_get($manifest, 'contributes'))->toContain([
            'type' => 'model',
            'class' => PrivacyCenterModelsContribution::class,
            'modelClasses' => [
                ConsentPolicy::class,
                ConsentRecord::class,
                PolicyAcceptance::class,
                PrivacyExportDelivery::class,
                PrivacyRequest::class,
                PrivacyReviewCandidate::class,
                PrivacyReviewDelivery::class,
                RetentionRule::class,
            ],
        ])
        ->and(data_get($manifest, 'contributes'))->toContain([
            'type' => 'scheduled-job',
            'class' => PrivacyRetentionScheduleContribution::class,
            'command' => 'privacy:apply-retention',
            'frequency' => 'daily',
        ])
        ->and(data_get($manifest, 'contributes'))->toContain([
            'type' => 'route',
            'class' => PrivacyCenterRoutesContribution::class,
            'routes' => [
                'capell-privacy-center.consent.show',
                'capell-privacy-center.consent.store',
                'capell-privacy-center.consent.runtime-script',
                'capell-privacy-center.exports.download',
                'capell-privacy-center.requests.show',
                'capell-privacy-center.requests.store',
                'capell-privacy-center.requests.verify',
                'capell-privacy-center.requests.confirm',
            ],
        ])
        ->and(data_get($manifest, 'contributes'))->toContain([
            'type' => 'console-command',
            'class' => PrivacyCenterConsoleCommandsContribution::class,
            'commands' => ['privacy:apply-retention', 'privacy:notify-overdue', 'privacy:purge-export-deliveries', 'privacy:review-candidates', 'privacy:review-resolve', 'privacy:scan-consent-scripts'],
            'commandClasses' => [
                ApplyRetentionRulesCommand::class,
                ListPrivacyReviewCandidatesCommand::class,
                NotifyOverduePrivacyRequestsCommand::class,
                PurgePrivacyExportDeliveriesCommand::class,
                ResolvePrivacyReviewCandidateCommand::class,
                ScanConsentScriptsCommand::class,
            ],
        ])
        ->and(data_get($manifest, 'contributes'))->toContain([
            'type' => 'health-check',
            'class' => PrivacyCenterHealthContribution::class,
            'checkClass' => PrivacyCenterHealthCheck::class,
        ])
        ->and(data_get($manifest, 'commands.retention'))->toBe('privacy:apply-retention')
        ->and((new ApplyRetentionRulesCommand)->getName())->toBe('privacy:apply-retention')
        ->and(class_implements(ConsentPolicyResourceContribution::class))->toContain(RegistersExtensionAdminResource::class)
        ->and(class_implements(ConsentRecordResourceContribution::class))->toContain(RegistersExtensionAdminResource::class)
        ->and(class_implements(PolicyAcceptanceResourceContribution::class))->toContain(RegistersExtensionAdminResource::class)
        ->and(class_implements(PrivacyRequestResourceContribution::class))->toContain(RegistersExtensionAdminResource::class)
        ->and(class_implements(RetentionRuleResourceContribution::class))->toContain(RegistersExtensionAdminResource::class)
        ->and(class_implements(PrivacyCenterOverviewFilamentWidgetContribution::class))->toContain(RegistersExtensionFilamentWidget::class)
        ->and(class_implements(PrivacyRetentionScheduleContribution::class))->toContain(RunsScheduledExtensionJob::class)
        ->and(class_implements(PrivacyCenterModelsContribution::class))->toContain(ExtensionContribution::class)
        ->and(class_implements(PrivacyCenterRoutesContribution::class))->toContain(RegistersExtensionRoute::class)
        ->and(class_implements(PrivacyCenterConsoleCommandsContribution::class))->toContain(ExtensionContribution::class)
        ->and(class_implements(PrivacyCenterHealthContribution::class))->toContain(ChecksExtensionHealth::class)
        ->and(data_get($manifest, 'actions'))->toMatchArray([
            'anonymizePrivacySubject' => AnonymizePrivacySubjectAction::class,
            'applyRetentionRules' => ApplyRetentionRulesAction::class,
            'buildPrivacyCenterOverviewStats' => BuildPrivacyCenterOverviewStatsAction::class,
            'buildPrivacyExport' => BuildPrivacyExportAction::class,
            'createRetentionRule' => CreateRetentionRuleAction::class,
            'markPrivacyRequestFulfilled' => MarkPrivacyRequestFulfilledAction::class,
            'openPrivacyRequest' => OpenPrivacyRequestAction::class,
            'recordConsent' => RecordConsentAction::class,
            'recordPolicyAcceptance' => RecordPolicyAcceptanceAction::class,
            'registerConsentPolicy' => RegisterConsentPolicyAction::class,
        ])
        ->and(data_get($manifest, 'contributionTraceability.deferredContributions'))->toBe([]);
});

it('declares cookie consent categories', function (): void {
    expect(array_map(
        static fn (CookieCategory $category): string => $category->value,
        CookieCategory::cases(),
    ))->toBe([
        'essential',
        'analytics',
        'marketing',
        'preferences',
        'functional',
    ]);
});

it('documents shipped privacy center surfaces without overclaiming deferred workflows', function (): void {
    $packagePath = dirname(__DIR__, 2);
    $readme = (string) file_get_contents($packagePath . '/README.md');
    $overview = (string) file_get_contents($packagePath . '/docs/overview.md');
    $changelog = (string) file_get_contents($packagePath . '/CHANGELOG.md');

    expect($readme)
        ->toContain('Privacy Centre currently ships admin and console surfaces')
        ->toContain('public cookie consent preference center')
        ->toContain('an optional public privacy-request form that is off by default')
        ->toContain('CAPELL_PRIVACY_CENTER_REQUEST_INTAKE=true')
        ->toContain('BuildPrivacyExportAction')
        ->toContain('AnonymizePrivacySubjectAction')
        ->toContain('CAPELL_PRIVACY_CENTER_HASH_SECRET')
        ->toContain('The admin provider contributes these Filament surfaces')
        ->and($overview)
        ->toContain('public cookie consent preference center')
        ->toContain('cross-package subject-data export/erasure registry')
        ->toContain('`RecordConsentAction` can infer a subject from a source model')
        ->toContain('cache-safe public preference center')
        ->and($changelog)
        ->toContain('Expanded README and overview documentation')
        ->and($readme)
        ->not->toContain('generic cookie banner is table-stakes')
        ->not->toContain('one erasure call wipes contacts');
});
