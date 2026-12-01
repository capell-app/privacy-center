<?php

declare(strict_types=1);

namespace Capell\PrivacyCenter\Actions;

use Capell\Core\Enums\ConsentDecision;
use Capell\Core\Events\ConsentDecisionsChanged;
use Capell\PrivacyCenter\Data\ConsentPreferencesData;
use Capell\PrivacyCenter\Data\ConsentRecordData;
use Capell\PrivacyCenter\Data\ConsentStateData;
use Capell\PrivacyCenter\Enums\CookieCategory;
use Capell\PrivacyCenter\Models\ConsentPolicy;
use Capell\PrivacyCenter\Models\ConsentRecord;
use Capell\PrivacyCenter\Support\ConsentOptOutSignal;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;
use Throwable;

/**
 * Records a visitor's cookie choice as proof of consent: one row per category, tied to the
 * site, the cookie policy version shown and the visitor's consent ID. Saving the same
 * choice again under the same version adds no rows.
 *
 * @method static ConsentStateData run(ConsentPreferencesData $preferences, ?ConsentStateData $previous, ?int $siteId, ?ConsentOptOutSignal $optOutSignal = null, string $surface = 'public_preferences')
 */
final class SaveConsentPreferencesAction
{
    use AsFake;
    use AsObject;

    public function handle(
        ConsentPreferencesData $preferences,
        ?ConsentStateData $previous,
        ?int $siteId,
        ?ConsentOptOutSignal $optOutSignal = null,
        string $surface = 'public_preferences',
    ): ConsentStateData {
        $optOutSignal ??= ConsentOptOutSignal::none();
        $policy = ResolveCurrentCookiePolicyAction::run($siteId);

        // Global Privacy Control and Do Not Track are the visitor's standing refusal of
        // tracking, so the opt-out categories stay denied whatever the form says.
        if ($optOutSignal->present()) {
            $preferences = new ConsentPreferencesData(array_values(array_filter(
                $preferences->grantedCategories,
                static fn (CookieCategory $category): bool => ! $optOutSignal->refuses($category),
            )));
        }

        $state = new ConsentStateData(
            consentId: $previous->consentId ?? (string) Str::uuid(),
            policyVersion: $policy?->version,
            grantedCategories: array_values(array_filter(
                $preferences->grantedCategories,
                static fn (CookieCategory $category): bool => $category !== CookieCategory::Essential,
            )),
        );

        if ($this->alreadyRecorded($state, $preferences, $siteId)) {
            // Nothing new was written, so there is no revision: listeners have nothing newer to clear.
            $this->announce($state, $siteId, null);

            return $state;
        }

        // The first ID this save writes, taken inside its own transaction: a concurrent save can never lend it a newer one.
        $revision = DB::transaction(function () use ($preferences, $state, $siteId, $policy, $optOutSignal, $surface): ?int {
            $first = null;
            foreach ($preferences->consentRecords() as $record) {
                $stored = RecordConsentAction::run(new ConsentRecordData(
                    category: $record->category,
                    decision: $record->decision,
                    siteId: $siteId,
                    policyId: $policy instanceof ConsentPolicy ? $policy->id : null,
                    policyVersion: $state->policyVersion,
                    consentId: $state->consentId,
                    evidence: array_filter([
                        'surface' => $surface,
                        'global_privacy_control' => $optOutSignal->globalPrivacyControl ?: null,
                        'do_not_track' => $optOutSignal->doNotTrack ?: null,
                    ], static fn (mixed $value): bool => $value !== null),
                ));
                $id = $stored->getKey();
                $first ??= is_numeric($id) ? (int) $id : null;
            }

            return $first;
        });

        $this->announce($state, $siteId, $revision);

        return $state;
    }

    /**
     * Tells server-side integrations holding work for this visitor what they decided, so they can clear it at once.
     * Sent on every save, a repeat included: listeners must be idempotent.
     */
    private function announce(ConsentStateData $state, ?int $siteId, ?int $revision): void
    {
        $decisions = [];
        foreach (CookieCategory::cases() as $category) {
            $decisions[$category->value] = $category === CookieCategory::Essential || in_array($category, $state->grantedCategories, true)
                ? ConsentDecision::Granted : ConsentDecision::Denied;
        }

        $event = new ConsentDecisionsChanged($state->consentId, $siteId, $decisions, $revision);
        // Dispatched once the consent records have committed, including under a caller's outer transaction, and never
        // allowed to fail the save: the visitor's choice is recorded and their cookie must still be set. Integrations
        // must not depend on hearing it; ConsentDecisionLookup answers from the committed records.
        DB::afterCommit(static function () use ($event): void {
            try {
                event($event);
            } catch (Throwable $exception) {
                report($exception);
            }
        });
    }

    private function alreadyRecorded(ConsentStateData $state, ConsentPreferencesData $preferences, ?int $siteId): bool
    {
        $latest = ConsentRecord::query()
            ->where('consent_id', $state->consentId)
            ->where(static fn ($query) => $siteId === null ? $query->whereNull('site_id') : $query->where('site_id', $siteId))
            ->orderByDesc('decided_at')
            ->orderByDesc('id')
            ->limit(count(CookieCategory::cases()) * 4)
            ->get()
            ->unique(static fn (ConsentRecord $record): string => $record->category->value);

        if ($latest->count() !== count(CookieCategory::cases())) {
            return false;
        }

        foreach ($latest as $record) {
            if ($record->policy_version !== $state->policyVersion
                || $record->revoked_at !== null
                || $record->decision !== $preferences->decisionFor($record->category)) {
                return false;
            }
        }

        return true;
    }
}
