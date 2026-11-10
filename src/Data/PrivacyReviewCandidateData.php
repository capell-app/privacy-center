<?php

declare(strict_types=1);

namespace Capell\PrivacyCenter\Data;

use InvalidArgumentException;
use Spatie\LaravelData\Data;

final class PrivacyReviewCandidateData extends Data
{
    public function __construct(
        public string $contributor,
        public string $candidateType,
        public int $candidateId,
        public string $reason,
        public ?int $siteId = null,
    ) {
        if ($contributor === '' || strlen($contributor) > 64
            || $candidateType === '' || strlen($candidateType) > 255
            || ! in_array($reason, ['email_match', 'foreign_descendant', 'external_copy', 'unscoped'], true)
            || ($candidateType === 'unscoped' ? ($candidateId !== 0 || $reason !== 'unscoped') : ($candidateId < 1 || $reason === 'unscoped'))) {
            throw new InvalidArgumentException('Invalid privacy review candidate scope.');
        }
    }
}
