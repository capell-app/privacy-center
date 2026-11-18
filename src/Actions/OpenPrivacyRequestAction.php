<?php

declare(strict_types=1);

namespace Capell\PrivacyCenter\Actions;

use Capell\PrivacyCenter\Data\PrivacyRequestData;
use Capell\PrivacyCenter\Enums\PrivacyRequestStatus;
use Capell\PrivacyCenter\Models\PrivacyRequest;
use Capell\PrivacyCenter\Support\PrivacyIdentifier;
use Capell\PrivacyCenter\Support\PrivacyRequestDeadline;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;

/**
 * @method static PrivacyRequest run(PrivacyRequestData $requestData, ?Model $requester = null, ?Model $subject = null)
 */
final class OpenPrivacyRequestAction
{
    use AsFake;
    use AsObject;

    public function handle(
        PrivacyRequestData $requestData,
        ?Model $requester = null,
        ?Model $subject = null,
    ): PrivacyRequest {
        $submittedAt = $requestData->submittedAt ?? now();
        $dueAt = $requestData->dueAt ?? PrivacyRequestDeadline::from($submittedAt);

        return PrivacyRequest::query()->create([
            'site_id' => $requestData->siteId,
            'requester_type' => PrivacyIdentifier::morphType($requester),
            'requester_id' => $requester?->getKey(),
            'subject_type' => PrivacyIdentifier::morphType($subject),
            'subject_id' => $subject?->getKey(),
            'reference' => $this->uniqueReference(),
            'type' => $requestData->type,
            'status' => PrivacyRequestStatus::Submitted,
            'email_hash' => PrivacyIdentifier::hashNullable($requestData->email),
            'requester_email' => $this->requesterEmail($requestData->email),
            'submitted_at' => $submittedAt,
            'due_at' => $dueAt,
            'workflow_payload' => $requestData->workflowPayload === [] ? null : $requestData->workflowPayload,
            'metadata' => $requestData->metadata === [] ? null : $requestData->metadata,
        ]);
    }

    private function requesterEmail(?string $email): ?string
    {
        $email = $email === null ? '' : trim($email);

        return $email === '' ? null : $email;
    }

    /**
     * A ULID cannot collide between two requests opened at the same moment, so the unique
     * index never rejects a valid request and no check-then-insert race is needed.
     */
    private function uniqueReference(): string
    {
        return 'PR-' . Str::upper((string) Str::ulid());
    }
}
