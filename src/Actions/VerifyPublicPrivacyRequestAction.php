<?php

declare(strict_types=1);

namespace Capell\PrivacyCenter\Actions;

use Capell\PrivacyCenter\Enums\PrivacyRequestStatus;
use Capell\PrivacyCenter\Enums\PrivacyVerificationMethod;
use Capell\PrivacyCenter\Models\PrivacyRequest;
use Capell\PrivacyCenter\Support\PrivacyIdentifier;
use Capell\PrivacyCenter\Support\PrivacyRequestIntake;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;
use Throwable;

/**
 * Confirms a public request once the visitor opens the emailed link, moving it into the
 * operator queue with email confirmation as the recorded check. Each link works once, only
 * before it expires and only on the site the request was made on.
 *
 * @method static PrivacyRequest|null run(string $reference, string $token, int $siteId, ?string $ip = null)
 */
final class VerifyPublicPrivacyRequestAction
{
    use AsFake;
    use AsObject;

    public static function usableRequest(string $reference, string $token, int $siteId, bool $lock = true): ?PrivacyRequest
    {
        $query = PrivacyRequest::query()
            ->where('reference', $reference)
            ->where('site_id', $siteId)
            ->where('status', PrivacyRequestStatus::Verifying);

        $privacyRequest = ($lock ? $query->lockForUpdate() : $query)->first();

        if (! $privacyRequest instanceof PrivacyRequest) {
            return null;
        }

        $intake = data_get($privacyRequest->metadata, 'public_intake');
        $hash = is_array($intake) ? ($intake['verification_token_hash'] ?? null) : null;
        $expiresAt = is_array($intake) ? ($intake['verification_expires_at'] ?? null) : null;

        if (! is_string($hash) || ! hash_equals($hash, PrivacyRequestIntake::tokenHash($token)) || ! is_string($expiresAt)) {
            return null;
        }

        try {
            $expired = CarbonImmutable::parse($expiresAt)->isPast();
        } catch (Throwable) {
            return null;
        }

        return $expired ? null : $privacyRequest;
    }

    public function handle(string $reference, string $token, int $siteId, ?string $ip = null): ?PrivacyRequest
    {
        return DB::transaction(static function () use ($reference, $token, $siteId, $ip): ?PrivacyRequest {
            $privacyRequest = self::usableRequest($reference, $token, $siteId);

            if (! $privacyRequest instanceof PrivacyRequest) {
                return null;
            }

            $now = CarbonImmutable::now();
            $metadata = is_array($privacyRequest->metadata) ? $privacyRequest->metadata : [];
            $metadata['public_intake'] = [
                'locale' => data_get($metadata, 'public_intake.locale'),
                'verified_ip_hash' => PrivacyIdentifier::hashNullable($ip),
            ];
            $privacyRequest->forceFill(['metadata' => $metadata])->save();

            return MarkPrivacyRequestVerifiedAction::run(
                $privacyRequest,
                $now,
                null,
                PrivacyVerificationMethod::EmailConfirmation,
                (string) __('capell-privacy-center::privacy.public.request_intake.verification_evidence', [
                    'time' => $now->toIso8601String(),
                ]),
            );
        });
    }
}
