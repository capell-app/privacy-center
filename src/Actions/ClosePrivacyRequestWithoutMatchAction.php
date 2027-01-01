<?php

declare(strict_types=1);

namespace Capell\PrivacyCenter\Actions;

use Capell\PrivacyCenter\Enums\PrivacyRequestStatus;
use Capell\PrivacyCenter\Enums\PrivacyRequestType;
use Capell\PrivacyCenter\Models\PrivacyRequest;
use Capell\PrivacyCenter\Support\PrivacyIdentifier;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use LogicException;
use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;

/**
 * Finishes a confirmed request that arrived with only an email address when no account uses that
 * address, so there is nothing to link, erase or copy. Staff see the outcome on the request; the
 * requester gets the same completion email as a request that did find their data, so the outcome
 * never reveals whether the address is known.
 *
 * @method static PrivacyRequest run(PrivacyRequest $privacyRequest, ?Model $closedBy = null)
 */
final class ClosePrivacyRequestWithoutMatchAction
{
    use AsFake;
    use AsObject;

    public const string OUTCOME = 'no_matching_person';

    public static function applies(PrivacyRequest $privacyRequest): bool
    {
        return $privacyRequest->status === PrivacyRequestStatus::Processing
            && $privacyRequest->verified_at !== null
            && $privacyRequest->subject_type === null
            && $privacyRequest->subject_id === null
            && is_string($privacyRequest->requester_email)
            && trim($privacyRequest->requester_email) !== ''
            && in_array($privacyRequest->type, [PrivacyRequestType::Delete, PrivacyRequestType::Access, PrivacyRequestType::Export], true);
    }

    public function handle(PrivacyRequest $privacyRequest, ?Model $closedBy = null): PrivacyRequest
    {
        $closed = DB::transaction(static function () use ($privacyRequest, $closedBy): PrivacyRequest {
            $locked = PrivacyRequest::query()->whereKey($privacyRequest->getKey())->lockForUpdate()->firstOrFail();

            if (! self::applies($locked)) {
                throw new LogicException('Only a verified, open request with an email address and no linked account can be closed without a match.');
            }

            // An account using the address must be linked and handled, never closed as unknown.
            if (LinkPrivacyRequestSubjectAction::make()->candidates($locked)->isNotEmpty()) {
                throw new LogicException("An account uses the requester's email address; link it instead.");
            }

            $payload = $locked->workflow_payload ?? [];
            unset($payload['requires_subject_link'], $payload['requires_manual_review'], $payload['review_contributor'], $payload['erasure_completed']);
            $payload['outcome'] = self::OUTCOME;

            $metadata = is_array($locked->metadata) ? $locked->metadata : [];
            $metadata['no_matching_person'] = [
                'recorded_at' => now()->toIso8601String(),
                'recorded_by_type' => PrivacyIdentifier::morphType($closedBy),
                'recorded_by_id' => $closedBy?->getKey(),
            ];

            $locked->forceFill([
                'status' => PrivacyRequestStatus::Fulfilled,
                'fulfilled_at' => now(),
                'workflow_payload' => $payload,
                'metadata' => $metadata,
            ])->save();

            return $locked->refresh();
        });

        if (NotifyPrivacyRequesterOfCompletionAction::isPublicRequest($closed)) {
            NotifyPrivacyRequesterOfCompletionAction::run($closed, NotifyPrivacyRequesterOfCompletionAction::requesterLocale($closed));
        }

        return $closed->refresh();
    }
}
