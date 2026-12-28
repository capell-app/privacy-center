<?php

declare(strict_types=1);

namespace Capell\PrivacyCenter\Data;

use Spatie\LaravelData\Data;

final class PrivacyReviewItemData extends Data
{
    /**
     * @param  list<string>  $resolutions
     * @param  list<string>  $blockedOperations
     * @param  list<string>  $deliveries
     */
    public function __construct(
        public array $resolutions,
        public int $id,
        public string $contributor,
        public string $candidateType,
        public int $candidateId,
        public string $reason,
        public array $blockedOperations,
        public ?string $resolution,
        public ?string $resolvedAt,
        public ?string $resolverType,
        public ?int $resolverId,
        public ?string $resolvedVia,
        public ?string $caseReference,
        public array $deliveries,
        /** Recorded as erased, although the package still names the record. */
        public bool $stillThere = false,
        /** @var array<string, int|string|null>|null */
        public ?array $correctedFrom = null,
    ) {}
}
