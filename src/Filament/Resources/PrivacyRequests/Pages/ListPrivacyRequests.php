<?php

declare(strict_types=1);

namespace Capell\PrivacyCenter\Filament\Resources\PrivacyRequests\Pages;

use Capell\PrivacyCenter\Enums\PrivacyRequestStatus;
use Capell\PrivacyCenter\Filament\Components\RequestFormNotice;
use Capell\PrivacyCenter\Filament\Resources\PrivacyRequests\PrivacyRequestResource;
use Capell\PrivacyCenter\Models\PrivacyRequest;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;
use Override;

final class ListPrivacyRequests extends ListRecords
{
    private const array OPEN_STATUSES = [
        PrivacyRequestStatus::Submitted,
        PrivacyRequestStatus::Verifying,
        PrivacyRequestStatus::Processing,
    ];

    protected static string $resource = PrivacyRequestResource::class;

    /** An empty list says nothing by itself: whether visitors can send a request stands above it. */
    #[Override]
    public function content(Schema $schema): Schema
    {
        $schema = parent::content($schema);

        return $schema->components([
            RequestFormNotice::make(),
            ...$schema->getComponents(withHidden: true),
        ]);
    }

    /** @return array<string, Tab> */
    #[Override]
    public function getTabs(): array
    {
        /** @var Builder<PrivacyRequest> $query */
        $query = PrivacyRequestResource::getEloquentQuery()->reorder();
        $open = (clone $query)->whereIn('status', self::OPEN_STATUSES)->count();
        $overdue = $query->overdue()->count();

        return [
            'all' => Tab::make(__('capell-admin::generic.all')),
            'open' => Tab::make(__('capell-privacy-center::privacy.admin.tabs.open'))
                ->badge($open ?: null)
                ->badgeColor('warning')
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->whereIn('status', self::OPEN_STATUSES)),
            'overdue' => Tab::make(__('capell-privacy-center::privacy.admin.fields.overdue'))
                ->badge($overdue ?: null)
                ->badgeColor('danger')
                ->modifyQueryUsing(function (Builder $query): Builder {
                    /** @var Builder<PrivacyRequest> $query */
                    return $query->overdue();
                }),
            'closed' => Tab::make(__('capell-privacy-center::privacy.admin.tabs.closed'))
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->whereNotIn('status', self::OPEN_STATUSES)),
        ];
    }
}
