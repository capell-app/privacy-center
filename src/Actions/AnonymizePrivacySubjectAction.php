<?php

declare(strict_types=1);

namespace Capell\PrivacyCenter\Actions;

use Capell\PrivacyCenter\Exceptions\PrivacyManualReviewRequiredException;
use Capell\PrivacyCenter\Models\ConsentRecord;
use Capell\PrivacyCenter\Models\PolicyAcceptance;
use Capell\PrivacyCenter\Models\PrivacyExportDelivery;
use Capell\PrivacyCenter\Models\PrivacyRequest;
use Capell\PrivacyCenter\Support\PrivacyIdentifier;
use Capell\PrivacyCenter\Support\PrivacySubjectEraserRegistry;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;

/**
 * @method static int run(Model $subject, ?int $requestId = null)
 */
final class AnonymizePrivacySubjectAction
{
    use AsFake;
    use AsObject;

    public function handle(Model $subject, ?int $requestId = null): int
    {
        $subjectType = PrivacyIdentifier::morphType($subject) ?? $subject::class;
        $subjectId = $subject->getKey();

        $registry = resolve(PrivacySubjectEraserRegistry::class);
        // Detection must survive the exception that rolls back erasure. The
        // transactional readiness check below still runs before any writes.
        $registry->detectCandidates($subject);
        // Erasure held by another system starts only once nothing else holds the
        // request, and holds it until that system confirms. Both run outside the
        // erasure transaction so their records and queued work survive the hold.
        $registry->assertReadyForExternalErasure($subject, $requestId);
        $registry->prepareErasure($subject, $requestId);

        try {
            return DB::transaction(function () use ($subject, $subjectId, $subjectType, $requestId): int {
                resolve(PrivacySubjectEraserRegistry::class)->assertReady($subject, 'delete', $requestId);
                $affectedRecords = 0;

                $affectedRecords += ConsentRecord::query()
                    ->where('subject_type', $subjectType)
                    ->where('subject_id', $subjectId)
                    ->update([
                        'subject_type' => null,
                        'subject_id' => null,
                        'source_type' => null,
                        'source_id' => null,
                        'ip_hash' => null,
                        'user_agent_hash' => null,
                        'evidence' => null,
                        'metadata' => null,
                    ]);

                $affectedRecords += PolicyAcceptance::query()
                    ->where('subject_type', $subjectType)
                    ->where('subject_id', $subjectId)
                    ->update([
                        'subject_type' => null,
                        'subject_id' => null,
                        'ip_hash' => null,
                        'user_agent_hash' => null,
                        'metadata' => null,
                    ]);

                $requestIds = PrivacyRequest::query()
                    ->where('subject_type', $subjectType)
                    ->where('subject_id', $subjectId)
                    ->pluck('id');

                // The request being fulfilled keeps the address so staff can confirm the erasure
                // to the person; retention clears it with the rest of the closed request.
                PrivacyRequest::query()
                    ->where('subject_type', $subjectType)
                    ->where('subject_id', $subjectId)
                    ->when($requestId !== null, static fn (Builder $query): Builder => $query->whereKeyNot($requestId))
                    ->update(['requester_email' => null]);

                $affectedRecords += PrivacyRequest::query()
                    ->where('subject_type', $subjectType)
                    ->where('subject_id', $subjectId)
                    ->update([
                        'requester_type' => null,
                        'requester_id' => null,
                        'subject_type' => null,
                        'subject_id' => null,
                        'email_hash' => null,
                        'workflow_payload' => null,
                        'metadata' => null,
                        'verification_evidence' => null,
                    ]);

                // Erased data must not stay downloadable. The links are withdrawn once the requests are updated and so
                // locked, because a link being created at the same moment waits for that lock and is then refused.
                PrivacyExportDelivery::query()->whereIn('privacy_request_id', $requestIds)->whereNull('revoked_at')->update(['revoked_at' => now()]);

                $affectedRecords += resolve(PrivacySubjectEraserRegistry::class)->anonymize($subject, $requestId);

                PurgePrivacyExportDeliveriesAction::run(scope: PrivacyExportDelivery::query()->whereIn('privacy_request_id', $requestIds));

                return $affectedRecords;
            });
        } catch (PrivacyManualReviewRequiredException $privacyManualReviewRequiredException) {
            // A candidate may first appear during the transactional readiness
            // check. Preserve that exact snapshot after rollback, even if the
            // contributor no longer detects it when fulfilment is retried.
            if ($privacyManualReviewRequiredException->candidates !== []) {
                RegisterPrivacyReviewCandidatesAction::run($subject, $privacyManualReviewRequiredException->candidates);
            }

            throw $privacyManualReviewRequiredException;
        }
    }
}
