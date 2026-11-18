<?php

declare(strict_types=1);

namespace Capell\PrivacyCenter\Actions;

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
            return $state;
        }

        DB::transaction(function () use ($preferences, $state, $siteId, $policy, $optOutSignal, $surface): void {
            foreach ($preferences->consentRecords() as $record) {
                RecordConsentAction::run(new ConsentRecordData(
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
            }
        });

        return $state;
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
