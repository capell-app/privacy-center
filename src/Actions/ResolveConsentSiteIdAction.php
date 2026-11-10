<?php

declare(strict_types=1);

namespace Capell\PrivacyCenter\Actions;

use Capell\Core\Exceptions\SiteDomainNotFoundException;
use Capell\Core\Exceptions\UrlSiteDomainNotFoundException;
use Capell\Core\Models\Site;
use Capell\Frontend\Support\Loader\SiteLoader;
use Capell\Frontend\Support\Loader\SiteResolver;
use Capell\Frontend\Support\State\FrontendState;
use Illuminate\Http\Request;
use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;

/**
 * The site a consent choice belongs to. The preference routes are package routes, so the
 * CMS page resolver has not run: the site is resolved from the request host instead.
 *
 * @method static int|null run(Request $request)
 */
class ResolveConsentSiteIdAction
{
    use AsFake;
    use AsObject;

    public function handle(Request $request): ?int
    {
        if (class_exists(FrontendState::class) && app()->bound(FrontendState::class)) {
            $site = resolve(FrontendState::class)->site();

            if ($site instanceof Site) {
                return self::key($site);
            }
        }

        if (! class_exists(SiteResolver::class) || ! class_exists(SiteLoader::class)) {
            return null;
        }

        $sites = SiteLoader::getSites();

        if ($sites->isEmpty()) {
            return null;
        }

        try {
            [$site] = SiteResolver::resolve($request->fullUrl(), $sites);
        } catch (SiteDomainNotFoundException|UrlSiteDomainNotFoundException) {
            return null;
        }

        return $site instanceof Site ? self::key($site) : null;
    }

    private static function key(Site $site): ?int
    {
        $key = $site->getKey();

        return is_numeric($key) ? (int) $key : null;
    }
}
