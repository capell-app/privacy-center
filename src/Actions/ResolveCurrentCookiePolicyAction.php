<?php

declare(strict_types=1);

namespace Capell\PrivacyCenter\Actions;

use Capell\PrivacyCenter\Models\ConsentPolicy;
use Illuminate\Database\Eloquent\Collection;
use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;

/**
 * The cookie policy visitors consent under: the site's own published policy when it has
 * one, otherwise the global one. A new version makes earlier choices stale.
 *
 * @method static ConsentPolicy|null run(?int $siteId)
 */
final class ResolveCurrentCookiePolicyAction
{
    use AsFake;
    use AsObject;

    /** @param Collection<int, ConsentPolicy> $openPolicies as ListOpenCookiePoliciesAction gives them */
    public static function currentOf(Collection $openPolicies): ?ConsentPolicy
    {
        return $openPolicies->first(
            static fn (ConsentPolicy $policy): bool => $policy->published_at?->isFuture() === false && $policy->effective_at?->isFuture() !== true,
        );
    }

    public function handle(?int $siteId): ?ConsentPolicy
    {
        return self::currentOf(ListOpenCookiePoliciesAction::run($siteId));
    }
}
