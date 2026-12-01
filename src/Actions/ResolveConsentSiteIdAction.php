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
use Throwable;

/**
 * The site a consent choice belongs to. The preference routes are package routes, so the
 * CMS page resolver has not run. The site is the one the route has already set on the request,
 * if any, or else is resolved from the request URL.
 *
 * @method static int|null run(Request $request)
 */
class ResolveConsentSiteIdAction
{
    use AsFake;
    use AsObject;

    public function handle(Request $request): ?int
    {
        // A package route that has already placed the request on a site, as the Insights
        // beacon does from the page the visitor is on, knows better than the route's own URL:
        // a site mounted under a path, such as /fr, never matches the package route's path.
        $requestSite = $request->attributes->get('site');

        if ($requestSite instanceof Site) {
            return $this->key($requestSite);
        }

        if (class_exists(FrontendState::class) && app()->bound(FrontendState::class)) {
            $site = resolve(FrontendState::class)->site();

            if ($site instanceof Site) {
                return $this->key($site);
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
        } catch (Throwable $throwable) {
            // A site that cannot be loaded, such as one with no translation for the domain's
            // language, is a configuration fault to fix. The visitor's request goes on without
            // a site rather than failing.
            report($throwable);

            return null;
        }

        return $site instanceof Site ? $this->key($site) : null;
    }

    private function key(Site $site): ?int
    {
        $key = $site->getKey();

        return is_numeric($key) ? (int) $key : null;
    }
}
