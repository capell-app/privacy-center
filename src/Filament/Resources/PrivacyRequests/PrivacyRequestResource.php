<?php

declare(strict_types=1);

namespace Capell\PrivacyCenter\Filament\Resources\PrivacyRequests;

use BackedEnum;
use Capell\Core\Facades\CapellCore;
use Capell\PrivacyCenter\Actions\CreatePrivacyExportDeliveryAction;
use Capell\PrivacyCenter\Actions\MarkPrivacyRequestFulfilledAction;
use Capell\PrivacyCenter\Actions\MarkPrivacyRequestVerifiedAction;
use Capell\PrivacyCenter\Actions\RejectPrivacyRequestAction;
use Capell\PrivacyCenter\Enums\PrivacyRequestStatus;
use Capell\PrivacyCenter\Enums\PrivacyRequestType;
use Capell\PrivacyCenter\Enums\PrivacyVerificationMethod;
use Capell\PrivacyCenter\Filament\Actions\ReviewPrivacyRequestAction;
use Capell\PrivacyCenter\Filament\Resources\PrivacyRequests\Pages\EditPrivacyRequest;
use Capell\PrivacyCenter\Filament\Resources\PrivacyRequests\Pages\ListPrivacyRequests;
use Capell\PrivacyCenter\Filament\Resources\PrivacyRequests\RelationManagers\ExportDeliveriesRelationManager;
use Capell\PrivacyCenter\Models\PrivacyRequest;
use Capell\PrivacyCenter\Providers\PrivacyCenterServiceProvider;
use Capell\PrivacyCenter\Support\PrivacyCenterSiteScope;
use Filament\Actions\Action;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\KeyValue;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\PageRegistration;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use LogicException;
use Override;

final class PrivacyRequestResource extends Resource
{
    protected static ?string $slug = 'privacy-center/privacy-requests';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedInboxStack;

    protected static ?string $recordTitleAttribute = 'reference';

    /**
     * @return Builder<Model>
     */
    #[Override]
    public static function getEloquentQuery(): Builder
    {
        return PrivacyCenterSiteScope::apply(parent::getEloquentQuery(), includeShared: false);
    }

