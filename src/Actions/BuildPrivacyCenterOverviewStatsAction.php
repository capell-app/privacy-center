<?php

declare(strict_types=1);

namespace Capell\PrivacyCenter\Actions;

use Capell\PrivacyCenter\Enums\ConsentDecision;
use Capell\PrivacyCenter\Enums\PrivacyRequestStatus;
use Capell\PrivacyCenter\Models\ConsentRecord;
use Capell\PrivacyCenter\Models\PrivacyRequest;
use Capell\PrivacyCenter\Models\RetentionRule;
use Capell\PrivacyCenter\Support\PrivacyCenterOverviewStatsCache;
use Capell\PrivacyCenter\Support\PrivacyCenterSiteScope;
use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;

final class BuildPrivacyCenterOverviewStatsAction
{
    use AsFake;
    use AsObject;

    /**
     * @return array{consent_records: int, granted_consents: int, open_privacy_requests: int, active_retention_rules: int}
     */
    public function handle(): array
    {
        return PrivacyCenterOverviewStatsCache::remember(fn (): array => [
            'consent_records' => PrivacyCenterSiteScope::apply(ConsentRecord::query())->count(),
            'granted_consents' => PrivacyCenterSiteScope::apply(ConsentRecord::query())->where('decision', ConsentDecision::Granted->value)->count(),
            'open_privacy_requests' => PrivacyCenterSiteScope::apply(PrivacyRequest::query())
                ->whereIn('status', [
                    PrivacyRequestStatus::Submitted->value,
                    PrivacyRequestStatus::Verifying->value,
                    PrivacyRequestStatus::Processing->value,
                ])
                ->count(),
            'active_retention_rules' => PrivacyCenterSiteScope::apply(RetentionRule::query(), includeShared: true)->where('is_active', true)->count(),
        ], PrivacyCenterSiteScope::cacheKey());
    }
}
