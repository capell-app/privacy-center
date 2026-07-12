<?php

declare(strict_types=1);

namespace Capell\PrivacyCenter\Policies;

final class RetentionRulePolicy extends AbstractPrivacyCenterResourcePolicy
{
    protected static function subject(): string
    {
        return 'RetentionRule';
    }
}
