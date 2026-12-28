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
use Capell\PrivacyCenter\Filament\Forms\Components\RecordedDetailsKeyValue;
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
use Filament\Actions\Action;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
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
    expect(privacyCenterAdminFormComponentClasses(ConsentPolicyResource::form(Schema::make())))->toBe([
        // The site is chosen from the staff member's own sites, never typed as a free ID.
        CapellSelect::class,
        TextInput::class,
        TextInput::class,
        TextInput::class,
        CapellSelect::class,
        TextInput::class,
        DateTimePicker::class,
        DateTimePicker::class,
        DateTimePicker::class,
        RecordedDetailsKeyValue::class,
    ])
        ->and(privacyCenterAdminFormComponentClasses(ConsentRecordResource::form(Schema::make())))->toBe([
            TextInput::class,
            TextInput::class,
            TextInput::class,
            TextInput::class,
            CapellSelect::class,
            CapellSelect::class,
            TextInput::class,
            DateTimePicker::class,
            DateTimePicker::class,
            DateTimePicker::class,
            RecordedDetailsKeyValue::class,
        ])
        ->and(privacyCenterAdminFormComponentClasses(PolicyAcceptanceResource::form(Schema::make())))->toBe([
            TextInput::class,
            TextInput::class,
            TextInput::class,
            CapellSelect::class,
            TextInput::class,
            TextInput::class,
            TextInput::class,
            DateTimePicker::class,
            RecordedDetailsKeyValue::class,
        ])
        ->and(privacyCenterAdminFormComponentClasses(PrivacyRequestResource::form(Schema::make())))->toBe([
            TextInput::class,
            CapellSelect::class,
            CapellSelect::class,
            TextInput::class,
            TextInput::class,
            DateTimePicker::class,
            DateTimePicker::class,
            DateTimePicker::class,
            CapellSelect::class,
            Textarea::class,
            DateTimePicker::class,
            DateTimePicker::class,
            TextInput::class,
            RecordedDetailsKeyValue::class,
            RecordedDetailsKeyValue::class,
        ])
        ->and(privacyCenterAdminFormComponentClasses(RetentionRuleResource::form(Schema::make())))->toBe([
            CapellSelect::class,
            TextInput::class,
            // record_type is a Select, not free text: an Anonymize rule pointed at
            // an unsupported model used to report success while anonymizing
            // nothing, so the form now only offers the models that are actually
            // implemented.
            CapellSelect::class,
            TextInput::class,
            CapellSelect::class,
            TextInput::class,
            Toggle::class,
            RecordedDetailsKeyValue::class,
        ])
        ->and(PolicyType::DataProcessing->getLabel())->toBe(__('capell-privacy-center::privacy.policy_types.data_processing'))
        ->and(CookieCategory::Functional->getLabel())->toBe(__('capell-privacy-center::privacy.cookie_categories.functional'))
        ->and(ConsentDecision::Expired->getLabel())->toBe(__('capell-privacy-center::privacy.consent_decisions.expired'))
        ->and(PrivacyRequestType::Object->getLabel())->toBe(__('capell-privacy-center::privacy.privacy_request_types.object'))
        ->and(PrivacyRequestStatus::Cancelled->getLabel())->toBe(__('capell-privacy-center::privacy.privacy_request_statuses.cancelled'))
        ->and(RetentionAction::Delete->getLabel())->toBe(__('capell-privacy-center::privacy.retention_actions.delete'));
});

it('builds privacy center resource tables with expected columns', function (
    string $resourceClass,
    array $expectedColumnNames,
    array $expectedColumnClasses,
): void {
    $table = $resourceClass::table(AdminSurfaceAssertions::table());
    $columns = $table->getColumns();

    expect(array_keys($columns))->toBe($expectedColumnNames)
        ->and(array_map(static fn (object $column): string => $column::class, array_values($columns)))->toBe($expectedColumnClasses);
})->with([
    'consent policies' => [
        ConsentPolicyResource::class,
        ['title', 'key', 'version', 'type', 'published_at', 'retired_at'],
        [TextColumn::class, TextColumn::class, TextColumn::class, TextColumn::class, TextColumn::class, TextColumn::class],
    ],
    'consent records' => [
        ConsentRecordResource::class,
        ['category', 'decision', 'policy_version', 'jurisdiction', 'decided_at', 'expires_at'],
        [TextColumn::class, TextColumn::class, TextColumn::class, TextColumn::class, TextColumn::class, TextColumn::class],
    ],
    'policy acceptances' => [
        PolicyAcceptanceResource::class,
        ['policy_key', 'policy_version', 'policy_type', 'context', 'accepted_at'],
        [TextColumn::class, TextColumn::class, TextColumn::class, TextColumn::class, TextColumn::class],
    ],
    'privacy requests' => [
        PrivacyRequestResource::class,
        ['reference', 'type', 'status', 'submitted_at', 'due_at', 'fulfilled_at'],
        [TextColumn::class, TextColumn::class, TextColumn::class, TextColumn::class, TextColumn::class, TextColumn::class],
    ],
    'retention rules' => [
        RetentionRuleResource::class,
        ['data_domain', 'record_type', 'retention_days', 'action', 'is_active'],
        [TextColumn::class, TextColumn::class, TextColumn::class, TextColumn::class, IconColumn::class],
    ],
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

/**
 * @return list<class-string>
 */
function privacyCenterAdminFormComponentClasses(Schema $schema): array
{
    return array_map(
        static fn (object $component): string => $component::class,
        array_values($schema->getComponents()),
    );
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
