<?php

declare(strict_types=1);

use Capell\Admin\Contracts\CapellFilamentWidgetContract;
use Capell\Admin\Filament\Components\Forms\CapellSelect;
use Capell\PrivacyCenter\Actions\BuildPrivacyCenterOverviewStatsAction;
use Capell\PrivacyCenter\Enums\ConsentDecision;
use Capell\PrivacyCenter\Enums\CookieCategory;
use Capell\PrivacyCenter\Enums\PolicyType;
use Capell\PrivacyCenter\Enums\PrivacyRequestStatus;
use Capell\PrivacyCenter\Enums\PrivacyRequestType;
use Capell\PrivacyCenter\Enums\PrivacyVerificationMethod;
use Capell\PrivacyCenter\Enums\ResourceEnum;
use Capell\PrivacyCenter\Enums\RetentionAction;
use Capell\PrivacyCenter\Filament\Resources\ConsentPolicies\ConsentPolicyResource;
use Capell\PrivacyCenter\Filament\Resources\ConsentRecords\ConsentRecordResource;
use Capell\PrivacyCenter\Filament\Resources\PolicyAcceptances\PolicyAcceptanceResource;
use Capell\PrivacyCenter\Filament\Resources\PrivacyRequests\Pages\EditPrivacyRequest;
use Capell\PrivacyCenter\Filament\Resources\PrivacyRequests\PrivacyRequestResource;
use Capell\PrivacyCenter\Filament\Resources\RetentionRules\RetentionRuleResource;
use Capell\PrivacyCenter\Filament\Widgets\PrivacyCenterOverviewFilamentWidget;
use Capell\PrivacyCenter\Models\ConsentPolicy;
use Capell\PrivacyCenter\Models\ConsentRecord;
use Capell\PrivacyCenter\Models\PolicyAcceptance;
use Capell\PrivacyCenter\Models\PrivacyRequest;
use Capell\PrivacyCenter\Models\RetentionRule;
use Capell\PrivacyCenter\Tests\Fixtures\PrivacyCenterTestSubject;
use Capell\PrivacyCenter\Tests\PrivacyCenterTestCase;
use Capell\Tests\Support\Filament\AdminSurfaceAssertions;
use Capell\Tests\Support\SchemaStateHarness;
use Filament\Actions\Action;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User;
use Illuminate\Support\Facades\Date;

require_once __DIR__ . '/../autoload.php';

uses(PrivacyCenterTestCase::class);

it('declares admin resources for privacy center records', function (): void {
    expect(ResourceEnum::cases())->toHaveCount(5)
        ->and(ConsentPolicyResource::getModel())->toBe(ConsentPolicy::class)
        ->and(ConsentRecordResource::getModel())->toBe(ConsentRecord::class)
        ->and(PolicyAcceptanceResource::getModel())->toBe(PolicyAcceptance::class)
        ->and(PrivacyRequestResource::getModel())->toBe(PrivacyRequest::class)
        ->and(RetentionRuleResource::getModel())->toBe(RetentionRule::class)
        ->and(ConsentPolicyResource::getNavigationLabel())->toBe(__('capell-privacy-center::privacy.admin.resources.consent_policies'))
        ->and(ConsentRecordResource::getNavigationLabel())->toBe(__('capell-privacy-center::privacy.admin.resources.consent_records'))
        ->and(PolicyAcceptanceResource::getNavigationLabel())->toBe(__('capell-privacy-center::privacy.admin.resources.policy_acceptances'))
        ->and(PrivacyRequestResource::getNavigationLabel())->toBe(__('capell-privacy-center::privacy.admin.resources.privacy_requests'))
        ->and(RetentionRuleResource::getNavigationLabel())->toBe(__('capell-privacy-center::privacy.admin.resources.retention_rules'));
});

it('exposes expected admin resource pages', function (): void {
    expect(array_keys(ConsentPolicyResource::getPages()))->toBe(['index', 'create', 'edit'])
        ->and(array_keys(ConsentRecordResource::getPages()))->toBe(['index'])
        ->and(array_keys(PolicyAcceptanceResource::getPages()))->toBe(['index'])
        ->and(array_keys(PrivacyRequestResource::getPages()))->toBe(['index', 'edit'])
        ->and(array_keys(RetentionRuleResource::getPages()))->toBe(['index', 'create', 'edit']);
});

