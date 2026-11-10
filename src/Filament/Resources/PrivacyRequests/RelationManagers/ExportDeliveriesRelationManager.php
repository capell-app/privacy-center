<?php

declare(strict_types=1);

namespace Capell\PrivacyCenter\Filament\Resources\PrivacyRequests\RelationManagers;

use BackedEnum;
use Capell\PrivacyCenter\Actions\PurgePrivacyExportDeliveriesAction;
use Capell\PrivacyCenter\Models\PrivacyExportDelivery;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;
use Override;

/**
 * The delivery log for a request: every download link, when it was used and whether it still works.
 */
final class ExportDeliveriesRelationManager extends RelationManager
{
    protected static string|BackedEnum|null $icon = Heroicon::OutlinedArrowDownTray;

    protected static string $relationship = 'exportDeliveries';

    protected static bool $shouldSkipAuthorization = true;

    #[Override]
    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return Gate::allows('view', $ownerRecord);
    }

    #[Override]
    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('capell-privacy-center::privacy.admin.export_deliveries.title');
    }

    #[Override]
    public function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('created_at')->label(__('capell-privacy-center::privacy.admin.export_deliveries.created_at'))->dateTime()->sortable(),
                TextColumn::make('expires_at')->label(__('capell-privacy-center::privacy.admin.export_deliveries.expires_at'))->dateTime(),
                TextColumn::make('download_count')
                    ->label(__('capell-privacy-center::privacy.admin.export_deliveries.downloads'))
                    ->formatStateUsing(static fn (int $state, PrivacyExportDelivery $record): string => $state . ' / ' . $record->max_downloads),
                TextColumn::make('first_downloaded_at')->label(__('capell-privacy-center::privacy.admin.export_deliveries.first_downloaded_at'))->dateTime()->placeholder('—'),
                TextColumn::make('last_downloaded_at')->label(__('capell-privacy-center::privacy.admin.export_deliveries.last_downloaded_at'))->dateTime()->placeholder('—'),
                TextColumn::make('state')
                    ->label(__('capell-privacy-center::privacy.admin.export_deliveries.state'))
                    ->badge()
                    ->state(static fn (PrivacyExportDelivery $record): string => __('capell-privacy-center::privacy.admin.export_deliveries.states.' . match (true) {
                        $record->revoked_at !== null => 'withdrawn',
                        $record->isUsable() => 'active',
                        default => 'expired',
                    })),
            ])
            ->recordActions([
                Action::make('revoke_export_link')
                    ->label(__('capell-privacy-center::privacy.admin.actions.revoke_export_link'))
                    ->icon('heroicon-o-no-symbol')
                    ->color('danger')
                    ->requiresConfirmation()
                    ->visible(fn (PrivacyExportDelivery $record): bool => $record->revoked_at === null && $record->purged_at === null && Gate::allows('update', $this->getOwnerRecord()))
                    ->action(function (PrivacyExportDelivery $record): void {
                        Gate::authorize('update', $this->getOwnerRecord());

                        $record->forceFill(['revoked_at' => CarbonImmutable::now()])->save();
                        PurgePrivacyExportDeliveriesAction::run(scope: PrivacyExportDelivery::query()->whereKey($record->getKey()));

                        Notification::make('privacy-export-link-revoked')
                            ->title(__('capell-privacy-center::privacy.admin.messages.export_delivery_revoked'))
                            ->success()
                            ->send();
                    }),
            ])
            ->defaultSort('created_at', 'desc');
    }

    #[Override]
    protected function canCreate(): bool
    {
        return false;
    }
}
