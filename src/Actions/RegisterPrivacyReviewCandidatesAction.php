<?php

declare(strict_types=1);

namespace Capell\PrivacyCenter\Actions;

use Capell\PrivacyCenter\Data\PrivacyReviewCandidateData;
use Capell\PrivacyCenter\Models\PrivacyReviewCandidate;
use Capell\PrivacyCenter\Support\PrivacyIdentifier;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;
use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;

final class RegisterPrivacyReviewCandidatesAction
{
    use AsFake;
    use AsObject;

    /** @param iterable<PrivacyReviewCandidateData> $candidates */
    public function handle(Model $subject, iterable $candidates): void
    {
        if (! $subject->exists || $subject->getKey() === null) {
            throw new InvalidArgumentException('Privacy review requires a persisted subject.');
        }

        foreach ($candidates as $candidate) {
            $now = now();
            // Use the base builder so Eloquent cannot add updated_at to the
            // conflict update: re-detection changes ONLY last_seen_at.
            PrivacyReviewCandidate::query()->toBase()->upsert([[
                'subject_type' => PrivacyIdentifier::morphType($subject),
                'subject_id' => $subject->getKey(),
                'site_id' => $candidate->siteId,
                'contributor' => $candidate->contributor,
                'candidate_type' => $candidate->candidateType,
                'candidate_id' => $candidate->candidateId,
                'reason' => $candidate->reason,
                'detected_at' => $now,
                'last_seen_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ]], ['subject_type', 'subject_id', 'contributor', 'candidate_type', 'candidate_id'], ['last_seen_at']);
        }
    }
}
