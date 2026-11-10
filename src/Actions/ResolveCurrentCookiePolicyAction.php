<?php

declare(strict_types=1);

namespace Capell\PrivacyCenter\Actions;

use Capell\PrivacyCenter\Enums\PolicyType;
use Capell\PrivacyCenter\Models\ConsentPolicy;
use Illuminate\Database\Eloquent\Builder;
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

    public function handle(?int $siteId): ?ConsentPolicy
    {
        $now = now();

        /** @var ConsentPolicy|null $policy */
        $policy = ConsentPolicy::query()
            ->where('type', PolicyType::Cookie)
            ->whereNotNull('published_at')
            ->where('published_at', '<=', $now)
            ->where(static fn (Builder $query): Builder => $query->whereNull('effective_at')->orWhere('effective_at', '<=', $now))
            ->where(static fn (Builder $query): Builder => $query->whereNull('retired_at')->orWhere('retired_at', '>', $now))
            ->where(static fn (Builder $query): Builder => $siteId === null
                ? $query->whereNull('site_id')
                : $query->where('site_id', $siteId)->orWhereNull('site_id'))
            // A site's own policy outranks the global one; then the newest takes effect.
            ->orderByRaw('CASE WHEN site_id IS NULL THEN 1 ELSE 0 END')
            ->orderByDesc('effective_at')
            ->orderByDesc('published_at')
            ->orderByDesc('id')
            ->first();

        return $policy;
    }
}
