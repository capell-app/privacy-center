<?php

declare(strict_types=1);

namespace Capell\PrivacyCenter\Actions;

use Capell\PrivacyCenter\Data\PrivacyReviewItemData;
use Capell\PrivacyCenter\Enums\PrivacyRequestStatus;
use Capell\PrivacyCenter\Enums\PrivacyRequestType;
use Capell\PrivacyCenter\Models\PrivacyRequest;
use Capell\PrivacyCenter\Models\PrivacyReviewCandidate;
use Capell\PrivacyCenter\Models\PrivacyReviewDelivery;
use Capell\PrivacyCenter\Support\PrivacySubjectEraserRegistry;
use Illuminate\Support\Facades\Gate;
use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;

final class BuildPrivacyRequestReviewAction
{
    use AsFake;
    use AsObject;

    /** @return list<PrivacyReviewItemData> */
    public function handle(PrivacyRequest $request): array
    {
        $request = PrivacyRequest::query()->whereKey($request->id)->firstOrFail();
        Gate::authorize('review', $request);
        $registry = resolve(PrivacySubjectEraserRegistry::class);

        return array_values($registry->candidatesForSubject($request->subject_type, $request->subject_id)
            ->with(['deliveries' => fn ($query) => $query->where('privacy_request_id', $request->id)])
            ->orderBy('id')->get()
            ->filter(fn (PrivacyReviewCandidate $candidate): bool => Gate::allows('reviewCandidate', [$request, $candidate]))
            ->map(fn (PrivacyReviewCandidate $candidate): PrivacyReviewItemData => new PrivacyReviewItemData(
                resolutions: $this->resolutions($candidate, $request, $registry),
                stillThere: $registry->stillReportsErased($candidate),
                correctedFrom: $candidate->corrected_from,
                id: $candidate->id,
                contributor: $candidate->contributor,
                candidateType: $candidate->candidate_type,
                candidateId: $candidate->candidate_id,
                reason: $candidate->reason,
                blockedOperations: $registry->blockedOperations($candidate, $request->id),
                resolution: $candidate->resolution?->value,
                resolvedAt: $candidate->resolved_at?->toIso8601String(),
                resolverType: $candidate->resolver_type,
                resolverId: $candidate->resolver_id,
                resolvedVia: $candidate->resolved_via,
                caseReference: $candidate->resolution_note,
                deliveries: array_values($candidate->deliveries->map(fn (PrivacyReviewDelivery $delivery): string => __('capell-privacy-center::review.delivery_audit', [
                    'id' => $delivery->id, 'request' => $delivery->request_reference,
                    'operator' => $delivery->resolver_type . ':' . $delivery->resolver_id,
                    'case' => $delivery->case_reference, 'at' => $delivery->delivered_at->toIso8601String(),
                    'consumed' => $delivery->consumed_at?->toIso8601String() ?? '—',
                ]))->all()),
            ))->values()->all());
    }

    /** @return list<string> */
    private function resolutions(PrivacyReviewCandidate $candidate, PrivacyRequest $request, PrivacySubjectEraserRegistry $registry): array
    {
        if ($request->status !== PrivacyRequestStatus::Processing) {
            return [];
        }

        $options = match (true) {
            ! $candidate->hasDurableResolution() => ['unrelated', 'erased'],
            $registry->stillReportsErased($candidate) => ['unrelated'],
            default => [],
        };
        if (! $candidate->hasDurableResolution() && $candidate->candidate_type !== 'unscoped'
            && $registry->honoursRetainedScopes($candidate->contributor)) {
            $options[] = 'retain';
        }

        if (in_array($request->type, [PrivacyRequestType::Access, PrivacyRequestType::Export], true)
            && in_array($request->type->value, $registry->blockedOperations($candidate, $request->id), true)) {
            $options[] = 'delivered';
        }

        return $options;
    }
}
