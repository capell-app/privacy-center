<?php

declare(strict_types=1);

namespace Capell\PrivacyCenter\Support;

use Capell\Core\Contracts\Privacy\PreparesPrivacyErasure;
use Capell\Core\Contracts\Privacy\ReviewsPrivacyErasure;
use Capell\Core\Data\Privacy\PrivacyReviewCandidateData as CorePrivacyReviewCandidateData;
use Capell\Core\Enums\PrivacyErasureMode;
use Capell\Core\Facades\CapellCore;
use Capell\Core\Support\Privacy\PrivacySubjectRegistry;
use Capell\PrivacyCenter\Actions\RegisterPrivacyReviewCandidatesAction;
use Capell\PrivacyCenter\Data\PrivacyReviewCandidateData;
use Capell\PrivacyCenter\Enums\PrivacyReviewResolution;
use Capell\PrivacyCenter\Exceptions\PrivacyManualReviewRequiredException;
use Capell\PrivacyCenter\Models\PrivacyRequest;
use Capell\PrivacyCenter\Models\PrivacyReviewCandidate;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;
use RuntimeException;

final class PrivacySubjectEraserRegistry
{
    /** Request metadata keys naming records an erasure deliberately kept: `retained.<package>.<reason>`. */
    public const string RETAINED_METADATA_PREFIX = 'retained.';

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

        $prepared = [];

        foreach ($this->legacyOnly($this->erasurePreparations, PreparesPrivacyErasure::class) as $key => $prepare) {
            $prepared[$key] = $prepare($subject);
        }

        $prepared += self::groupFromCore($this->coreRegistry()->prepareErasure(PrivacySubjectFactory::forModel($subject)));

