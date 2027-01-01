<?php

declare(strict_types=1);

namespace Capell\PrivacyCenter\Actions;

use Capell\PrivacyCenter\Enums\PrivacyRequestStatus;
use Capell\PrivacyCenter\Enums\PrivacyRequestType;
use Capell\PrivacyCenter\Exceptions\PrivacyManualReviewRequiredException;
use Capell\PrivacyCenter\Models\PrivacyRequest;
use Capell\PrivacyCenter\Models\PrivacyReviewCandidate;
use Capell\PrivacyCenter\Models\PrivacyReviewDelivery;
use Capell\PrivacyCenter\Support\PrivacySubjectEraserRegistry;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use LogicException;
use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;

final class MarkPrivacyRequestFulfilledAction
{
    use AsFake;
    use AsObject;

    /**
     * @param  array<string, mixed>  $workflowPayload
     */
    public function handle(
        PrivacyRequest $privacyRequest,
        array $workflowPayload = [],
        ?CarbonInterface $fulfilledAt = null,
    ): PrivacyRequest {
        $registry = resolve(PrivacySubjectEraserRegistry::class);
        // Work from the persisted request, not a possibly stale instance, so the
        // candidate locks below always match the live subject tuple.
        $live = PrivacyRequest::query()->findOrFail($privacyRequest->id);
        if (in_array($live->type, [PrivacyRequestType::Access, PrivacyRequestType::Export], true) && $live->subject !== null) {
            $registry->detectCandidates($live->subject);
        }

        /** @var array{0: PrivacyRequest, 1: bool, 2: string|null} $outcome */
        $outcome = DB::transaction(function () use ($privacyRequest, $workflowPayload, $fulfilledAt, $registry, $live): array {
            // Lock candidates before the request, as delivery recording does, so
            // readiness, consumption and completion share one transaction.
            $registry->candidatesForSubject($live->subject_type, $live->subject_id)
                ->orderBy('id')->lockForUpdate()->get();
            $locked = PrivacyRequest::query()->whereKey($privacyRequest->id)->lockForUpdate()->firstOrFail();
            if ($locked->subject_type !== $live->subject_type || $locked->subject_id !== $live->subject_id) {
                // The subject changed between the snapshot and the request lock; the
                // candidate locks no longer cover it. Stop rather than continue unlocked.
                throw new LogicException('The privacy request subject changed during fulfilment; retry.');
            }

            if ($locked->status === PrivacyRequestStatus::Fulfilled) {
                return [$locked, false, null];
            }

            // Judged under the lock and before erasure, which clears the request's metadata with
            // the subject's, so only the call that fulfils a public request emails its requester.
            $public = NotifyPrivacyRequesterOfCompletionAction::isPublicRequest($locked);
            $locale = NotifyPrivacyRequesterOfCompletionAction::requesterLocale($locked);
            $result = $this->fulfil($locked, $workflowPayload, $fulfilledAt);

            return [$result, $public && $result->status === PrivacyRequestStatus::Fulfilled, $locale];
        });

        [$result, $notifyRequester, $locale] = $outcome;

        if ($notifyRequester) {
            NotifyPrivacyRequesterOfCompletionAction::run($result, $locale);
        }

        return $privacyRequest->refresh();
    }

    /** @param array<string, mixed> $workflowPayload */
    private function fulfil(PrivacyRequest $privacyRequest, array $workflowPayload, ?CarbonInterface $fulfilledAt): PrivacyRequest
    {
        if ($privacyRequest->status !== PrivacyRequestStatus::Processing) {
            throw new LogicException('Only an active processing privacy request can be fulfilled.');
        }

        $subject = $privacyRequest->subject;
        $needsSubject = in_array($privacyRequest->type, [PrivacyRequestType::Delete, PrivacyRequestType::Access, PrivacyRequestType::Export], true);
        if ($needsSubject && $privacyRequest->subject_type === null) {
            // A request that arrived with only an email address, such as one from the public
            // form, waits for staff to link the account it concerns.
            return $this->holdForReview($privacyRequest, subjectLink: true);
        }

        if ($privacyRequest->type === PrivacyRequestType::Delete) {
            if ($subject === null) {
                // The linked subject no longer resolves, so nothing can be erased for it here.
                return $this->holdForReview($privacyRequest);
            }

            try {
                $affectedRecords = AnonymizePrivacySubjectAction::run($subject, $privacyRequest->id);
            } catch (PrivacyManualReviewRequiredException $exception) {
                return $this->holdForReview($privacyRequest, $exception->contributor);
            }

            $privacyRequest->refresh();
            $workflowPayload = [
                'erasure_completed' => true,
                'erased_records' => $affectedRecords,
            ];
        }

        if (in_array($privacyRequest->type, [PrivacyRequestType::Access, PrivacyRequestType::Export], true)) {
            if ($subject === null) {
                $candidate = resolve(PrivacySubjectEraserRegistry::class)->unresolvedCandidatesForSubject(
                    $privacyRequest->subject_type,
                    $privacyRequest->subject_id,
                    $privacyRequest->type->value,
                    $privacyRequest->id,
                )->first();

                return $this->holdForReview($privacyRequest, $candidate?->contributor);
            }

            if (! BuildPrivacyExportAction::run($subject, $privacyRequest->type->value, $privacyRequest->id)->isComplete()) {
                return $this->holdForReview($privacyRequest);
            }
        }

        if ($workflowPayload === []) {
            $workflowPayload = $privacyRequest->workflow_payload ?? [];
        }

        unset($workflowPayload['requires_manual_review'], $workflowPayload['review_contributor'], $workflowPayload['requires_subject_link']);
        if (($workflowPayload['erasure_completed'] ?? null) === false) {
            unset($workflowPayload['erasure_completed']);
        }

        if ($subject !== null) {
            $resolutions = resolve(PrivacySubjectEraserRegistry::class)->candidates($subject)
                ->whereNotNull('resolved_at')->orderBy('id')->get()
                ->map(static fn (PrivacyReviewCandidate $candidate): array => [
                    'id' => $candidate->id,
                    'resolution' => $candidate->resolution?->value,
                ])->all();
            if ($resolutions !== []) {
                $workflowPayload['review_resolutions'] = $resolutions;
            }
        }

        if (in_array($privacyRequest->type, [PrivacyRequestType::Access, PrivacyRequestType::Export], true)) {
            PrivacyReviewDelivery::query()->forRequest($privacyRequest)->update(['consumed_at' => now()]);
        }

        $saved = $privacyRequest->forceFill([
            'status' => PrivacyRequestStatus::Fulfilled,
            'fulfilled_at' => $fulfilledAt ?? now(),
            'workflow_payload' => $workflowPayload === []
                ? null
                : $workflowPayload,
        ])->save();
        if (! $saved) {
            throw new LogicException('Privacy request fulfilment was cancelled.');
        }

        return $privacyRequest->refresh();
    }

    private function holdForReview(PrivacyRequest $privacyRequest, ?string $contributor = null, bool $subjectLink = false): PrivacyRequest
    {
        $workflowPayload = array_replace($privacyRequest->workflow_payload ?? [], [
            'requires_manual_review' => true,
            'erasure_completed' => false,
            'review_contributor' => $contributor,
        ]);
        if ($subjectLink) {
            $workflowPayload['requires_subject_link'] = true;
        } else {
            unset($workflowPayload['requires_subject_link']);
        }

        $privacyRequest->forceFill([
            'status' => PrivacyRequestStatus::Processing,
            'fulfilled_at' => null,
            'workflow_payload' => $workflowPayload,
        ])->save();

        return $privacyRequest->refresh();
    }
}
