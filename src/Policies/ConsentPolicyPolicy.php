<?php

declare(strict_types=1);

namespace Capell\PrivacyCenter\Policies;

use Override;

final class ConsentPolicyPolicy extends AbstractPrivacyCenterResourcePolicy
{
    protected static function subject(): string
    {
        return 'ConsentPolicy';
    }

    #[Override]
    protected static function sharedRecordsReadableBySiteStaff(): bool
    {
        return true;
    }
}