it('builds privacy center resource forms with configured fields and enum labels', function (): void {
    $fields = static fn (string $resource): array => $resource::form(Schema::make(new SchemaStateHarness))->getFlatFields(withHidden: true);

    expect($fields(ConsentPolicyResource::class))
        ->toHaveKeys(['site_id', 'key', 'version', 'title', 'type', 'content_hash', 'effective_at', 'published_at', 'retired_at', 'metadata'])
        ->and($fields(ConsentRecordResource::class))
        ->toHaveKeys(['site_id', 'subject_type', 'subject_id', 'policy_version', 'category', 'decision', 'jurisdiction', 'decided_at', 'expires_at', 'revoked_at', 'metadata'])
        ->and($fields(PolicyAcceptanceResource::class))
        ->toHaveKeys(['site_id', 'subject_type', 'subject_id', 'policy_type', 'policy_key', 'policy_version', 'context', 'accepted_at', 'metadata'])
        ->and($fields(PrivacyRequestResource::class))
        ->toHaveKeys(['reference', 'type', 'status', 'requester_email', 'email_hash', 'submitted_at', 'due_at', 'verified_at', 'verification_method', 'verification_evidence', 'fulfilled_at', 'rejected_at', 'rejection_reason'])
        ->and($fields(RetentionRuleResource::class))
        ->toHaveKeys(['site_id', 'data_domain', 'record_type', 'retention_days', 'action', 'legal_basis', 'is_active', 'metadata'])
        // The site is chosen from the staff member's own sites, never typed as a free ID.
        ->and($fields(ConsentPolicyResource::class)['site_id'])->toBeInstanceOf(CapellSelect::class)
        ->and($fields(RetentionRuleResource::class)['site_id'])->toBeInstanceOf(CapellSelect::class)
        // Free text here let an Anonymize rule name an unsupported model, report success and anonymise nothing.
        ->and($fields(RetentionRuleResource::class)['record_type'])->toBeInstanceOf(CapellSelect::class)
        ->and(PolicyType::DataProcessing->getLabel())->toBe(__('capell-privacy-center::privacy.policy_types.data_processing'))
        ->and(CookieCategory::Functional->getLabel())->toBe(__('capell-privacy-center::privacy.cookie_categories.functional'))
        ->and(ConsentDecision::Expired->getLabel())->toBe(__('capell-privacy-center::privacy.consent_decisions.expired'))
        ->and(PrivacyRequestType::Object->getLabel())->toBe(__('capell-privacy-center::privacy.privacy_request_types.object'))
        ->and(PrivacyRequestStatus::Cancelled->getLabel())->toBe(__('capell-privacy-center::privacy.privacy_request_statuses.cancelled'))
        ->and(RetentionAction::Delete->getLabel())->toBe(__('capell-privacy-center::privacy.retention_actions.delete'));
});

it('builds privacy center resource tables with expected columns', function (string $resourceClass, array $expectedColumnNames): void {
    expect(array_keys($resourceClass::table(AdminSurfaceAssertions::table())->getColumns()))->toContain(...$expectedColumnNames);
})->with([
    'consent policies' => [ConsentPolicyResource::class, ['title', 'key', 'version', 'type', 'published_at', 'retired_at']],
    'consent records' => [ConsentRecordResource::class, ['category', 'site.name', 'decision', 'policy_version', 'jurisdiction', 'decided_at', 'expires_at']],
    'policy acceptances' => [PolicyAcceptanceResource::class, ['policy_key', 'site.name', 'policy_version', 'policy_type', 'context', 'accepted_at']],
    'privacy requests' => [PrivacyRequestResource::class, ['reference', 'site.name', 'type', 'status', 'submitted_at', 'due_at', 'fulfilled_at']],
    'retention rules' => [RetentionRuleResource::class, ['data_domain', 'record_type', 'retention_days', 'action', 'is_active']],
]);

it('mounts retention rule table actions for dry-run and execution interactions', function (): void {
    $table = RetentionRuleResource::table(AdminSurfaceAssertions::table());

    expect(AdminSurfaceAssertions::actionNames($table->getRecordActions()))->toBe([
        'dry_run_retention',
        'run_retention',
    ]);
});

it('exposes privacy request edit workflow actions', function (): void {
    $page = new EditPrivacyRequest;

    expect(AdminSurfaceAssertions::actionNames(PrivacyRequestResource::privacyRequestWorkflowActions()))->toBe([
        'review_candidates',
        'mark_verified',
        'link_subject',
        'close_without_match',
        'mark_fulfilled',
        'create_export_link',
        'reject',
    ])->and(AdminSurfaceAssertions::actionNames(privacyCenterAdminEditRequestHeaderActions($page)))->toBe([
        'review_candidates',
        'mark_verified',
        'link_subject',
        'close_without_match',
        'mark_fulfilled',
        'create_export_link',
        'reject',
    ]);
});

