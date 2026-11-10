<?php

declare(strict_types=1);

namespace Capell\PrivacyCenter\Http\Controllers;

use Capell\PrivacyCenter\Support\ConsentRuntimeScript;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Serves the public consent runtime as a same-origin script. The page carries a URL, never the code,
 * so cached HTML holds no per-request CSP nonce. The URL names the script's content hash, and only that
 * hash is cached for a year: any other version is sent to the current URL and never cached, so an old
 * page, a node still on the previous release or an arbitrary `v` cannot pin the wrong script.
 */
final class ShowConsentRuntimeScriptController
{
    public function __invoke(Request $request): Response|RedirectResponse
    {
        if ($request->query('v') !== ConsentRuntimeScript::version()) {
            return redirect(ConsentRuntimeScript::url(), Response::HTTP_FOUND)
                ->header('Cache-Control', 'no-store');
        }

        return response(ConsentRuntimeScript::contents(), Response::HTTP_OK, [
            'Content-Type' => 'text/javascript; charset=UTF-8',
            'Cache-Control' => 'public, max-age=31536000, immutable',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
