<?php

declare(strict_types=1);

namespace Capell\PrivacyCenter\Http\Middleware;

use Capell\PrivacyCenter\Actions\ResolveCurrentCookiePolicyVersionAction;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Looks up the cookie policy version after the frontend has resolved the site and before the page
 * renders. The consent runtime in the page head and consent decisions made while rendering then read
 * it from the request instead of querying inside Blade.
 */
final class PrimeConsentPolicyVersion
{
    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        ResolveCurrentCookiePolicyVersionAction::run($request);

        return $next($request);
    }
}
