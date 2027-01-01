<?php

declare(strict_types=1);

namespace Capell\PrivacyCenter\Filament\Resources\PrivacyRequests;

use BackedEnum;
use Capell\Admin\Support\Notifications\FailureReason;
use Capell\Core\Facades\CapellCore;
use Capell\PrivacyCenter\Actions\ClosePrivacyRequestWithoutMatchAction;
use Capell\PrivacyCenter\Actions\CreatePrivacyExportDeliveryAction;
use Capell\PrivacyCenter\Actions\LinkPrivacyRequestSubjectAction;
use Capell\PrivacyCenter\Actions\MarkPrivacyRequestFulfilledAction;
use Capell\PrivacyCenter\Actions\MarkPrivacyRequestVerifiedAction;
use Capell\PrivacyCenter\Actions\NotifyPrivacyRequesterOfCompletionAction;
use Capell\PrivacyCenter\Actions\RejectPrivacyRequestAction;
use Capell\PrivacyCenter\Enums\PrivacyRequestStatus;
use Capell\PrivacyCenter\Enums\PrivacyRequestType;
use Capell\PrivacyCenter\Enums\PrivacyVerificationMethod;
use Capell\PrivacyCenter\Exceptions\PrivacyExportUnavailableException;
use Capell\PrivacyCenter\Filament\Actions\ReviewPrivacyRequestAction;
use Capell\PrivacyCenter\Filament\Clusters\PrivacyCenterCluster;
use Capell\PrivacyCenter\Filament\Components\SiteColumn;
use Capell\PrivacyCenter\Filament\Components\TechnicalDetails;
use Capell\PrivacyCenter\Filament\Forms\Components\RecordedDetailsKeyValue;
use Capell\PrivacyCenter\Filament\Resources\PrivacyRequests\Pages\EditPrivacyRequest;
use Capell\PrivacyCenter\Filament\Resources\PrivacyRequests\Pages\ListPrivacyRequests;
use Capell\PrivacyCenter\Filament\Resources\PrivacyRequests\RelationManagers\ExportDeliveriesRelationManager;
use Capell\PrivacyCenter\Models\PrivacyRequest;
use Capell\PrivacyCenter\Providers\PrivacyCenterServiceProvider;
use Capell\PrivacyCenter\Support\PrivacyCenterSiteScope;
use Carbon\CarbonInterface;
use Filament\Actions\Action;
use Filament\Forms\Components\DateTimePicker;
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
use InvalidArgumentException;
use LogicException;
use Override;
use RuntimeException;

final class PrivacyRequestResource extends Resource
{
    protected static ?string $cluster = PrivacyCenterCluster::class;

