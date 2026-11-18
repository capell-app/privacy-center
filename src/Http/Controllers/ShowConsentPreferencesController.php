<?php

declare(strict_types=1);

namespace Capell\PrivacyCenter\Http\Controllers;

use Capell\PrivacyCenter\Actions\ResolveConsentSiteIdAction;
use Capell\PrivacyCenter\Actions\ResolveCurrentCookiePolicyAction;
use Capell\PrivacyCenter\Enums\CookieCategory;
use Capell\PrivacyCenter\Support\ConsentCookie;
use Capell\PrivacyCenter\Support\ConsentOptOutSignal;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

final class ShowConsentPreferencesController
{
    public function __invoke(Request $request): View
    {
        $policy = ResolveCurrentCookiePolicyAction::run(ResolveConsentSiteIdAction::run($request));
        $state = ConsentCookie::decode($request->cookie(ConsentCookie::NAME));
        $current = $state !== null && $state->isCurrentFor($policy?->version);

        return view('capell-privacy-center::consent.preferences', [
            'categories' => CookieCategory::cases(),
            // A choice made under an earlier policy version is shown unticked, so the visitor decides again.
            'granted' => $current ? $state->grantedCategories : [],
            'policyChanged' => $state !== null && ! $current,
            // An opt-out signal refuses these categories, so the form shows them off and locked.
            'refusedBySignal' => ConsentOptOutSignal::fromRequest($request)->refusedCategories(),
        ]);
    }
}
