<?php

declare(strict_types=1);

namespace Capell\PrivacyCenter\Data;

use Capell\PrivacyCenter\Enums\RetentionAction;
use Spatie\LaravelData\Data;

final class RetentionExecutionResultData extends Data
{
    public function __construct(
        public readonly int $ruleId,
        public readonly string $recordType,
        public readonly RetentionAction $action,
        public readonly int $matchedRecords,
        public readonly int $affectedRecords,
        // Expired records kept because they are on hold, retained or still needed.
        public readonly int $heldRecords = 0,
        // Set when the rule could not run; the run carried on with the remaining rules.
        public readonly ?string $failure = null,
    ) {}
}
