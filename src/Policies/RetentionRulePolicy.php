<?php

declare(strict_types=1);

namespace Capell\PrivacyCenter\Policies;

use Override;

final class RetentionRulePolicy extends AbstractPrivacyCenterResourcePolicy
{
    protected static function subject(): string
    {
        return 'RetentionRule';
    }

    #[Override]
    protected static function sharedRecordsReadableBySiteStaff(): bool
    {
        return true;
    }
}
