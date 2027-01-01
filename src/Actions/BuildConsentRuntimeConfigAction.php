<?php

declare(strict_types=1);

namespace Capell\PrivacyCenter\Actions;

use Capell\PrivacyCenter\Enums\CookieCategory;
use Capell\PrivacyCenter\Support\ConsentCookie;
use Capell\PrivacyCenter\Support\ConsentOptOutSignal;
use Capell\PrivacyCenter\Support\ConsentSignalCookies;
use Capell\PrivacyCenter\Support\ConsentSiteReference;
use Capell\PrivacyCenter\Support\ConsentTraces;
use Capell\PrivacyCenter\Support\PrivacyCenterConsentDecisionProvider;
use Illuminate\Http\Request;
use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;

/**
 * The public runtime's configuration. It is the same for every visitor to a site, so pages
 * that carry it stay cacheable; the visitor's own choice is read from their cookie.
 *
 * @method static array{version: string, cookie: string, signalPrefix: string, signalMaxAge: int, signalDomain: string|null, categories: list<string>, purposes: array<string, string>, optOutCategories: list<string>, endpoint: string, preferencesUrl: string, site: string|null, clear: array<string, list<string>>} run(Request $request)
 */
final class BuildConsentRuntimeConfigAction
{
    use AsFake;
    use AsObject;

    /**
     * @return array{version: string, cookie: string, signalPrefix: string, signalMaxAge: int, signalDomain: string|null, categories: list<string>, purposes: array<string, string>, optOutCategories: list<string>, endpoint: string, preferencesUrl: string, site: string|null, clear: array<string, list<string>>}
     */
    public function handle(Request $request): array
    {
        return [
            'version' => ResolveCurrentCookiePolicyVersionAction::run($request) ?? '',
            'cookie' => ConsentCookie::NAME,
            'signalPrefix' => ConsentSignalCookies::PREFIX,
            'signalMaxAge' => ConsentSignalCookies::lifetimeMinutes() * 60,
            'signalDomain' => ConsentSignalCookies::sessionDomain(),
            'categories' => array_map(static fn (CookieCategory $category): string => $category->value, CookieCategory::cases()),
            'purposes' => resolve(PrivacyCenterConsentDecisionProvider::class)->purposes(),
            // Global Privacy Control or Do Not Track refuses these, as Core's runtime does.
            'optOutCategories' => array_map(static fn (CookieCategory $category): string => $category->value, ConsentOptOutSignal::refusableCategories()),
            'endpoint' => route('capell-privacy-center.consent.store', absolute: false),
            'preferencesUrl' => ConsentSiteReference::preferencesUrl($siteId = ResolveConsentSiteIdAction::run($request), false),
            // An opaque reference to this page's site, sent back with a saved choice; it is the same for every visitor.
            'site' => $siteId !== null ? ConsentSiteReference::for($siteId) : null,
            // Removed from the browser once the visitor refuses the category.
            'clear' => ConsentTraces::byCategory(),
        ];
    }
}
