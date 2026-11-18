<?php

declare(strict_types=1);

namespace Capell\PrivacyCenter\Data;

use Spatie\LaravelData\Data;

final class ConsentScriptInventoryData extends Data
{
    /** @param list<ConsentScriptFindingData> $findings */
    public function __construct(
        public readonly array $findings,
        public readonly int $filesScanned,
    ) {}

    /** @return list<ConsentScriptFindingData> */
    public function needingAttention(): array
    {
        return array_values(array_filter(
            $this->findings,
            static fn (ConsentScriptFindingData $finding): bool => $finding->needsAttention(),
        ));
    }
}
