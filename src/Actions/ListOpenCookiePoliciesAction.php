<?php

declare(strict_types=1);

namespace Capell\PrivacyCenter\Actions;

use Capell\PrivacyCenter\Enums\PolicyType;
use Capell\PrivacyCenter\Models\ConsentPolicy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;

/**
 * The published cookie policies a site can use that have not ended, those that start later included. The one that
 * outranks the others comes first.
 *
 * @method static Collection<int, ConsentPolicy> run(?int $siteId)
 */
final class ListOpenCookiePoliciesAction
{
    use AsFake;
    use AsObject;

    /** @return Collection<int, ConsentPolicy> */
    public function handle(?int $siteId): Collection
    {
        return ConsentPolicy::query()
            ->where('type', PolicyType::Cookie)
            ->whereNotNull('published_at')
            ->where(static fn (Builder $query): Builder => $query->whereNull('retired_at')->orWhere('retired_at', '>', now()))
            ->where(static fn (Builder $query): Builder => $siteId === null
                ? $query->whereNull('site_id')
                : $query->where('site_id', $siteId)->orWhereNull('site_id'))
            // A site's own policy outranks the global one; then the newest takes effect.
            ->orderByRaw('CASE WHEN site_id IS NULL THEN 1 ELSE 0 END')
            ->orderByDesc('effective_at')
            ->orderByDesc('published_at')
            ->orderByDesc('id')
            ->get();
    }
}
