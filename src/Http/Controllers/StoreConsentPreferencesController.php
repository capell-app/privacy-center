<?php

declare(strict_types=1);

namespace Capell\PrivacyCenter\Http\Controllers;

use Capell\PrivacyCenter\Actions\ResolveConsentSaveSiteAction;
use Capell\PrivacyCenter\Actions\SaveConsentPreferencesAction;
use Capell\PrivacyCenter\Data\ConsentPreferencesData;
use Capell\PrivacyCenter\Enums\CookieCategory;
use Capell\PrivacyCenter\Support\ConsentCookie;
use Capell\PrivacyCenter\Support\ConsentOptOutSignal;
use Capell\PrivacyCenter\Support\ConsentSignalCookies;
use Capell\PrivacyCenter\Support\ConsentSiteReference;
use Capell\PrivacyCenter\Support\ConsentTraces;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

final class StoreConsentPreferencesController
{
    public function __invoke(Request $request): JsonResponse|RedirectResponse
    {
        $validated = $request->validate([
            'categories' => ['array', 'max:' . count(CookieCategory::cases())],
            'categories.*' => [Rule::enum(CookieCategory::class)],
            'surface' => ['nullable', Rule::in(['public_preferences', 'banner'])],
            'site' => ['nullable', 'string', 'size:32'],
        ]);

        // Rejected with a 422 before anything is recorded when the page's site cannot be established unambiguously.
        $siteId = ResolveConsentSaveSiteAction::run($request);
        $surface = is_string($validated['surface'] ?? null) ? $validated['surface'] : 'public_preferences';

        $state = SaveConsentPreferencesAction::run(
            ConsentPreferencesData::from($validated),
            ConsentCookie::decode($request->cookie(ConsentCookie::NAME)),
            $siteId,
            ConsentOptOutSignal::fromRequest($request),
            $surface,
        );

        $cookies = array_filter([ConsentCookie::expireDomainWide(), ConsentCookie::make($state), ...ConsentSignalCookies::forState($state), ...ConsentTraces::expired($request, $state)]);

        $response = $request->expectsJson()
            ? response()->json([
                'version' => $state->policyVersion ?? '',
                'granted' => $state->grantedValues(),
            ])
            // Back to the same site's preference page, which the reference names.
            : redirect()->to(ConsentSiteReference::preferencesUrl($siteId))->with('capell_privacy_center_consent_saved', true);

        foreach ($cookies as $cookie) {
            $response->withCookie($cookie);
        }

        return $response;
    }
}
