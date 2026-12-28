<?php

declare(strict_types=1);

namespace Capell\PrivacyCenter\Support;

use Capell\Core\Contracts\Privacy\ConsentDecisionProvider;
use Capell\Core\Contracts\Privacy\IdentifiesConsentSubject;
use Capell\Core\Enums\ConsentDecision;
use Capell\Core\Support\Privacy\ConsentSettings;
use Capell\PrivacyCenter\Actions\KeepVisitorConsentOutOfStoredPagesAction;
use Capell\PrivacyCenter\Actions\ResolveCurrentCookiePolicyVersionAction;
use Capell\PrivacyCenter\Enums\CookieCategory;
use Illuminate\Http\Request;
use Override;

/**
 * Core's consent decisions from the visitor's Privacy Centre choice, read from their consent
 * cookie with the same rules as the browser runtime: an opt-out signal refuses the opt-out
 * categories, a choice made under an earlier cookie policy version is undecided, and a
 * category the visitor did not grant is refused. Nobody has decided until they choose.
 */
final readonly class PrivacyCenterConsentDecisionProvider implements ConsentDecisionProvider, IdentifiesConsentSubject
{
    public function __construct(private ConsentSettings $settings) {}

    #[Override]
    public function categories(): array
    {
        return array_map(static fn (CookieCategory $category): string => $category->value, CookieCategory::cases());
    }

    /**
     * Core's purposes (capell.privacy.consent.purposes), with Privacy Centre's own purpose map
     * (capell-privacy-center.consent.purposes) adding purposes Core does not name. Core's entry
     * wins for a purpose both name, so Privacy Centre's map cannot move a purpose such as
     * youtube out of the category the site set in Core.
     */
    #[Override]
    public function purposes(): array
    {
        $configured = config('capell-privacy-center.consent.purposes', []);
        $purposes = $this->settings->purposes();

        foreach (is_array($configured) ? $configured : [] as $purpose => $category) {
            $resolved = is_string($category) ? CookieCategory::tryFrom($category) : null;

            if (is_string($purpose) && $purpose !== '' && CookieCategory::tryFrom($purpose) === null && $resolved instanceof CookieCategory) {
                $purposes += [$purpose => $resolved->value];
            }
        }

        return $purposes;
    }

    #[Override]
    public function decide(string $purposeOrCategory, Request $request): ConsentDecision
    {
        $category = CookieCategory::tryFrom($purposeOrCategory)
            ?? CookieCategory::tryFrom($this->purposes()[$purposeOrCategory] ?? '');

        if (! $category instanceof CookieCategory) {
            return ConsentDecision::Undecided;
        }

        if ($category === CookieCategory::Essential) {
            return ConsentDecision::Granted;
        }

        // From here the answer is this visitor's own, "undecided" included.
        KeepVisitorConsentOutOfStoredPagesAction::run($request);

        if (ConsentOptOutSignal::fromRequest($request)->refuses($category)) {
            return ConsentDecision::Denied;
        }

        $state = ConsentCookie::decode($request->cookie(ConsentCookie::NAME));

        if ($state === null) {
            return ConsentDecision::Undecided;
        }

        if (! $state->isCurrentFor(ResolveCurrentCookiePolicyVersionAction::run($request))) {
            return ConsentDecision::Undecided;
        }

        return in_array($category, $state->grantedCategories, true) ? ConsentDecision::Granted : ConsentDecision::Denied;
    }

    /** The visitor's consent ID from their Privacy Centre cookie: the subject ConsentDecisionsChanged names. */
    #[Override]
    public function consentSubject(Request $request): ?string
    {
        return ConsentCookie::decode($request->cookie(ConsentCookie::NAME))?->consentId;
    }
}
