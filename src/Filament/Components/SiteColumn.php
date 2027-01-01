<?php

declare(strict_types=1);

namespace Capell\PrivacyCenter\Filament\Components;

use Capell\PrivacyCenter\Support\PrivacyCenterSiteScope;
use Filament\Tables\Columns\TextColumn;

/** Says which site a row belongs to, for staff who see the rows of more than one. */
final class SiteColumn
{
    public static function make(): TextColumn
    {
        return TextColumn::make('site.name')
            ->label(__('capell-privacy-center::privacy.admin.fields.site_id'))
            ->placeholder(__('capell-privacy-center::privacy.admin.fields.no_site'))
            ->visible(static fn (): bool => PrivacyCenterSiteScope::actorSeesSeveralSites())
            ->toggleable();
    }
}
