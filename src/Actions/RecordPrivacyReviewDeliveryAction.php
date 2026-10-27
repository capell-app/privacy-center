<?php

declare(strict_types=1);

namespace Capell\PrivacyCenter\Actions;

use Capell\PrivacyCenter\Enums\PrivacyRequestStatus;
use Capell\PrivacyCenter\Enums\PrivacyRequestType;
use Capell\PrivacyCenter\Models\PrivacyRequest;
use Capell\PrivacyCenter\Models\PrivacyReviewCandidate;
use Capell\PrivacyCenter\Models\PrivacyReviewDelivery;
use Capell\PrivacyCenter\Support\PrivacyIdentifier;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;
use LogicException;
use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;

final class RecordPrivacyReviewDeliveryAction
{
    use AsFake;
    use AsObject;

    public function handle(PrivacyReviewCandidate $candidate, PrivacyRequest $request, Model $resolver, string $caseReference): PrivacyReviewDelivery
    {
        return DB::transaction(function () use ($candidate, $request, $resolver, $caseReference): PrivacyReviewDelivery {
            // Match fulfilment's lock order: candidate before request.
            $locked = PrivacyReviewCandidate::query()->whereKey($candidate->getKey())->lockForUpdate()->firstOrFail();
            $request = PrivacyRequest::query()->whereKey($request->getKey())->lockForUpdate()->firstOrFail();
            $this->assertRecordable($locked, $request, $resolver, $caseReference);
            $delivery = new PrivacyReviewDelivery;
            $delivery->forceFill([
                'candidate_id' => $locked->id,
                'privacy_request_id' => $request->id,
                'request_reference' => $request->reference,
                'subject_type' => $request->subject_type,
                'subject_id' => $request->subject_id,
                'operation' => $request->type->value,
                'resolver_type' => PrivacyIdentifier::morphType($resolver),
                'resolver_id' => $resolver->getKey(),
                'case_reference' => $caseReference,
                'delivered_at' => now(),
            ])->save();
            Log::notice('Privacy review delivery recorded.', [
                'candidate_id' => $locked->id,
                'privacy_request_id' => $request->id,
                'subject_id' => $locked->subject_id,
                'resolver_id' => $resolver->getKey(),
            ]);

            return $delivery;
        });
    }

    public function assertRecordable(PrivacyReviewCandidate $candidate, PrivacyRequest $request, Model $resolver, string $caseReference): void
    {
        if (! $candidate->exists || ! $request->exists || ! $resolver->exists || $resolver->getKey() === null
            || $request->status !== PrivacyRequestStatus::Processing
            || preg_match('/\A[A-Za-z0-9][A-Za-z0-9._:\/#-]{0,499}\z/', $caseReference) !== 1
            || ! in_array($request->type, [PrivacyRequestType::Access, PrivacyRequestType::Export], true)
            || $request->subject_type === null || $request->subject_id === null
            || $request->subject_type !== $candidate->subject_type
            || (string) $request->subject_id !== (string) $candidate->subject_id) {
            throw new InvalidArgumentException('Invalid privacy review delivery audit or request scope.');
        }
        if ($candidate->deliveries()->forRequest($request)->exists()) {
            throw new LogicException('Privacy review delivery is already recorded for this request.');
        }
    }
}
