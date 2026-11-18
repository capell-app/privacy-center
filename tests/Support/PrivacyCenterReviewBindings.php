<?php

declare(strict_types=1);

namespace Capell\PrivacyCenter\Tests\Support;

use Capell\PrivacyCenter\Providers\PrivacyCenterServiceProvider;
use Illuminate\Contracts\Container\Container;

/**
 * Binds Privacy Center's implementations of Core's review contracts for a test application that wires Privacy Center
 * by hand instead of booting its provider. Binding only some of them leaves Core's defaults in place, which record no
 * resolutions, so settled reviews would still hold requests open.
 */
final class PrivacyCenterReviewBindings
{
    public static function bind(Container $container): void
    {
        foreach (PrivacyCenterServiceProvider::REVIEW_CONTRACTS as $contract => $implementation) {
            $container->bind($contract, $implementation);
        }
    }
}
