<?php

declare(strict_types=1);

namespace Capell\PrivacyCenter\Actions;

use Capell\PrivacyCenter\Enums\PrivacyRequestStatus;
use Capell\PrivacyCenter\Enums\PrivacyVerificationMethod;
use Capell\PrivacyCenter\Models\PrivacyRequest;
use Capell\PrivacyCenter\Support\PrivacyRequestDeadline;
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
        $verifiedAt ??= now();

        // A request confirmed from a public link has no deadline until now, and one still holding
        // a deadline set at submission (opened before the clock started at verification) restarts
        // it. Any other request keeps the deadline it was opened or edited with.
        $startsClock = $privacyRequest->status === PrivacyRequestStatus::Verifying || $privacyRequest->due_at === null;

        $privacyRequest->forceFill([
            'status' => PrivacyRequestStatus::Processing,
            'due_at' => $startsClock ? PrivacyRequestDeadline::from($verifiedAt) : $privacyRequest->due_at,
            'verified_at' => $verifiedAt,
            'verified_by_type' => $verifiedBy?->getMorphClass(),
            'verified_by_id' => $verifiedBy?->getKey(),
            'verification_method' => $method,
            'verification_evidence' => $evidence === '' ? null : $evidence,
        ])->save();

        return $privacyRequest->refresh();
    }
}