it('marks privacy requests through edit workflow actions', function (): void {
    Date::setTestNow(Date::parse('2026-06-05 10:30:00'));

    try {
        $siteId = $this->createPrivacyCenterSite();

        $requestForVerification = PrivacyRequest::query()->create([
            'site_id' => $siteId,
            'reference' => 'PR-20260605-0001',
            'type' => PrivacyRequestType::Export,
            'status' => PrivacyRequestStatus::Submitted,
            'submitted_at' => now(),
        ]);
        $requestForFulfilment = PrivacyRequest::query()->create([
            'site_id' => $siteId,
            'reference' => 'PR-20260605-0002',
            'type' => PrivacyRequestType::Access,
            'status' => PrivacyRequestStatus::Processing,
            'submitted_at' => now(),
            'subject_type' => PrivacyCenterTestSubject::class,
            'subject_id' => PrivacyCenterTestSubject::query()->create(['name' => 'Admin fulfilment subject'])->getKey(),
        ]);
        $requestForRejection = PrivacyRequest::query()->create([
            'site_id' => $siteId,
            'reference' => 'PR-20260605-0003',
            'type' => PrivacyRequestType::Delete,
            'status' => PrivacyRequestStatus::Verifying,
            'submitted_at' => now(),
        ]);

        privacyCenterAdminEditRequestAction('mark_verified')->record($requestForVerification)->call([
            'data' => [
                'verification_method' => PrivacyVerificationMethod::EmailConfirmation->value,
                'verification_evidence' => 'Confirmation link opened from the requester address.',
            ],
        ]);
        privacyCenterAdminEditRequestAction('mark_fulfilled')->record($requestForFulfilment)->call();
        privacyCenterAdminEditRequestAction('reject')->record($requestForRejection)->call([
            'data' => ['reason' => 'Unable to verify identity.'],
        ]);

        expect($requestForVerification->refresh()->status)->toBe(PrivacyRequestStatus::Processing)
            ->and($requestForVerification->verified_at?->toDateTimeString())->toBe('2026-06-05 10:30:00')
            ->and($requestForFulfilment->refresh()->status)->toBe(PrivacyRequestStatus::Fulfilled)
            ->and($requestForFulfilment->fulfilled_at?->toDateTimeString())->toBe('2026-06-05 10:30:00')
            ->and($requestForRejection->refresh()->status)->toBe(PrivacyRequestStatus::Rejected)
            ->and($requestForRejection->rejected_at?->toDateTimeString())->toBe('2026-06-05 10:30:00')
            ->and($requestForRejection->rejection_reason)->toBe('Unable to verify identity.');
    } finally {
        Date::setTestNow();
    }
});

it('builds privacy center overview widget stats from package-owned records', function (): void {
    $siteId = $this->createPrivacyCenterSite();
    $now = now();

    ConsentRecord::query()->create([
        'site_id' => $siteId,
        'category' => CookieCategory::Analytics,
        'decision' => ConsentDecision::Granted,
        'decided_at' => $now,
    ]);
    ConsentRecord::query()->create([
        'site_id' => $siteId,
        'category' => CookieCategory::Marketing,
        'decision' => ConsentDecision::Denied,
        'decided_at' => $now,
    ]);
    PrivacyRequest::query()->create([
        'site_id' => $siteId,
        'reference' => 'PR-20260601-0001',
        'type' => PrivacyRequestType::Export,
        'status' => PrivacyRequestStatus::Submitted,
        'submitted_at' => $now,
    ]);
    PrivacyRequest::query()->create([
        'site_id' => $siteId,
        'reference' => 'PR-20260601-0002',
        'type' => PrivacyRequestType::Delete,
        'status' => PrivacyRequestStatus::Fulfilled,
        'submitted_at' => $now,
        'fulfilled_at' => $now,
    ]);
    RetentionRule::query()->create([
        'site_id' => $siteId,
        'data_domain' => 'privacy-center',
        'record_type' => ConsentRecord::class,
        'retention_days' => 365,
        'action' => RetentionAction::Anonymize,
        'is_active' => true,
    ]);
    RetentionRule::query()->create([
        'site_id' => $siteId,
        'data_domain' => 'analytics',
        'record_type' => null,
        'retention_days' => 90,
        'action' => RetentionAction::Review,
        'is_active' => false,
    ]);

    $this->actingAs(privacyCenterAdminGlobalActor());

    expect(BuildPrivacyCenterOverviewStatsAction::run())->toBe([
        'consent_records' => 2,
        'granted_consents' => 1,
        'open_privacy_requests' => 1,
        'active_retention_rules' => 1,
    ])->and(class_implements(PrivacyCenterOverviewFilamentWidget::class))->toContain(CapellFilamentWidgetContract::class);
});

/**
 * @return array<array-key, mixed>
 */
function privacyCenterAdminEditRequestHeaderActions(EditPrivacyRequest $page): array
{
    $page->cacheInteractsWithHeaderActions();

    return $page->getCachedHeaderActions();
}

function privacyCenterAdminEditRequestAction(string $name): Action
{
    $action = collect(privacyCenterAdminEditRequestHeaderActions(new EditPrivacyRequest))
        ->first(fn (mixed $candidate): bool => is_object($candidate) && method_exists($candidate, 'getName') && $candidate->getName() === $name);

    if (! $action instanceof Action) {
        throw new RuntimeException(sprintf('Privacy request edit action [%s] was not registered.', $name));
    }

    return $action;
}

function privacyCenterAdminGlobalActor(): User
{
    $user = new class extends User
    {
        /** @use HasFactory<Factory<static>> */
        use HasFactory;

        public function hasRole(string $role): bool
        {
            return $role === 'super_admin';
        }
    };

    return $user->forceFill(['id' => 1]);
}
