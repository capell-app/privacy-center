<?php

declare(strict_types=1);

namespace Capell\PrivacyCenter\Policies;

use Capell\PrivacyCenter\Models\PrivacyRequest;
use Capell\PrivacyCenter\Models\PrivacyReviewCandidate;
use Illuminate\Foundation\Auth\User;

final class PrivacyRequestPolicy extends AbstractPrivacyCenterResourcePolicy
{
    public function review(User $user, PrivacyRequest $request): bool
    {
        return $this->view($user, $request) && $this->update($user, $request);
    }

    public function reviewCandidate(User $user, PrivacyRequest $request, PrivacyReviewCandidate $candidate): bool
    {
        return $this->review($user, $request) && $this->canUseRecordSite($user, $candidate)
            && $request->subject_type !== null && $request->subject_id !== null
            && $request->subject_type === $candidate->subject_type
            && (string) $request->subject_id === (string) $candidate->subject_id;
    }

    protected static function subject(): string
    {
        return 'PrivacyRequest';
    }
}
