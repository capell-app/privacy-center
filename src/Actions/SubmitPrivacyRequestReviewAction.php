<?php

declare(strict_types=1);

namespace Capell\PrivacyCenter\Actions;

use Capell\PrivacyCenter\Data\PrivacyReviewDecisionData;
use Capell\PrivacyCenter\Enums\PrivacyRequestStatus;
use Capell\PrivacyCenter\Enums\PrivacyReviewResolution;
use Capell\PrivacyCenter\Models\PrivacyRequest;
use Capell\PrivacyCenter\Models\PrivacyReviewCandidate;
use Capell\PrivacyCenter\Support\PrivacySubjectEraserRegistry;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use LogicException;
use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;

final class SubmitPrivacyRequestReviewAction
{
    use AsFake;
    use AsObject;

    public function handle(PrivacyRequest $request, PrivacyReviewDecisionData $decision): void
    {
        $operator = auth()->user();
        Gate::authorize('review', PrivacyRequest::query()->whereKey($request->id)->firstOrFail());
        abort_unless($operator instanceof Model, 403);

        try {
            DB::transaction(function () use ($request, $decision, $operator): void {
                // Match the existing delivery/fulfilment lock order and recheck live scope.
                $candidate = PrivacyReviewCandidate::query()->whereKey($decision->candidateId)->lockForUpdate()->firstOrFail();
                $request = PrivacyRequest::query()->whereKey($request->id)->lockForUpdate()->firstOrFail();
                Gate::authorize('review', $request);
                resolve(PrivacySubjectEraserRegistry::class)->candidatesForSubject($request->subject_type, $request->subject_id)
                    ->whereKey($candidate->id)->firstOrFail();
                Gate::authorize('reviewCandidate', [$request, $candidate]);
                if (! $decision->confirmed || $request->status !== PrivacyRequestStatus::Processing
                    || $decision->resolution === PrivacyReviewResolution::Linked) {
                    throw new InvalidArgumentException('Unsupported privacy review decision.');
                }

                if ($decision->resolution === PrivacyReviewResolution::Delivered) {
                    RecordPrivacyReviewDeliveryAction::run($candidate, $request, $operator, $decision->caseReference);
                } else {
                    ResolvePrivacyReviewCandidateAction::run($candidate, $decision->resolution, $operator, $decision->caseReference, via: 'admin');
                }
            });
        } catch (InvalidArgumentException|LogicException) {
            throw ValidationException::withMessages(['case_reference' => __('capell-privacy-center::review.invalid')]);
        }
    }
}
