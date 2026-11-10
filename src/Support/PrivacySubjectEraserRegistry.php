<?php

declare(strict_types=1);

namespace Capell\PrivacyCenter\Support;

use Capell\Core\Facades\CapellCore;
use Capell\PrivacyCenter\Actions\RegisterPrivacyReviewCandidatesAction;
use Capell\PrivacyCenter\Data\PrivacyReviewCandidateData;
use Capell\PrivacyCenter\Enums\PrivacyReviewResolution;
use Capell\PrivacyCenter\Exceptions\PrivacyManualReviewRequiredException;
use Capell\PrivacyCenter\Models\PrivacyRequest;
use Capell\PrivacyCenter\Models\PrivacyReviewCandidate;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;

final class PrivacySubjectEraserRegistry
{
    /** The review reason for a copy of the subject's data held by another system. */
    public const string EXTERNAL_COPY = 'external_copy';

    /** @var array<string, callable(Model): int> */
    private array $erasers = [];

    /** @var array<string, callable(Model): (bool|iterable<PrivacyReviewCandidateData>)> */
    private array $reviewChecks = [];

    /** @var array<string, bool> */
    private array $retainedScopes = [];

    /** @var array<string, callable(Model): iterable<PrivacyReviewCandidateData>> */
    private array $erasurePreparations = [];

    /**
     * Review callbacks report candidates before any erasure writes; boolean callbacks remain supported.
     *
     * A preparation callback starts erasure held outside this application, such as a mailing
     * provider's copy, which cannot finish inside the erasure transaction. It runs only for an
     * erasure, once the subject is otherwise ready, and returns the external erasures still
     * outstanding. Each one holds the request for review until it is resolved, so a request is
     * never fulfilled while another system still holds the person's data.
     *
     * @param  callable(Model): int  $eraser
     * @param  (callable(Model): (bool|iterable<PrivacyReviewCandidateData>))|null  $requiresReview
     * @param  (callable(Model): iterable<PrivacyReviewCandidateData>)|null  $prepareErasure
     */
    public function register(
        string $key,
        callable $eraser,
        ?callable $requiresReview = null,
        bool $honoursRetainedScopes = false,
        ?callable $prepareErasure = null,
    ): void {
        $this->erasers[$key] = $eraser;
        $this->retainedScopes[$key] = $honoursRetainedScopes;
        unset($this->reviewChecks[$key], $this->erasurePreparations[$key]);
        if ($requiresReview !== null) {
            $this->reviewChecks[$key] = $requiresReview;
        }
        if ($prepareErasure !== null) {
            $this->erasurePreparations[$key] = $prepareErasure;
        }
    }

    /**
     * Starts each contributor's external erasure and holds the request while any is outstanding.
     *
     * @throws PrivacyManualReviewRequiredException when an external erasure is still outstanding
     */
    public function prepareErasure(Model $subject, ?int $requestId = null): void
    {
        $outstanding = [];

        foreach ($this->erasurePreparations as $key => $prepare) {
            foreach ($prepare($subject) as $candidate) {
                if (! $candidate instanceof PrivacyReviewCandidateData || $candidate->contributor !== $key) {
                    throw new InvalidArgumentException('Privacy erasure contributor scope does not match its registry key.');
                }
                if ($candidate->reason !== self::EXTERNAL_COPY) {
                    throw new InvalidArgumentException('Privacy erasure preparation reports only external copies.');
                }
                $outstanding[] = $candidate;
            }
        }

        if ($outstanding === []) {
            return;
        }

        if (! $this->usesDurableStorage()) {
            throw new PrivacyManualReviewRequiredException($outstanding[0]->contributor, $outstanding);
        }

        RegisterPrivacyReviewCandidatesAction::run($subject, $outstanding);

        // An erasure already resolved by an operator (for example deleted by hand at a provider
        // with no deletion API) no longer holds the request.
        $unresolvedKeys = $this->unresolvedCandidates($subject, 'delete', $requestId)
            ->map(static fn (PrivacyReviewCandidate $candidate): string => self::candidateKey($candidate->contributor, $candidate->candidate_type, (int) $candidate->candidate_id))
            ->all();
        $held = array_values(array_filter(
            $outstanding,
            static fn (PrivacyReviewCandidateData $item): bool => in_array(self::candidateKey($item->contributor, $item->candidateType, $item->candidateId), $unresolvedKeys, true),
        ));

        if ($held !== []) {
            throw new PrivacyManualReviewRequiredException($held[0]->contributor, $held);
        }
    }

