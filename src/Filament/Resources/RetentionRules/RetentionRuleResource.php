<?php

declare(strict_types=1);

namespace Capell\PrivacyCenter\Filament\Resources\RetentionRules;

use BackedEnum;
use Capell\Core\Facades\CapellCore;
use Capell\PrivacyCenter\Actions\ApplyRetentionRuleAction;
use Capell\PrivacyCenter\Data\RetentionExecutionResultData;
use Capell\PrivacyCenter\Enums\RetentionAction;
use Capell\PrivacyCenter\Filament\Clusters\PrivacyCenterCluster;
use Capell\PrivacyCenter\Filament\Components\TechnicalDetails;
use Capell\PrivacyCenter\Filament\Forms\Components\RecordedDetailsKeyValue;
use Capell\PrivacyCenter\Filament\Resources\RetentionRules\Pages\CreateRetentionRule;
use Capell\PrivacyCenter\Filament\Resources\RetentionRules\Pages\EditRetentionRule;
use Capell\PrivacyCenter\Filament\Resources\RetentionRules\Pages\ListRetentionRules;
use Capell\PrivacyCenter\Models\ConsentRecord;
use Capell\PrivacyCenter\Models\PolicyAcceptance;
use Capell\PrivacyCenter\Models\PrivacyRequest;
use Capell\PrivacyCenter\Models\RetentionRule;
use Capell\PrivacyCenter\Providers\PrivacyCenterServiceProvider;
use Capell\PrivacyCenter\Support\PrivacyCenterSiteScope;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\PageRegistration;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rules\Unique;
use Override;

final class RetentionRuleResource extends Resource
{
    protected static ?string $cluster = PrivacyCenterCluster::class;

    protected static ?string $slug = 'retention-rules';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClock;

    protected static ?string $recordTitleAttribute = 'data_domain';

    /**
     * @return Builder<Model>
     */
    #[Override]
    public static function getEloquentQuery(): Builder
    {
        return PrivacyCenterSiteScope::apply(parent::getEloquentQuery(), includeShared: true);
    }

