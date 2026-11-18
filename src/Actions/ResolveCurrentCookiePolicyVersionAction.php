<?php

declare(strict_types=1);

namespace Capell\PrivacyCenter\Actions;

use Illuminate\Http\Request;
use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;

/**
 * The version of the cookie policy visitors consent under on this request's site, looked up once per
 * request and kept on the request, so it never outlives it. Public pages read it during rendering,
 * where queries are refused, so PrimeConsentPolicyVersion looks it up before the page renders.
 *
 * @method static string|null run(Request $request)
 */
final class ResolveCurrentCookiePolicyVersionAction
{
    use AsFake;
    use AsObject;

    public const string ATTRIBUTE = 'capell_privacy_center.cookie_policy_version';

    public function handle(Request $request): ?string
    {
        if (! $request->attributes->has(self::ATTRIBUTE)) {
            $policy = ResolveCurrentCookiePolicyAction::run(ResolveConsentSiteIdAction::run($request));
            $request->attributes->set(self::ATTRIBUTE, $policy?->version);
        }

        $version = $request->attributes->get(self::ATTRIBUTE);

        return is_string($version) ? $version : null;
    }
}