    #[Override]
    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('reference')->label(__('capell-privacy-center::privacy.admin.fields.reference'))->disabled(),
            Select::make('type')->label(__('capell-privacy-center::privacy.admin.fields.request_type'))->options(self::typeOptions())->disabled(),
            Select::make('status')->label(__('capell-privacy-center::privacy.admin.fields.status'))->options(self::statusOptions())->disabled(),
            TextInput::make('email_hash')->helperText(__('capell-privacy-center::helpers.PrivacyRequestResource.email_hash'))->label(__('capell-privacy-center::privacy.admin.fields.email_hash'))->disabled(),
            DateTimePicker::make('submitted_at')->label(__('capell-privacy-center::privacy.admin.fields.submitted_at'))->disabled(),
            DateTimePicker::make('due_at')->helperText(__('capell-privacy-center::helpers.PrivacyRequestResource.due_at'))->label(__('capell-privacy-center::privacy.admin.fields.due_at')),
            DateTimePicker::make('verified_at')->label(__('capell-privacy-center::privacy.admin.fields.verified_at'))->disabled(),
            Select::make('verification_method')->label(__('capell-privacy-center::privacy.admin.fields.verification_method'))->options(PrivacyVerificationMethod::class)->disabled(),
            Textarea::make('verification_evidence')->label(__('capell-privacy-center::privacy.admin.fields.verification_evidence'))->disabled()->columnSpanFull(),
            DateTimePicker::make('fulfilled_at')->label(__('capell-privacy-center::privacy.admin.fields.fulfilled_at'))->disabled(),
            DateTimePicker::make('rejected_at')->label(__('capell-privacy-center::privacy.admin.fields.rejected_at'))->disabled(),
            TextInput::make('rejection_reason')->label(__('capell-privacy-center::privacy.admin.fields.rejection_reason'))->disabled(),
            KeyValue::make('workflow_payload')->helperText(__('capell-privacy-center::helpers.PrivacyRequestResource.workflow_payload'))->label(__('capell-privacy-center::privacy.admin.fields.workflow_payload'))->columnSpanFull(),
            KeyValue::make('metadata')->helperText(__('capell-privacy-center::helpers.PrivacyRequestResource.metadata'))->label(__('capell-privacy-center::privacy.admin.fields.metadata'))->columnSpanFull(),
        ]);
    }

    #[Override]
    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('reference')->label(__('capell-privacy-center::privacy.admin.fields.reference'))->searchable()->sortable(),
                TextColumn::make('type')->label(__('capell-privacy-center::privacy.admin.fields.request_type'))->badge()->sortable(),
                TextColumn::make('status')->label(__('capell-privacy-center::privacy.admin.fields.status'))->badge()->sortable(),
                TextColumn::make('submitted_at')->label(__('capell-privacy-center::privacy.admin.fields.submitted_at'))->dateTime()->sortable(),
                TextColumn::make('due_at')->label(__('capell-privacy-center::privacy.admin.fields.due_at'))->dateTime()->sortable(),
                TextColumn::make('fulfilled_at')->label(__('capell-privacy-center::privacy.admin.fields.fulfilled_at'))->dateTime()->toggleable(),
            ])
            ->filters([
                SelectFilter::make('type')
                    ->label(__('capell-privacy-center::privacy.admin.fields.request_type'))
                    ->options(self::typeOptions()),
                SelectFilter::make('status')
                    ->label(__('capell-privacy-center::privacy.admin.fields.status'))
                    ->options(self::statusOptions()),
                Filter::make('overdue')
                    ->label(__('capell-privacy-center::privacy.admin.fields.overdue'))
                    ->query(fn (Builder $query): Builder => $query
                        ->whereNotNull('due_at')
                        ->where('due_at', '<', now())
                        ->whereNotIn('status', [
                            PrivacyRequestStatus::Fulfilled->value,
                            PrivacyRequestStatus::Rejected->value,
                            PrivacyRequestStatus::Cancelled->value,
                        ])),
            ]);
    }

    #[Override]
    public static function getModel(): string
    {
        return PrivacyRequest::class;
    }

    #[Override]
    public static function getNavigationGroup(): string
    {
        return __('capell-privacy-center::privacy.admin.navigation_group');
    }

    #[Override]
    public static function getNavigationLabel(): string
    {
        return __('capell-privacy-center::privacy.admin.resources.privacy_requests');
    }

    #[Override]
    public static function shouldRegisterNavigation(): bool
    {
        return CapellCore::isPackageInstalled(PrivacyCenterServiceProvider::$packageName);
    }

    public static function markVerifiedAction(): Action
    {
        return Action::make('mark_verified')
            ->label(__('capell-privacy-center::privacy.admin.actions.mark_verified'))
            ->authorize('update')
            ->icon('heroicon-o-shield-check')
            ->color('info')
            ->visible(fn (PrivacyRequest $record): bool => in_array($record->status, [
                PrivacyRequestStatus::Submitted,
                PrivacyRequestStatus::Verifying,
            ], true))
            ->schema([
                Select::make('verification_method')
                    ->label(__('capell-privacy-center::privacy.admin.fields.verification_method'))
                    ->helperText(__('capell-privacy-center::helpers.PrivacyRequestResource.verification_method'))
                    ->options(PrivacyVerificationMethod::class)
                    ->required(),
                Textarea::make('verification_evidence')
                    ->label(__('capell-privacy-center::privacy.admin.fields.verification_evidence'))
                    ->helperText(__('capell-privacy-center::helpers.PrivacyRequestResource.verification_evidence'))
                    ->required()
                    ->maxLength(1000)
                    ->rows(3),
            ])
            ->requiresConfirmation()
            ->action(function (PrivacyRequest $record, array $data): void {
                $verifier = auth()->user();
                $method = $data['verification_method'] ?? null;

                MarkPrivacyRequestVerifiedAction::run(
                    privacyRequest: $record,
                    verifiedBy: $verifier instanceof Model ? $verifier : null,
                    method: $method instanceof PrivacyVerificationMethod ? $method : PrivacyVerificationMethod::tryFrom((string) $method),
                    evidence: (string) ($data['verification_evidence'] ?? ''),
                );

                Notification::make('privacy-request-verified')
                    ->title(__('capell-privacy-center::privacy.admin.messages.privacy_request_verified'))
                    ->success()
                    ->send();
            });
    }

    public static function markFulfilledAction(): Action
    {
        return Action::make('mark_fulfilled')
            ->label(fn (PrivacyRequest $record): string => __('capell-privacy-center::privacy.admin.actions.' . ($record->type === PrivacyRequestType::Delete ? 'erase_and_fulfil' : 'record_fulfilment')))
            ->modalHeading(fn (PrivacyRequest $record): string => __('capell-privacy-center::privacy.admin.actions.' . ($record->type === PrivacyRequestType::Delete ? 'erase_and_fulfil' : 'record_fulfilment')))
            ->modalDescription(fn (PrivacyRequest $record): string => __('capell-privacy-center::privacy.admin.fulfilment.' . match ($record->type) {
                PrivacyRequestType::Delete => 'delete',
                PrivacyRequestType::Access, PrivacyRequestType::Export => 'delivery',
                default => 'completion',
            }, ['reference' => $record->reference, 'type' => $record->type->getLabel()]))
            ->authorize('update')
            ->icon('heroicon-o-check-circle')
            ->color(fn (PrivacyRequest $record): string => $record->type === PrivacyRequestType::Delete ? 'danger' : 'success')
            ->visible(fn (PrivacyRequest $record): bool => $record->status === PrivacyRequestStatus::Processing)
            ->requiresConfirmation()
            ->action(function (PrivacyRequest $record): void {
                $result = MarkPrivacyRequestFulfilledAction::run($record);
                if ($result->status !== PrivacyRequestStatus::Fulfilled) {
                    Notification::make('privacy-request-manual-review')
                        ->title(__('capell-privacy-center::privacy.admin.messages.privacy_request_manual_review'))
                        ->warning()
                        ->send();

                    return;
                }

                Notification::make('privacy-request-fulfilled')
                    ->title(__('capell-privacy-center::privacy.admin.messages.privacy_request_fulfilled'))
                    ->success()
                    ->send();
            });
    }

    public static function rejectAction(): Action
    {
        return Action::make('reject')
            ->label(__('capell-privacy-center::privacy.admin.actions.reject'))
            ->authorize('update')
            ->icon('heroicon-o-x-circle')
            ->color('danger')
            ->visible(fn (PrivacyRequest $record): bool => ! in_array($record->status, [
                PrivacyRequestStatus::Fulfilled,
                PrivacyRequestStatus::Rejected,
                PrivacyRequestStatus::Cancelled,
            ], true))
            ->schema([
                Textarea::make('reason')
                    ->label(__('capell-privacy-center::privacy.admin.fields.rejection_reason'))
                    ->helperText(__('capell-privacy-center::helpers.PrivacyRequestResource.reason'))
                    ->required()
                    ->maxLength(255)
                    ->rows(3),
            ])
            ->requiresConfirmation()
            ->action(function (PrivacyRequest $record, array $data): void {
                RejectPrivacyRequestAction::run(
                    privacyRequest: $record,
                    reason: (string) $data['reason'],
                );

                Notification::make('privacy-request-rejected')
                    ->title(__('capell-privacy-center::privacy.admin.messages.privacy_request_rejected'))
                    ->success()
                    ->send();
            });
    }

    public static function createExportLinkAction(): Action
    {
        return Action::make('create_export_link')
            ->label(__('capell-privacy-center::privacy.admin.actions.create_export_link'))
            ->modalDescription(__('capell-privacy-center::privacy.admin.fulfilment.export_link'))
            ->authorize('update')
            ->icon('heroicon-o-link')
            ->visible(fn (PrivacyRequest $record): bool => $record->status === PrivacyRequestStatus::Fulfilled
                && in_array($record->type, [PrivacyRequestType::Access, PrivacyRequestType::Export], true))
            ->requiresConfirmation()
            ->action(function (PrivacyRequest $record): void {
                $actor = auth()->user();

                try {
                    $link = CreatePrivacyExportDeliveryAction::run($record, $actor instanceof Model ? $actor : null);
                } catch (LogicException $exception) {
                    Notification::make('privacy-export-link-failed')
                        ->title(__('capell-privacy-center::privacy.admin.messages.export_link_failed'))
                        ->body($exception->getMessage())
                        ->danger()
                        ->send();

                    return;
                }

                // Shown once, to the member of staff who created it; the signature is never stored.
                Notification::make('privacy-export-link-created')
                    ->title(__('capell-privacy-center::privacy.admin.messages.export_link_created'))
                    ->body(__('capell-privacy-center::privacy.admin.messages.export_link_body', [
                        'downloads' => $link->maxDownloads,
                        'expires' => $link->expiresAt->toDayDateTimeString(),
                        'url' => $link->url,
                    ]))
                    ->success()
                    ->persistent()
                    ->send();
            });
    }

    /**
     * @return array<Action>
     */
    public static function privacyRequestWorkflowActions(): array
    {
        return [
            ReviewPrivacyRequestAction::make(),
            self::markVerifiedAction(),
            self::markFulfilledAction(),
            self::createExportLinkAction(),
            self::rejectAction(),
        ];
    }

    /**
     * @return array<class-string>
     */
    #[Override]
    public static function getRelations(): array
    {
        return [
            ExportDeliveriesRelationManager::class,
        ];
    }

    /**
     * @return array<string, PageRegistration>
     */
    #[Override]
    public static function getPages(): array
    {
        return [
            'index' => ListPrivacyRequests::route('/'),
            'edit' => EditPrivacyRequest::route('/{record}/edit'),
        ];
    }

    /**
     * @return array<string, string>
     */
    private static function typeOptions(): array
    {
        return collect(PrivacyRequestType::cases())->mapWithKeys(fn (PrivacyRequestType $type): array => [$type->value => $type->getLabel()])->all();
    }

    /**
     * @return array<string, string>
     */
    private static function statusOptions(): array
    {
        return collect(PrivacyRequestStatus::cases())->mapWithKeys(fn (PrivacyRequestStatus $status): array => [$status->value => $status->getLabel()])->all();
    }
}
