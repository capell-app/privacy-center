<?php

declare(strict_types=1);

namespace Capell\PrivacyCenter\Actions;

use Capell\Admin\Support\Auth\AccountLinkAddress;
use Capell\PrivacyCenter\Data\PrivacyRequestData;
use Capell\PrivacyCenter\Data\PublicPrivacyRequestData;
use Capell\PrivacyCenter\Enums\PrivacyRequestStatus;
use Capell\PrivacyCenter\Models\PrivacyRequest;
use Capell\PrivacyCenter\Notifications\PrivacyRequestVerificationNotification;
use Capell\PrivacyCenter\Support\PrivacyIdentifier;
use Capell\PrivacyCenter\Support\PrivacyRequestIntake;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;

/**
 * Records a request from the public form as unverified and emails a single-use confirmation
 * link. The visitor sees the same answer whatever happens here, so the form never reveals
 * whether an address is known or already has a request open.
 *
 * @method static void run(PublicPrivacyRequestData $data)
 */
final class SubmitPublicPrivacyRequestAction
{
    use AsFake;
    use AsObject;

    public function handle(PublicPrivacyRequestData $data): void
    {
        $emailHash = PrivacyIdentifier::hashNullable($data->email);
        $token = Str::random(64);
        $expiresAt = CarbonImmutable::now()->addHours(PrivacyRequestIntake::verificationHours());

        $privacyRequest = DB::transaction(function () use ($data, $emailHash, $token, $expiresAt): ?PrivacyRequest {
            $open = PrivacyRequest::query()
                ->where('site_id', $data->siteId)
                ->where('email_hash', $emailHash)
                ->where('type', $data->type)
                ->whereIn('status', [PrivacyRequestStatus::Submitted, PrivacyRequestStatus::Verifying, PrivacyRequestStatus::Processing])
                ->lockForUpdate()
                ->first();

            // An open request for the same thing is already being handled; a confirmed one
            // needs nothing more from the visitor, so no second email is sent.
            if ($open instanceof PrivacyRequest && $open->status !== PrivacyRequestStatus::Verifying) {
                return null;
            }

            $privacyRequest = $open ?? OpenPrivacyRequestAction::run(new PrivacyRequestData(
                type: $data->type,
                siteId: $data->siteId,
                email: $data->email,
            ));

            $metadata = is_array($privacyRequest->metadata) ? $privacyRequest->metadata : [];
            // Only the hash is stored, and a new link replaces any earlier one.
            $metadata['public_intake'] = [
                'verification_token_hash' => PrivacyRequestIntake::tokenHash($token),
                'verification_expires_at' => $expiresAt->toIso8601String(),
                // The language of the form, so the completion email is in it too, whoever finishes the request.
                'locale' => app()->getLocale(),
            ];

            $privacyRequest->forceFill([
                'status' => PrivacyRequestStatus::Verifying,
                // The response deadline starts when the visitor confirms the request is theirs.
                'due_at' => null,
                'metadata' => $metadata,
            ])->save();

            return $privacyRequest;
        });

        if (! $privacyRequest instanceof PrivacyRequest) {
            return;
        }

        // The signature proves the link is ours; expiry and single use are enforced against the
        // stored token, so an old link explains itself instead of failing with a bare error.
        $url = resolve(AccountLinkAddress::class)->trusted(URL::signedRoute('capell-privacy-center.requests.verify', [
            'reference' => $privacyRequest->reference,
            'token' => $token,
        ]));

        Notification::route('mail', $data->email)->notify(new PrivacyRequestVerificationNotification(
            reference: $privacyRequest->reference,
            type: $data->type,
            url: $url,
            expiresAt: $expiresAt,
        ));
    }
}
