<?php

declare(strict_types=1);

namespace Capell\PrivacyCenter\Filament\Components;

use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Section;

/** Values that packages and auditors need and staff seldom do, closed until somebody opens them. */
final class TechnicalDetails
{
    /** @param list<Component> $components */
    public static function section(array $components): Section
    {
        return Section::make(__('capell-privacy-center::privacy.admin.technical_details'))
            ->schema($components)
            ->collapsed()
            ->columnSpanFull();
    }
}
