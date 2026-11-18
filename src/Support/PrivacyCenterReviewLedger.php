<?php

declare(strict_types=1);

namespace Capell\PrivacyCenter\Support;

use Capell\Core\Contracts\Privacy\PrivacyReviewLedger;
use Capell\Core\Data\Privacy\OpenPrivacyReviewData;
use Capell\Core\Data\Privacy\PrivacySubject;
use Capell\PrivacyCenter\Actions\ResolvePrivacyReviewCandidateAction;
use Capell\PrivacyCenter\Enums\PrivacyRequestStatus;
use Capell\PrivacyCenter\Enums\PrivacyReviewResolution;
use Capell\PrivacyCenter\Models\PrivacyRequest;
use Capell\PrivacyCenter\Models\PrivacyReviewCandidate;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\Schema;
use LogicException;
use Override;

/**
 * Privacy Center's review holds, read and settled for packages through Core's ledger contract.
 */
final class PrivacyCenterReviewLedger implements PrivacyReviewLedger
{
    /** Request statuses that still have an erasure in progress. */
    private const array OPEN_REQUEST_STATUSES = [
        PrivacyRequestStatus::Submitted,
        PrivacyRequestStatus::Verifying,
        PrivacyRequestStatus::Processing,
    ];

    #[Override]
    public function retained(string $contributor): array
    {
        if (! $this->hasCandidates()) {
            return [];
        }

        $retained = [];

        foreach (PrivacyReviewCandidate::query()
            ->where('contributor', $contributor)
            ->whereNotNull('resolved_at')
            ->where('resolution', PrivacyReviewResolution::Retain->value)
            ->sharedLock()
            ->get(['candidate_type', 'candidate_id']) as $candidate) {
            $retained[$candidate->candidate_type][] = (int) $candidate->candidate_id;
        }

        return $retained;
    }

    #[Override]
    public function open(string $contributor, string $candidateType, array $candidateIds, bool $includeDelivered = false, bool $onOpenRequestsOnly = false): array
    {
        if ($candidateIds === [] || ! $this->hasCandidates()) {
            return [];
        }

        $query = PrivacyReviewCandidate::query()
            ->where('contributor', $contributor)
            ->where('candidate_type', $candidateType)
            ->whereIn('candidate_id', $candidateIds)
            ->where(static function (Builder $unsettled) use ($includeDelivered): void {
                $unsettled->whereNull('resolved_at');

                if ($includeDelivered) {
                    $unsettled->orWhere('resolution', PrivacyReviewResolution::Delivered->value);
                }
            });

        $requestsTable = (new PrivacyRequest)->getTable();

        if ($onOpenRequestsOnly && Schema::hasTable($requestsTable)) {
            // A hold left behind on a request that was rejected, cancelled or finished no longer protects an erasure.
            $candidatesTable = $query->getModel()->getTable();
            $query->whereExists(static fn (QueryBuilder $requests): QueryBuilder => $requests
                ->from($requestsTable)
                ->whereColumn($requestsTable . '.subject_type', $candidatesTable . '.subject_type')
                ->whereColumn($requestsTable . '.subject_id', $candidatesTable . '.subject_id')
                ->whereIn($requestsTable . '.status', array_map(static fn (PrivacyRequestStatus $status): string => $status->value, self::OPEN_REQUEST_STATUSES)));
        }

        return array_values($query->orderBy('id')->get()->map(static fn (PrivacyReviewCandidate $candidate): OpenPrivacyReviewData => new OpenPrivacyReviewData(
            reviewId: $candidate->id,
            contributor: $candidate->contributor,
            candidateType: $candidate->candidate_type,
            candidateId: (int) $candidate->candidate_id,
            subject: $candidate->subject_type !== null && $candidate->subject_id !== null
                ? ['type' => (string) $candidate->subject_type, 'id' => (string) $candidate->subject_id]
                : null,
        ))->all());
    }

    #[Override]
    public function resolve(OpenPrivacyReviewData $review, string $resolution, Model $resolver, string $note, string $channel): bool
    {
        $candidate = PrivacyReviewCandidate::query()->whereKey($review->reviewId)->firstOrFail();

        try {
            ResolvePrivacyReviewCandidateAction::run($candidate, PrivacyReviewResolution::from($resolution), $resolver, $note, $channel);
        } catch (LogicException $exception) {
            // A reviewer settled this hold at the same moment, which leaves their resolution in place. Any other
            // failure is real and must not be hidden.
            if ($candidate->refresh()->hasDurableResolution()) {
                return false;
            }

            throw $exception;
        }

        return true;
    }

    #[Override]
    public function held(PrivacySubject $subject, string $contributor, string $candidateType): array
    {
        $reference = $subject->reference();

        if ($reference === null || ! $this->hasCandidates()) {
            return [];
        }

        return array_values(PrivacyReviewCandidate::query()
            ->where('subject_type', $reference['type'])
            ->where('subject_id', $reference['id'])
            ->where('contributor', $contributor)
            ->where('candidate_type', $candidateType)
            ->pluck('candidate_id')
            ->filter(static fn (mixed $candidateId): bool => is_numeric($candidateId))
            ->map(static fn (mixed $candidateId): int => (int) $candidateId)
            ->all());
    }

    /** Whether the review holds table exists yet, such as before Privacy Center's migrations have run. */
    private function hasCandidates(): bool
    {
        return Schema::hasTable((new PrivacyReviewCandidate)->getTable());
    }
}
