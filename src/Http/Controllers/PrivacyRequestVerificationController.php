<?php

declare(strict_types=1);

namespace Capell\PrivacyCenter\Http\Controllers;

use Capell\PrivacyCenter\Actions\VerifyPublicPrivacyRequestAction;
use Capell\PrivacyCenter\Models\PrivacyRequest;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Opening the emailed link shows a confirm button rather than confirming at once, so a mail
 * scanner that follows links cannot confirm a request on the visitor's behalf.
 */
final class PrivacyRequestVerificationController
{
    public function show(Request $request, string $reference, string $token): Response
    {
        $siteId = PrivacyRequestIntakeController::siteIdOrAbort($request);

        if (! VerifyPublicPrivacyRequestAction::usableRequest($reference, $token, $siteId, lock: false) instanceof PrivacyRequest) {
            return $this->unavailable();
        }

        return PrivacyRequestIntakeController::private(response()->view('capell-privacy-center::requests.verify', [
            'action' => $request->fullUrl(),
            'reference' => null,
        ]));
    }

    public function confirm(Request $request, string $reference, string $token): Response
    {
        $siteId = PrivacyRequestIntakeController::siteIdOrAbort($request);

        $privacyRequest = VerifyPublicPrivacyRequestAction::run($reference, $token, $siteId, $request->ip());

        if (! $privacyRequest instanceof PrivacyRequest) {
            return $this->unavailable();
        }

        return PrivacyRequestIntakeController::private(response()->view('capell-privacy-center::requests.verify', [
            'action' => null,
            'reference' => $privacyRequest->reference,
        ]));
    }

    private function unavailable(): Response
    {
        return PrivacyRequestIntakeController::private(response()->view('capell-privacy-center::requests.verify', [
            'action' => null,
            'reference' => null,
        ], Response::HTTP_GONE));
    }
}