    protected static ?string $slug = 'privacy-requests';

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
            TextInput::make('requester_email')->helperText(__('capell-privacy-center::helpers.PrivacyRequestResource.requester_email'))->label(__('capell-privacy-center::privacy.admin.fields.requester_email'))->disabled(),
            DateTimePicker::make('submitted_at')->label(__('capell-privacy-center::privacy.admin.fields.submitted_at'))->disabled(),
            DateTimePicker::make('due_at')->helperText(static fn (?PrivacyRequest $record): string => (string) ($record?->status === PrivacyRequestStatus::Verifying
                ? __('capell-privacy-center::helpers.PrivacyRequestResource.due_at_verifying')
                : __('capell-privacy-center::helpers.PrivacyRequestResource.due_at')))->label(__('capell-privacy-center::privacy.admin.fields.due_at'))
                // The deadline starts when the requester is confirmed, so there is nothing to edit before then.
                ->disabled(static fn (?PrivacyRequest $record): bool => $record?->status === PrivacyRequestStatus::Verifying)
                // A deadline stored by an earlier release must not show while the request is unverified.
                ->afterStateHydrated(static function (DateTimePicker $component, ?PrivacyRequest $record, mixed $state): void {
                    $component->state($record?->status === PrivacyRequestStatus::Verifying ? null : $state);
                }),
            DateTimePicker::make('verified_at')->label(__('capell-privacy-center::privacy.admin.fields.verified_at'))->disabled(),
            Select::make('verification_method')->label(__('capell-privacy-center::privacy.admin.fields.verification_method'))->options(PrivacyVerificationMethod::class)->disabled(),
            Textarea::make('verification_evidence')->label(__('capell-privacy-center::privacy.admin.fields.verification_evidence'))->disabled()->columnSpanFull(),
            DateTimePicker::make('fulfilled_at')->label(__('capell-privacy-center::privacy.admin.fields.fulfilled_at'))->disabled(),
            DateTimePicker::make('rejected_at')->label(__('capell-privacy-center::privacy.admin.fields.rejected_at'))->disabled(),
            TextInput::make('rejection_reason')->label(__('capell-privacy-center::privacy.admin.fields.rejection_reason'))->disabled(),
            TechnicalDetails::section([
                TextInput::make('email_hash')->helperText(__('capell-privacy-center::helpers.PrivacyRequestResource.email_hash'))->label(__('capell-privacy-center::privacy.admin.fields.email_hash'))->disabled(),
                RecordedDetailsKeyValue::make('workflow_payload')->helperText(__('capell-privacy-center::helpers.PrivacyRequestResource.workflow_payload'))->label(__('capell-privacy-center::privacy.admin.fields.workflow_payload'))->columnSpanFull(),
                RecordedDetailsKeyValue::make('metadata')->helperText(__('capell-privacy-center::helpers.PrivacyRequestResource.metadata'))->label(__('capell-privacy-center::privacy.admin.fields.metadata'))->columnSpanFull(),
            ]),
        ]);
    }

    #[Override]
    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('reference')->label(__('capell-privacy-center::privacy.admin.fields.reference'))->searchable()->sortable(),
                SiteColumn::make(),
                TextColumn::make('type')->label(__('capell-privacy-center::privacy.admin.fields.request_type'))->badge()->sortable(),
                TextColumn::make('status')->label(__('capell-privacy-center::privacy.admin.fields.status'))->badge()->sortable(),
                TextColumn::make('submitted_at')->label(__('capell-privacy-center::privacy.admin.fields.submitted_at'))->dateTime()->sortable(),
                TextColumn::make('due_at')->label(__('capell-privacy-center::privacy.admin.fields.due_at'))->dateTime()
                // No running deadline before the requester is confirmed, whatever an older release stored.
                    ->state(static fn (PrivacyRequest $record): ?CarbonInterface => $record->status === PrivacyRequestStatus::Verifying ? null : $record->due_at)
                    ->sortable(query: static fn (Builder $query, string $direction): Builder => $query
                        ->orderByRaw('case when status = ? then 1 else 0 end', [PrivacyRequestStatus::Verifying->value])
                        ->orderBy('due_at', $direction === 'desc' ? 'desc' : 'asc')),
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
                    ->query(static function (Builder $query): Builder {
                        /** @var Builder<PrivacyRequest> $query */
                        return $query->overdue();
                    }),
            ]);
    }

    #[Override]
    public static function getModel(): string
    {
        return PrivacyRequest::class;
    }

    #[Override]
    public static function getModelLabel(): string
    {
        return __('capell-privacy-center::privacy.admin.request_form.request');
    }

    #[Override]
    public static function getPluralModelLabel(): string
    {
        return __('capell-privacy-center::privacy.admin.request_form.requests');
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
                // An erasure takes the link to the account off the request, so the account is noted first.
                $account = $record->type === PrivacyRequestType::Delete ? $record->subject : null;

                try {
                    $result = MarkPrivacyRequestFulfilledAction::run($record);
                } catch (RuntimeException $runtimeException) {
                    Notification::make('privacy-request-not-finished')
                        ->title(__('capell-privacy-center::privacy.admin.messages.privacy_request_not_finished'))
                        ->body(FailureReason::of($runtimeException)->toHtml() . ' ' . e(__('capell-privacy-center::privacy.admin.messages.privacy_request_not_finished_body')))
                        ->danger()
                        ->persistent()
                        ->send();

                    return;
                }

                if ($result->status !== PrivacyRequestStatus::Fulfilled && data_get($result->workflow_payload, 'requires_subject_link') === true) {
                    Notification::make('privacy-request-subject-link-required')
                        ->title(__('capell-privacy-center::privacy.admin.messages.privacy_request_subject_link_required'))
                        ->body(__('capell-privacy-center::privacy.admin.messages.' . ($result->requester_email === null
                            ? 'privacy_request_subject_link_unavailable_body'
                            : 'privacy_request_subject_link_required_body')))
                        ->warning()
                        ->send();

                    return;
                }

                if ($result->status !== PrivacyRequestStatus::Fulfilled) {
                    Notification::make('privacy-request-manual-review')
                        ->title(__('capell-privacy-center::privacy.admin.messages.privacy_request_manual_review'))
                        ->warning()
                        ->send();

                    return;
                }

                self::sendFulfilledNotification($result);

                if ($account instanceof Model && $account->newQueryWithoutScopes()->whereKey($account->getKey())->exists()) {
                    Notification::make('privacy-request-account-remains')
                        ->title(__('capell-privacy-center::privacy.admin.messages.privacy_request_account_remains'))
                        ->body(__('capell-privacy-center::privacy.admin.messages.privacy_request_account_remains_body', ['account' => e(self::accountLabel($account))]))
                        ->warning()
                        ->persistent()
                        ->send();
                }
            });
    }

    public static function closeWithoutMatchAction(): Action
    {
        return Action::make('close_without_match')
            ->label(__('capell-privacy-center::privacy.admin.actions.close_without_match'))
            ->modalHeading(__('capell-privacy-center::privacy.admin.actions.close_without_match'))
            ->modalDescription(fn (PrivacyRequest $record): string => __('capell-privacy-center::privacy.admin.fulfilment.close_without_match', [
                'reference' => $record->reference,
                'type' => $record->type->getLabel(),
            ]))
            ->authorize('update')
            ->icon('heroicon-o-user-minus')
            ->visible(fn (PrivacyRequest $record): bool => ClosePrivacyRequestWithoutMatchAction::applies($record))
            ->requiresConfirmation()
            ->action(function (PrivacyRequest $record): void {
                $actor = auth()->user();

                try {
                    $result = ClosePrivacyRequestWithoutMatchAction::run($record, $actor instanceof Model ? $actor : null);
                } catch (LogicException) {
                    Notification::make('privacy-request-close-without-match-failed')
                        ->title(__('capell-privacy-center::privacy.admin.messages.privacy_request_close_without_match_failed'))
                        ->body(__('capell-privacy-center::privacy.admin.messages.privacy_request_close_without_match_failed_body'))
                        ->danger()
                        ->send();

                    return;
                }

                self::sendFulfilledNotification($result, 'privacy_request_closed_without_match');
            });
    }

    public static function linkSubjectAction(): Action
    {
        return Action::make('link_subject')
            ->label(__('capell-privacy-center::privacy.admin.actions.link_subject'))
            ->modalDescription(__('capell-privacy-center::privacy.admin.fulfilment.link_subject'))
            ->authorize('update')
            ->icon('heroicon-o-user-plus')
            ->visible(fn (PrivacyRequest $record): bool => $record->subject_type === null
                && $record->requester_email !== null
                && in_array($record->type, [PrivacyRequestType::Delete, PrivacyRequestType::Access, PrivacyRequestType::Export], true)
                && $record->status === PrivacyRequestStatus::Processing)
            ->schema([
                Select::make('subject_id')
                    ->label(__('capell-privacy-center::privacy.admin.fields.linked_account'))
                    ->helperText(__('capell-privacy-center::helpers.PrivacyRequestResource.linked_account'))
                    ->options(fn (PrivacyRequest $record): array => LinkPrivacyRequestSubjectAction::make()->candidates($record)
                        ->mapWithKeys(static fn (Model $account): array => [
                            self::accountKey($account) => self::accountLabel($account),
                        ])->all())
                    ->required(),
            ])
            ->action(function (PrivacyRequest $record, array $data): void {
                $actor = auth()->user();
                $subjectId = $data['subject_id'] ?? null;

                try {
                    if (! is_int($subjectId) && ! is_string($subjectId)) {
                        throw new InvalidArgumentException('Choose an account to link.');
                    }

                    LinkPrivacyRequestSubjectAction::run($record, $subjectId, $actor instanceof Model ? $actor : null);
                } catch (InvalidArgumentException|LogicException) {
                    Notification::make('privacy-request-subject-link-failed')
                        ->title(__('capell-privacy-center::privacy.admin.messages.privacy_request_subject_link_failed'))
                        ->danger()
                        ->send();

                    return;
                }

                Notification::make('privacy-request-subject-linked')
                    ->title(__('capell-privacy-center::privacy.admin.messages.privacy_request_subject_linked'))
                    ->success()
                    ->send();
            });
    }

    public static function rejectAction(): Action
    {
        return Action::make('reject')
            ->label(__('capell-privacy-center::privacy.admin.actions.reject'))
            ->modalDescription(__('capell-privacy-center::privacy.admin.fulfilment.reject'))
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
                } catch (PrivacyExportUnavailableException $privacyExportUnavailableException) {
                    Notification::make('privacy-export-link-failed')
                        ->title(__('capell-privacy-center::privacy.admin.messages.export_link_failed'))
                        ->body($privacyExportUnavailableException->getMessage())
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
            self::linkSubjectAction(),
            self::closeWithoutMatchAction(),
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
     * Confirms the outcome to staff and, when the requester could not be emailed, says so, so the
     * person still hears back.
     */
    private static function sendFulfilledNotification(PrivacyRequest $result, string $title = 'privacy_request_fulfilled'): void
    {
        $notification = Notification::make('privacy-request-fulfilled')
            ->title(__('capell-privacy-center::privacy.admin.messages.' . $title));

        if (NotifyPrivacyRequesterOfCompletionAction::failed($result)) {
            $notification
                ->body(__('capell-privacy-center::privacy.admin.messages.privacy_request_completion_email_failed'))
                ->warning()
                ->persistent()
                ->send();

            return;
        }

        $notification->success()->send();
    }

    private static function accountKey(Model $account): string
    {
        $key = $account->getKey();

        return is_int($key) || is_string($key) ? (string) $key : '';
    }

    private static function accountLabel(Model $account): string
    {
        $name = $account->getAttribute('name');
        $label = is_string($name) && trim($name) !== '' ? trim($name) : (string) __('capell-privacy-center::privacy.admin.fields.account');

        $key = $account->getKey();
        $label = is_int($key) || is_string($key) ? $label . ' (#' . $key . ')' : $label;

        // A soft-deleted account still holds the person's data, so it is offered but marked.
        return method_exists($account, 'trashed') && $account->trashed() === true
            ? $label . ' ' . __('capell-privacy-center::privacy.admin.fields.deleted_account_suffix')
            : $label;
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
