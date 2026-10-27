<?php

declare(strict_types=1);

namespace Capell\PrivacyCenter\Data;

use Spatie\LaravelData\Data;

final class PrivacyExportData extends Data
{
    /**
     * @param  array<int, array<string, mixed>>  $consentRecords
     * @param  array<int, array<string, mixed>>  $policyAcceptances
     * @param  array<int, array<string, mixed>>  $privacyRequests
     * @param  array<string, array<string, mixed>>  $packageData
     */
    public function __construct(
        public string $subjectType,
        public string|int|null $subjectId,
        public array $consentRecords,
        public array $policyAcceptances,
        public array $privacyRequests,
        public array $packageData = [],
    ) {}

    public function isComplete(): bool
    {
        foreach ($this->packageData as $data) {
            if (($data['status'] ?? null) === 'incomplete' || ($data['requires_manual_review'] ?? false) === true) {
                return false;
            }
        }

        return true;
    }

    public function isEmpty(): bool
    {
        return $this->consentRecords === []
            && $this->policyAcceptances === []
            && $this->privacyRequests === []
            && $this->packageData === [];
    }
}