    public function anonymize(Model $subject, ?int $requestId = null): int
    {
        $this->assertReady($subject, 'delete', $requestId);
        $affectedRecords = 0;

        foreach ($this->erasers as $eraser) {
            $affectedRecords += max(0, $eraser($subject));
        }

        return $affectedRecords;
    }

    public function assertReady(Model $subject, string $operation = 'delete', ?int $requestId = null): void
    {
        $this->throwWhenUnresolved($this->unresolvedCandidates($subject, $operation, $requestId));
    }

    /**
     * Readiness for an erasure before external erasures are prepared: every hold except the
     * external copies, which preparation itself re-queues and reports.
     */
    public function assertReadyForExternalErasure(Model $subject, ?int $requestId = null): void
    {
        $this->throwWhenUnresolved($this->unresolvedCandidates($subject, 'delete', $requestId)
            ->reject(static fn (PrivacyReviewCandidate $candidate): bool => $candidate->reason === self::EXTERNAL_COPY)
            ->values());
    }

    /** @return Collection<int, PrivacyReviewCandidate> */
    public function unresolvedCandidates(Model $subject, string $operation = 'delete', ?int $requestId = null): Collection
    {
        $this->detectCandidates($subject);

        return $this->unresolvedCandidatesForSubject(PrivacyIdentifier::morphType($subject), $this->subjectId($subject), $operation, $requestId);
    }

    /** @return Collection<int, PrivacyReviewCandidate> */
    public function unresolvedCandidatesForSubject(?string $subjectType, int|string|null $subjectId, string $operation = 'delete', ?int $requestId = null): Collection
    {
        if (! in_array($operation, ['delete', 'access', 'export'], true)) {
            throw new InvalidArgumentException('Invalid privacy review operation.');
        }

        if (! $this->usesDurableStorage()) {
            return new Collection;
        }

        return $this->candidatesForSubject($subjectType, $subjectId)->orderBy('id')->get()
            ->filter(fn (PrivacyReviewCandidate $candidate): bool => ! $this->satisfiesOperation($candidate, $operation, $requestId))->values();
    }

    public function honoursRetainedScopes(string $contributor): bool
    {
        return $this->retainedScopes[$contributor] ?? false;
    }

    public function detectCandidates(Model $subject): void
    {
        foreach ($this->reviewChecks as $key => $requiresReview) {
            $detected = $requiresReview($subject);
            $candidates = is_bool($detected)
                ? ($detected ? [new PrivacyReviewCandidateData($key, 'unscoped', 0, 'unscoped')] : [])
                : $detected;
            // Validate and materialise generators before persisting any entries.
            $normalised = [];
            foreach ($candidates as $candidate) {
                if (! $candidate instanceof PrivacyReviewCandidateData || $candidate->contributor !== $key) {
                    throw new InvalidArgumentException('Privacy review contributor scope does not match its registry key.');
                }
                $normalised[] = $candidate;
            }
            if ($normalised === []) {
                continue;
            }
            // Optional consumers also use this registry without installing
            // Privacy Centre. Preserve their pre-existing fail-closed review
            // check; an installed package must always use its durable table.
            if (! $this->usesDurableStorage()) {
                throw new PrivacyManualReviewRequiredException($key);
            }
            RegisterPrivacyReviewCandidatesAction::run($subject, $normalised);
        }
    }

