<?php

declare(strict_types=1);

namespace Capell\PrivacyCenter\Support;

use Capell\Admin\Support\Loader\SiteLoader;
use Capell\Admin\Support\SiteScope;
use Capell\Core\Contracts\Permissions\UserAccess;
use Capell\Core\Models\Site;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Limits Privacy Center admin lists, stats and site choices to the sites a staff member is
 * assigned to. Records without a site belong to every site, so only global staff may change them;
 * site staff may read them only where the caller says they are shared configuration.
 */
final class PrivacyCenterSiteScope
{
    /**
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @return Builder<TModel>
     */
    public static function apply(Builder $query, bool $includeShared = false, ?Authenticatable $actor = null): Builder
    {
        $actor ??= auth()->user();

        if (! $actor instanceof Authenticatable) {
            return $query->whereRaw('1 = 0');
        }

        if (SiteScope::isGlobalActor($actor)) {
            return $query;
        }

        $column = $query->getModel()->qualifyColumn('site_id');
        $siteIds = self::assignedSiteIds($actor);

        return $query->where(static function (Builder $scoped) use ($column, $siteIds, $includeShared): void {
            $siteIds === [] ? $scoped->whereRaw('1 = 0') : $scoped->whereIn($column, $siteIds);

            if ($includeShared) {
                $scoped->orWhereNull($column);
            }
        });
    }

    /**
     * The site key for cached figures, so one site's counts are never shown to another.
     */
    public static function cacheKey(?Authenticatable $actor = null): string
    {
        $actor ??= auth()->user();

        if (! $actor instanceof Authenticatable) {
            return 'none';
        }

        if (SiteScope::isGlobalActor($actor)) {
            return 'global';
        }

        $siteIds = self::assignedSiteIds($actor);
        sort($siteIds);

        return 'sites:' . implode(',', $siteIds);
    }

    public static function actorCanUseSite(?Authenticatable $actor, ?int $siteId, bool $sharedReadable = false): bool
    {
        if (! $actor instanceof Authenticatable) {
            return false;
        }

        if (SiteScope::isGlobalActor($actor)) {
            return true;
        }

        if ($siteId === null) {
            return $sharedReadable;
        }

        return in_array($siteId, self::assignedSiteIds($actor), true);
    }

    /**
     * Sites the current staff member may file a record under, keyed by ID.
     *
     * @return array<int, string>
     */
    public static function siteOptions(?Authenticatable $actor = null): array
    {
        $actor ??= auth()->user();

        if (! $actor instanceof Authenticatable) {
            return [];
        }

        $query = Site::query()->orderBy('name');

        if (! SiteScope::isGlobalActor($actor)) {
            $query->whereKey(self::assignedSiteIds($actor));
        }

        $options = [];
        foreach ($query->get(['id', 'name']) as $site) {
            $options[$site->id] = $site->name !== '' ? $site->name : '#' . $site->id;
        }

        return $options;
    }

    public static function actorIsGlobal(?Authenticatable $actor = null): bool
    {
        $actor ??= auth()->user();

        return $actor instanceof Authenticatable && SiteScope::isGlobalActor($actor);
    }

    public static function actorSeesSeveralSites(?Authenticatable $actor = null): bool
    {
        $actor ??= auth()->user();

        if (! $actor instanceof Authenticatable) {
            return false;
        }

        return SiteScope::isGlobalActor($actor) ? SiteLoader::total() > 1 : count(self::assignedSiteIds($actor)) > 1;
    }

    /**
     * @return list<int>
     */
    private static function assignedSiteIds(Authenticatable $actor): array
    {
        $ids = [];
        foreach (resolve(UserAccess::class)->assignedSiteIds($actor) as $id) {
            if (is_numeric($id)) {
                $ids[] = (int) $id;
            }
        }

        return array_values(array_unique($ids));
    }
}
