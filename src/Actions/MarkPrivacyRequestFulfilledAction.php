<?php

declare(strict_types=1);

namespace Capell\PrivacyCenter\Actions;

use Capell\PrivacyCenter\Enums\PrivacyRequestStatus;
use Capell\PrivacyCenter\Enums\PrivacyRequestType;
use Capell\PrivacyCenter\Models\PrivacyRequest;
use Carbon\CarbonInterface;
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
        if ($privacyRequest->type === PrivacyRequestType::Delete) {
            $subject = $privacyRequest->subject;

            if ($subject === null) {
                throw new LogicException('A delete privacy request cannot be fulfilled without a resolvable subject.');
            }

            $affectedRecords = AnonymizePrivacySubjectAction::run($subject);
            $privacyRequest->refresh();
            $workflowPayload = [
                'erasure_completed' => true,
                'erased_records' => $affectedRecords,
            ];
        }

        $privacyRequest->forceFill([
            'status' => PrivacyRequestStatus::Fulfilled,
            'fulfilled_at' => $fulfilledAt ?? now(),
            'workflow_payload' => $workflowPayload === [] ? $privacyRequest->workflow_payload : $workflowPayload,
        ])->save();

        return $privacyRequest->refresh();
    }
}
