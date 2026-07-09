<?php

declare(strict_types=1);

namespace Capell\PrivacyCenter\Http\Controllers;

use Capell\PrivacyCenter\Actions\RecordConsentAction;
use Capell\PrivacyCenter\Data\ConsentPreferencesData;
use Capell\PrivacyCenter\Enums\CookieCategory;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

final class StoreConsentPreferencesController
{
    public function __invoke(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'categories' => ['array'],
            'categories.*' => [Rule::enum(CookieCategory::class)],
        ]);

        $preferences = ConsentPreferencesData::from($validated);

        foreach ($preferences->consentRecords() as $consentRecord) {
            RecordConsentAction::run($consentRecord);
        }

        return to_route('capell-privacy-center.consent.show')
            ->with('capell_privacy_center_consent_saved', true)
            ->cookie('capell_privacy_consent_saved', '1', 60 * 24 * 180, '/', null, null, false, false, 'Lax');
    }
}
