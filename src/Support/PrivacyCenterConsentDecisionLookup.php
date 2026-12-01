<?php

declare(strict_types=1);

namespace Capell\PrivacyCenter\Support;

use Capell\Core\Contracts\Privacy\ConsentDecisionLookup;
use Capell\Core\Contracts\Privacy\RevisesConsentDecisions;
use Capell\Core\Enums\ConsentDecision;
use Capell\PrivacyCenter\Actions\ResolveCurrentCookiePolicyAction;
use Capell\PrivacyCenter\Enums\ConsentDecision as RecordedDecision;
use Capell\PrivacyCenter\Enums\CookieCategory;
use Capell\PrivacyCenter\Models\ConsentPolicy;
use Capell\PrivacyCenter\Models\ConsentRecord;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Override;

/**
 * A consent subject's current decision on one site, answered from the Privacy Centre's stored consent records rather
 * than the visitor's cookie, so queued work honours a withdrawal it never heard about. The cookie is host-wide, so only
 * records made on the asked site count. The latest of them for the category decides, and a grant counts only while it
 * is unrevoked, unexpired and made under that site's current cookie policy version: a grant under an older policy is
 * Undecided, as the cookie runtime treats it.
 *
 * The latest record is the one with the highest ID, so the record queued work stamps and the record it is checked against
 * are picked by the same rule. IDs only increase, so a decision recorded after another always has the higher one.
 */
final readonly class PrivacyCenterConsentDecisionLookup implements ConsentDecisionLookup, RevisesConsentDecisions
{
    #[Override]
    public function decisionFor(string $subject, string $category, ?int $siteId): ConsentDecision
    {
        return $this->latestDecision($subject, $siteId, $category)['decision'] ?? ConsentDecision::Undecided;
    }

    #[Override]
    public function latestDecision(string $subject, ?int $siteId, string $category): ?array
    {
        $cookieCategory = CookieCategory::tryFrom($category);
        if ($subject === '' || ! $cookieCategory instanceof CookieCategory) {
            return null;
        }

        $record = ConsentRecord::query()
            ->where('consent_id', $subject)
            ->where('category', $cookieCategory->value)
            // The consent cookie is host-wide: a decision recorded on another site never answers for this one.
            ->where(static fn (Builder $query): Builder => $siteId === null ? $query->whereNull('site_id') : $query->where('site_id', $siteId))
            ->orderByDesc('id')
            ->first();

        $id = $record?->getKey();

        return $record instanceof ConsentRecord && is_numeric($id) ? ['id' => (int) $id, 'decision' => $this->judge($record, $siteId)] : null;
    }

    private function judge(ConsentRecord $record, ?int $siteId): ConsentDecision
    {
        if ($record->revoked_at !== null || $record->decision === RecordedDecision::Withdrawn) {
            return ConsentDecision::Denied;
        }

        $policy = ResolveCurrentCookiePolicyAction::run($siteId);
        if ($record->decision === RecordedDecision::Expired
            || ($record->expires_at instanceof CarbonImmutable && $record->expires_at->isPast())
            || $record->policy_version !== ($policy instanceof ConsentPolicy ? $policy->version : null)) {
            return ConsentDecision::Undecided;
        }

        return $record->decision === RecordedDecision::Granted ? ConsentDecision::Granted : ConsentDecision::Denied;
    }
}
