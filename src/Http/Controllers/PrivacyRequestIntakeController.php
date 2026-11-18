<?php

declare(strict_types=1);

namespace Capell\PrivacyCenter\Http\Controllers;

use Capell\PrivacyCenter\Actions\ResolveConsentSiteIdAction;
use Capell\PrivacyCenter\Actions\SubmitPublicPrivacyRequestAction;
use Capell\PrivacyCenter\Data\PublicPrivacyRequestData;
use Capell\PrivacyCenter\Enums\PrivacyRequestType;
use Capell\PrivacyCenter\Support\PrivacyRequestIntake;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

/**
 * The public form for asking a site for a copy of your data, its erasure, correction or an
 * objection. Every accepted submission gets the same answer, so it never reveals whether
 * an address is known.
 */
final class PrivacyRequestIntakeController
{
    /** Bots fill every field; people never see this one. */
    public const string HONEYPOT_FIELD = 'website';

    public static function siteIdOrAbort(Request $request): int
    {
        $siteId = ResolveConsentSiteIdAction::run($request);

        abort_unless($siteId !== null && PrivacyRequestIntake::enabledFor($siteId), Response::HTTP_NOT_FOUND);

        return $siteId;
    }

    public static function private(Response $response): Response
    {
        $response->headers->set('Cache-Control', 'private, no-store');
        $response->headers->set('X-Robots-Tag', 'noindex, nofollow');
        $response->headers->set('Referrer-Policy', 'no-referrer');

        return $response;
    }

    public function show(Request $request): Response
    {
        self::siteIdOrAbort($request);

        return self::private(response()->view('capell-privacy-center::requests.intake', [
            'types' => PrivacyRequestIntake::types(),
            'submitted' => session('capell_privacy_center_request_submitted') === true,
            'honeypot' => self::HONEYPOT_FIELD,
            'hours' => PrivacyRequestIntake::verificationHours(),
        ]));
    }

    public function store(Request $request): RedirectResponse
    {
        $siteId = self::siteIdOrAbort($request);

        $validated = $request->validate([
            'type' => ['required', Rule::in(array_map(static fn (PrivacyRequestType $type): string => $type->value, PrivacyRequestIntake::types()))],
            'email' => ['required', 'string', 'email', 'max:254'],
        ]);

        $honeypot = $request->input(self::HONEYPOT_FIELD);

        if (! is_string($honeypot) || trim($honeypot) === '') {
            SubmitPublicPrivacyRequestAction::run(new PublicPrivacyRequestData(
                type: PrivacyRequestType::from((string) $validated['type']),
                email: (string) $validated['email'],
                siteId: $siteId,
            ));
        }

        return to_route('capell-privacy-center.requests.show')
            ->with('capell_privacy_center_request_submitted', true);
    }
}
