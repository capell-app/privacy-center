<?php

declare(strict_types=1);

namespace Capell\PrivacyCenter\Http\Controllers;

use Capell\PrivacyCenter\Actions\ResolveConsentSaveSiteAction;
use Capell\PrivacyCenter\Actions\ResolveConsentSiteIdAction;
use Capell\PrivacyCenter\Actions\ResolveCurrentCookiePolicyAction;
use Capell\PrivacyCenter\Enums\CookieCategory;
use Capell\PrivacyCenter\Support\ConsentCookie;
use Capell\PrivacyCenter\Support\ConsentOptOutSignal;
use Capell\PrivacyCenter\Support\ConsentSiteReference;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

final class ShowConsentPreferencesController
{
    public function __invoke(Request $request): View
    {
        $siteId = null;
        $unresolved = null;
        if (is_string($request->query('site'))) {
            // Opened from a site's banner: the page belongs to the site its reference names, as a save would.
            try {
                $siteId = ResolveConsentSaveSiteAction::run($request, false);
            } catch (ValidationException) {
                $unresolved = (string) __('capell-privacy-center::privacy.public.consent.site_unknown');
            }
        } else {
            $siteId = ResolveConsentSiteIdAction::run($request);
        }

        $policy = ResolveCurrentCookiePolicyAction::run($siteId);
        $state = ConsentCookie::decode($request->cookie(ConsentCookie::NAME));
        $current = $state !== null && $state->isCurrentFor($policy?->version);

        return view('capell-privacy-center::consent.preferences', [
            'categories' => CookieCategory::cases(),
            // A choice made under an earlier policy version is shown unticked, so the visitor decides again.
            'granted' => $current ? $state->grantedCategories : [],
            'policyChanged' => $state !== null && ! $current,
            // An opt-out signal refuses these categories, so the form shows them off and locked.
            // Posted back with the choice, so the save is recorded for this page's site whatever the Referer says.
            'siteReference' => $siteId !== null ? ConsentSiteReference::for($siteId) : null,
            // A reference that names no site served here is said plainly, and the form then saves only on a single-site host.
            'siteUnresolved' => $unresolved,
            'refusedBySignal' => ConsentOptOutSignal::fromRequest($request)->refusedCategories(),
        ]);
    }
}