    #[Override]
    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            // Site staff can file a record only under a site they are assigned to; a record for
            // every site is left to global staff.
            Select::make('site_id')->helperText(__('capell-privacy-center::helpers.RetentionRuleResource.site_id'))->label(__('capell-privacy-center::privacy.admin.fields.site_id'))
                ->options(static fn (): array => PrivacyCenterSiteScope::siteOptions())
                ->required(static fn (): bool => ! PrivacyCenterSiteScope::actorIsGlobal()),
            TextInput::make('data_domain')->helperText(__('capell-privacy-center::helpers.RetentionRuleResource.data_domain'))->label(__('capell-privacy-center::privacy.admin.fields.data_domain'))->required()->maxLength(120),
            Select::make('record_type')->helperText(__('capell-privacy-center::helpers.RetentionRuleResource.record_type'))->label(__('capell-privacy-center::privacy.admin.fields.record_type'))->options(self::recordTypeOptions())->required()->native(false)
                ->unique(modifyRuleUsing: static fn (Unique $rule, Get $get): Unique => $rule->where('site_id', is_numeric($get('site_id')) ? (int) $get('site_id') : null)->where('data_domain', is_string($get('data_domain')) ? $get('data_domain') : null)),
            TextInput::make('retention_days')->helperText(__('capell-privacy-center::helpers.RetentionRuleResource.retention_days'))->label(__('capell-privacy-center::privacy.admin.fields.retention_days'))->integer()->minValue(1)->required(),
            Select::make('action')->helperText(__('capell-privacy-center::helpers.RetentionRuleResource.action'))->label(__('capell-privacy-center::privacy.admin.fields.action'))->options(self::actionOptions())->required(),
            TextInput::make('legal_basis')->helperText(__('capell-privacy-center::helpers.RetentionRuleResource.legal_basis'))->label(__('capell-privacy-center::privacy.admin.fields.legal_basis'))->maxLength(255),
            Toggle::make('is_active')->helperText(__('capell-privacy-center::helpers.RetentionRuleResource.is_active'))->label(__('capell-privacy-center::privacy.admin.fields.is_active'))->default(true),
            TechnicalDetails::section([
                RecordedDetailsKeyValue::make('metadata')->helperText(__('capell-privacy-center::helpers.RetentionRuleResource.metadata'))->label(__('capell-privacy-center::privacy.admin.fields.metadata'))->columnSpanFull(),
            ]),
        ]);
    }

    #[Override]
    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('data_domain')->label(__('capell-privacy-center::privacy.admin.fields.data_domain'))->searchable()->sortable(),
            TextColumn::make('record_type')->label(__('capell-privacy-center::privacy.admin.fields.record_type'))->toggleable(),
            TextColumn::make('retention_days')->label(__('capell-privacy-center::privacy.admin.fields.retention_days'))->numeric()->sortable(),
            TextColumn::make('action')->label(__('capell-privacy-center::privacy.admin.fields.action'))->badge()->sortable(),
            IconColumn::make('is_active')->label(__('capell-privacy-center::privacy.admin.fields.is_active'))->boolean()->sortable(),
        ])->recordActions([
            self::dryRunRetentionAction(),
            self::runRetentionAction(),
        ]);
    }

    #[Override]
    public static function getModel(): string
    {
        return RetentionRule::class;
    }

    #[Override]
    public static function getNavigationLabel(): string
    {
        return __('capell-privacy-center::privacy.admin.resources.retention_rules');
    }

    #[Override]
    public static function shouldRegisterNavigation(): bool
    {
        return CapellCore::isPackageInstalled(PrivacyCenterServiceProvider::$packageName);
    }

    /**
     * @return array<string, PageRegistration>
     */
    #[Override]
    public static function getPages(): array
    {
        return [
            'index' => ListRetentionRules::route('/'),
            'create' => CreateRetentionRule::route('/create'),
            'edit' => EditRetentionRule::route('/{record}/edit'),
        ];
    }

    /**
     * @return array<string, string>
     */
    private static function actionOptions(): array
    {
        return collect(RetentionAction::cases())->mapWithKeys(fn (RetentionAction $action): array => [$action->value => $action->getLabel()])->all();
    }

    /**
     * Restricts the admin form to the record types the retention actions actually
     * implement, so a misconfigured rule fails at authoring time rather than
     * appearing to succeed at 3am while touching nothing (see ApplyRetentionRuleAction).
     *
     * @return array<class-string, string>
     */
    private static function recordTypeOptions(): array
    {
        return [
            ConsentRecord::class => __('capell-privacy-center::privacy.admin.record_types.consent_record'),
            PolicyAcceptance::class => __('capell-privacy-center::privacy.admin.record_types.policy_acceptance'),
            PrivacyRequest::class => __('capell-privacy-center::privacy.admin.record_types.privacy_request'),
        ];
    }

    private static function dryRunRetentionAction(): Action
    {
        return Action::make('dry_run_retention')
            ->label(__('capell-privacy-center::privacy.admin.actions.dry_run_retention'))
            ->authorize('update')
            ->icon('heroicon-o-eye')
            ->color('gray')
            ->action(function (RetentionRule $record): void {
                $result = ApplyRetentionRuleAction::run($record, dryRun: true);

                self::sendRetentionResultNotification($result, dryRun: true);
            });
    }

    private static function runRetentionAction(): Action
    {
        return Action::make('run_retention')
            ->label(__('capell-privacy-center::privacy.admin.actions.run_retention'))
            ->authorize('update')
            ->icon('heroicon-o-play')
            ->color('warning')
            ->requiresConfirmation()
            ->modalDescription(static fn (RetentionRule $record): string => (string) __('capell-privacy-center::privacy.admin.messages.retention_confirm.' . $record->action->value))
            ->action(function (RetentionRule $record): void {
                $result = ApplyRetentionRuleAction::run($record);

                self::sendRetentionResultNotification($result, dryRun: false);
            });
    }

    private static function sendRetentionResultNotification(RetentionExecutionResultData $result, bool $dryRun): void
    {
        Notification::make($dryRun ? 'privacy-retention-dry-run' : 'privacy-retention-run')
            ->title(__($dryRun
                ? 'capell-privacy-center::privacy.admin.messages.retention_dry_run'
                : 'capell-privacy-center::privacy.admin.messages.retention_run'))
            ->body(__('capell-privacy-center::privacy.admin.messages.retention_result', [
                'matched' => $result->matchedRecords,
                'affected' => $result->affectedRecords,
                'held' => $result->heldRecords,
            ]))
            ->success()
            ->send();
    }
}
