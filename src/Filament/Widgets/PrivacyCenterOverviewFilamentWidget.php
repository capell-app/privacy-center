<?php

declare(strict_types=1);

namespace Capell\PrivacyCenter\Filament\Widgets;

use Capell\Admin\Contracts\CapellFilamentWidgetContract;
use Capell\Admin\Filament\Concerns\GatedByRoleAndSettings;
use Capell\PrivacyCenter\Actions\BuildPrivacyCenterOverviewStatsAction;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Support\Number;
use Override;

final class PrivacyCenterOverviewFilamentWidget extends StatsOverviewWidget implements CapellFilamentWidgetContract
{
    use GatedByRoleAndSettings;

    protected ?string $pollingInterval = null;

    /** @var list<string> */
    protected static array $rolesConfigKeys = ['administrator', 'super_admin'];

    protected static string $settingsKey = 'privacy_center_overview';

    /** @var int|string|array<string, int|null> */
    protected int|string|array $columnSpan = 'full';

    protected static ?int $sort = 35;

    /**
     * @return array<int, Stat>
     */
    #[Override]
    protected function getStats(): array
    {
        $stats = BuildPrivacyCenterOverviewStatsAction::run();

        return [
            Stat::make(__('capell-privacy-center::privacy.admin.widgets.consent_records'), (string) Number::format($stats['consent_records'], precision: 0, locale: app()->getLocale())),
            Stat::make(__('capell-privacy-center::privacy.admin.widgets.granted_consents'), (string) Number::format($stats['granted_consents'], precision: 0, locale: app()->getLocale())),
            Stat::make(__('capell-privacy-center::privacy.admin.widgets.open_privacy_requests'), (string) Number::format($stats['open_privacy_requests'], precision: 0, locale: app()->getLocale())),
            Stat::make(__('capell-privacy-center::privacy.admin.widgets.active_retention_rules'), (string) Number::format($stats['active_retention_rules'], precision: 0, locale: app()->getLocale())),
        ];
    }
}