    /** @return Collection<int, PrivacyReviewCandidate> */
    public function resolvedCandidates(Model $subject, string $contributor, PrivacyReviewResolution $resolution): Collection
    {
        if (! $this->usesDurableStorage()) {
            return new Collection;
        }

        return $this->candidates($subject)->where('contributor', $contributor)
            ->whereNotNull('resolved_at')->where('resolution', $resolution->value)->orderBy('id')->get();
    }

    /** @return Builder<PrivacyReviewCandidate> */
    public function candidates(Model $subject): Builder
    {
        return $this->candidatesForSubject(PrivacyIdentifier::morphType($subject), $this->subjectId($subject));
    }

    /** @return Builder<PrivacyReviewCandidate> */
    public function candidatesForSubject(?string $subjectType, int|string|null $subjectId): Builder
    {
        return PrivacyReviewCandidate::query()
            ->where('subject_type', $subjectType)
            ->where('subject_id', $subjectId);
    }

    /**
     * @return list<string>
     */
    public function registeredKeys(): array
    {
        return array_keys($this->erasers);
    }

    /** @return list<string> */
    public function blockedOperations(PrivacyReviewCandidate $candidate, ?int $requestId = null): array
    {
        return array_values(array_filter(
            ['delete', 'access', 'export'],
            fn (string $operation): bool => ! $this->satisfiesOperation($candidate, $operation, $requestId),
        ));
    }

    private static function candidateKey(string $contributor, string $candidateType, int $candidateId): string
    {
        return $contributor . '|' . $candidateType . '|' . $candidateId;
    }

    /** @param Collection<int, PrivacyReviewCandidate> $candidates */
    private function throwWhenUnresolved(Collection $candidates): void
    {
        $candidate = $candidates->first();
        if ($candidate !== null) {
            throw new PrivacyManualReviewRequiredException($candidate->contributor, array_values($candidates
                ->map(static fn (PrivacyReviewCandidate $candidate): PrivacyReviewCandidateData => new PrivacyReviewCandidateData(
                    $candidate->contributor,
                    $candidate->candidate_type,
                    $candidate->candidate_id,
                    $candidate->reason,
                    $candidate->site_id,
                ))->all()));
        }
    }

    private function subjectId(Model $subject): int|string|null
    {
        $id = $subject->getKey();
        if (! is_int($id) && ! is_string($id) && $id !== null) {
            throw new InvalidArgumentException('Privacy review subject must have a scalar identifier.');
        }

        return $id;
    }

    private function satisfiesOperation(PrivacyReviewCandidate $candidate, string $operation, ?int $requestId = null): bool
    {
        // A copy held outside this application only concerns an erasure. It never withholds
        // what the application itself holds, and a provider hold can stay open indefinitely.
        if ($candidate->reason === self::EXTERNAL_COPY && $operation !== 'delete') {
            return true;
        }

        $durable = $candidate->hasDurableResolution() && match ($candidate->resolution) {
            PrivacyReviewResolution::Unrelated, PrivacyReviewResolution::Linked, PrivacyReviewResolution::Erased => true,
            PrivacyReviewResolution::Retain => $operation === 'delete' && $this->honoursRetainedScopes($candidate->contributor),
            default => false,
        };

        if ($durable) {
            return true;
        }
        if ($requestId === null || ! in_array($operation, ['access', 'export'], true)) {
            return false;
        }
        $request = PrivacyRequest::query()->find($requestId);
        if ($request === null || $request->type->value !== $operation
            || $request->subject_type !== $candidate->subject_type
            || (string) $request->subject_id !== (string) $candidate->subject_id) {
            return false;
        }

        return $candidate->deliveries()->forRequest($request)->exists();
    }

    private function usesDurableStorage(): bool
    {
        return CapellCore::isPackageInstalled('capell-app/privacy-center')
            || Schema::hasTable((new PrivacyReviewCandidate)->getTable());
    }
}