        foreach ($prepared as $key => $candidates) {
            foreach ($candidates as $candidate) {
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

        foreach ($this->legacyOnly($this->erasers) as $eraser) {
            $affectedRecords += max(0, $eraser($subject));
        }

        $result = $this->coreRegistry()->erase(PrivacySubjectFactory::forModel($subject), PrivacyErasureMode::Delete);

        // A package that failed has not erased the person's data: the request must not be reported fulfilled.
        // Erasers are safe to repeat, so the whole erasure runs again once the failure is fixed.
        if ($result->failures !== []) {
            // An eraser that refuses records still awaiting a reviewer throws the manual-review exception, which Core
            // records only by class. Any such refusal parks the whole request for review, even beside a genuine
            // failure: the request is not fulfilled either way, a reviewer must act before it can be, and erasers are
            // safe to repeat, so the genuine failure is retried when the request runs again after review.
            foreach ($result->failures as $failure) {
                if ($failure->exceptionClass !== null && is_a($failure->exceptionClass, PrivacyManualReviewRequiredException::class, true)) {
                    throw new PrivacyManualReviewRequiredException($failure->contributor);
                }
            }

            throw new RuntimeException(sprintf(
                'Privacy erasure did not finish for: %s.',
                implode(', ', array_map(static fn ($failure): string => $failure->contributor, $result->failures)),
            ));
        }

        $retained = [];
        foreach ($result->receipts as $receipt) {
            $affectedRecords += max(0, $receipt->affectedRecords);

            foreach ($receipt->retainedRecords as $reason => $ids) {
                $retained[self::RETAINED_METADATA_PREFIX . $receipt->contributor . '.' . $reason] = implode(', ', $ids);
            }
        }

        $this->recordRetainedRecords($requestId, $retained);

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
        if (($this->coreRegistry()->erasers()[$contributor] ?? null) instanceof ReviewsPrivacyErasure) {
            return $this->coreRegistry()->honoursRetainedScopes($contributor);
        }

        return $this->retainedScopes[$contributor] ?? false;
    }

    public function detectCandidates(Model $subject): void
    {
        $detections = [];

        foreach ($this->legacyOnly($this->reviewChecks, ReviewsPrivacyErasure::class) as $key => $requiresReview) {
            $detections[$key] = $requiresReview($subject);
        }

        $detections += self::groupFromCore($this->coreRegistry()->reviewCandidates(PrivacySubjectFactory::forModel($subject)));

        foreach ($detections as $key => $detected) {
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

    /**
     * Whether a record that was recorded as erased is still there: its package still names it for this person. A copy
     * held by another system cannot be looked at from here, so it never counts as still there.
     */
    public function stillReportsErased(PrivacyReviewCandidate $candidate): bool
    {
        $subject = $candidate->subject;
        if ($candidate->resolution !== PrivacyReviewResolution::Erased || $candidate->reason === self::EXTERNAL_COPY || ! $subject instanceof Model) {
            return false;
        }

        $eraser = $this->coreRegistry()->erasers()[$candidate->contributor] ?? null;
        if ($eraser instanceof ReviewsPrivacyErasure) {
            $coreSubject = PrivacySubjectFactory::forModel($subject);
            $reported = $eraser->supports($coreSubject) ? $eraser->reviewCandidates($coreSubject) : [];
        } else {
            $reported = isset($this->reviewChecks[$candidate->contributor]) ? $this->reviewChecks[$candidate->contributor]($subject) : false;
        }

        if (is_bool($reported)) {
            return $reported && $candidate->candidate_type === 'unscoped';
        }

        foreach ($reported as $record) {
            if ($record->candidateType === $candidate->candidate_type && $record->candidateId === $candidate->candidate_id) {
                return true;
            }
        }

        return false;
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

    /**
     * How reviewers resolved one contributor's candidates of one type for the subject.
     *
     * @return array<int, string> resolution value keyed by candidate id
     */
    public function resolutionsFor(Model $subject, string $contributor, string $candidateType): array
    {
        if (! $this->usesDurableStorage()) {
            return [];
        }

        $resolutions = [];

        foreach ($this->candidates($subject)->where('contributor', $contributor)->where('candidate_type', $candidateType)
            ->whereNotNull('resolved_at')->orderBy('id')->get() as $candidate) {
            if ($candidate->resolution instanceof PrivacyReviewResolution) {
                $resolutions[(int) $candidate->candidate_id] = $candidate->resolution->value;
            }
        }

        return $resolutions;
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
        // Registration order first, then packages registered only with Core.
        return array_values(array_unique([...array_keys($this->erasers), ...array_keys($this->coreRegistry()->erasers())]));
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

    /**
     * Core candidates as Privacy Center candidates, grouped by contributor. Core keys never overlap the legacy
     * callbacks they are joined with: legacyOnly() drops a review check or preparation whose Core eraser implements the matching interface, and a Core eraser without it reports none.
     *
     * @param  list<CorePrivacyReviewCandidateData>  $candidates
     * @return array<string, list<PrivacyReviewCandidateData>>
     */
    private static function groupFromCore(array $candidates): array
    {
        $grouped = [];

        foreach ($candidates as $candidate) {
            $grouped[$candidate->contributor][] = self::fromCore($candidate);
        }

        return $grouped;
    }

    private static function fromCore(CorePrivacyReviewCandidateData $candidate): PrivacyReviewCandidateData
    {
        return new PrivacyReviewCandidateData(
            $candidate->contributor,
            $candidate->candidateType,
            $candidate->candidateId,
            $candidate->reason,
            $candidate->siteId,
        );
    }

    /**
     * Records on the request which records a package kept and why (for example submissions under legal hold), so
     * staff can see that the erasure deliberately left them and answer the person accordingly. Each entry is keyed
     * `retained.<package>.<reason>` and lists the record ids; it never holds the records' contents.
     *
     * @param  array<string, string>  $retained
     */
    private function recordRetainedRecords(?int $requestId, array $retained): void
    {
        if ($requestId === null || $retained === [] || ! $this->usesDurableStorage()) {
            return;
        }

        // The row lock only holds inside a transaction, so the read-modify-write cannot lose a concurrent metadata write.
        DB::transaction(static function () use ($requestId, $retained): void {
            $request = PrivacyRequest::query()->whereKey($requestId)->lockForUpdate()->first();

            if (! $request instanceof PrivacyRequest) {
                return;
            }

            $metadata = is_array($request->metadata) ? $request->metadata : [];
            $metadata = array_filter($metadata, static fn (mixed $_, int|string $key): bool => ! str_starts_with((string) $key, self::RETAINED_METADATA_PREFIX), ARRAY_FILTER_USE_BOTH);
            $request->forceFill(['metadata' => [...$metadata, ...$retained]])->save();
        });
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

    /**
     * Callbacks Core does not replace. A contributor's eraser registered with Core replaces its legacy eraser, so it
     * never runs twice. Its legacy review check or erasure preparation is replaced only when the Core eraser
     * implements the matching interface, so a package part-way through moving to Core keeps its holds.
     *
     * @template TCallback
     *
     * @param  array<string, TCallback>  $callbacks
     * @param  class-string|null  $capability  the Core interface that replaces this kind of callback
     * @return array<string, TCallback>
     */
    private function legacyOnly(array $callbacks, ?string $capability = null): array
    {
        $replaced = array_filter(
            $this->coreRegistry()->erasers(),
            static fn (object $eraser): bool => $capability === null || $eraser instanceof $capability,
        );

        return array_diff_key($callbacks, $replaced);
    }

    private function coreRegistry(): PrivacySubjectRegistry
    {
        return app(PrivacySubjectRegistry::class);
    }
}
