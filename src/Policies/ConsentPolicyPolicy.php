<?php

declare(strict_types=1);

namespace Capell\PrivacyCenter\Policies;

final class ConsentPolicyPolicy extends AbstractPrivacyCenterResourcePolicy
{
    protected static function subject(): string
    {
        return 'ConsentPolicy';
    }
}
