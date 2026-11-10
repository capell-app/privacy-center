<?php

declare(strict_types=1);

namespace Capell\PrivacyCenter\Actions;

use Capell\PrivacyCenter\Enums\PrivacyRequestStatus;
use Capell\PrivacyCenter\Enums\PrivacyVerificationMethod;
use Capell\PrivacyCenter\Models\PrivacyRequest;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;

final class MarkPrivacyRequestVerifiedAction
{
    use AsFake;
    use AsObject;

    public function handle(
        PrivacyRequest $privacyRequest,
        ?CarbonInterface $verifiedAt = null,
        ?Model $verifiedBy = null,
        ?PrivacyVerificationMethod $method = null,
        ?string $evidence = null,
    ): PrivacyRequest {
        $evidence = $evidence === null ? null : trim($evidence);

        $privacyRequest->forceFill([
            'status' => PrivacyRequestStatus::Processing,
            'verified_at' => $verifiedAt ?? now(),
            'verified_by_type' => $verifiedBy?->getMorphClass(),
            'verified_by_id' => $verifiedBy?->getKey(),
            'verification_method' => $method,
            'verification_evidence' => $evidence === '' ? null : $evidence,
        ])->save();

        return $privacyRequest->refresh();
    }
}
