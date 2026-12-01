<?php

declare(strict_types=1);

namespace Capell\PrivacyCenter\Actions;

use Capell\Core\Data\SiteDomains\SiteOriginData;
use Capell\Core\Exceptions\SiteDomainNotFoundException;
use Capell\Core\Exceptions\UrlSiteDomainNotFoundException;
use Capell\Core\Models\Site;
use Capell\Core\Models\SiteDomain;
use Capell\Core\Support\SiteDomains\SiteDomainAddressing;
use Capell\Frontend\Support\Loader\SiteLoader;
use Capell\Frontend\Support\Loader\SiteResolver;
use Capell\PrivacyCenter\Support\ConsentSiteReference;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;
use Throwable;

/**
 * The site a saved consent choice belongs to, named by the signed site reference the page posted with it.
 *
 * The consent endpoint is one package route shared by every site on a host, so neither its own URL nor the browser's
 * Referer (which a stricter Referrer-Policy trims to the origin or drops) can say which site the visitor was on. The
 * page can: the banner and the preference form both post the reference the page was rendered with, and that reference
 * is the only thing that picks the site. It must name a site served on this request's own origin.
 *
 * The Origin and Referer headers are only a same-origin check: when present they must be this request's origin. A
 * missing Referer and an opaque `Origin: null` (a native form under `no-referrer`) are accepted, because the CSRF token
 * already proves the post came from a page this application served. A save without a reference is accepted only when
 * exactly one site is served on the origin; otherwise it is refused rather than guessed, so a choice is never recorded
 * for, and a refusal never reaches the purchases of, a site the visitor did not use.
 *
 * An installation with no active site domain records its choices with no site: there is no site to confuse it with.
 *
 * The preference page uses the same rules to open for the site whose page linked to it: the banner's link carries the
 * reference, so a mounted site's visitor manages, and withdraws, that site's consent rather than the root site's.
 *
 * @method static int|null run(Request $request, bool $checkPageHeaders = true)
 */
class ResolveConsentSaveSiteAction
{
    use AsFake;
    use AsObject;

    /**
     * @param  bool  $checkPageHeaders  false for a page view, which a link from anywhere may open; a save always checks
     *
     * @throws ValidationException when the site cannot be established unambiguously
     */
    public function handle(Request $request, bool $checkPageHeaders = true): ?int
    {
        if (SiteDomain::query()->where('status', true)->doesntExist()) {
            return null;
        }

        if (! class_exists(SiteResolver::class) || ! class_exists(SiteLoader::class)) {
            throw $this->unresolved();
        }

        $requestOrigin = $this->origin($request->getSchemeAndHttpHost());
        if (! $requestOrigin instanceof SiteOriginData || ($checkPageHeaders && ! $this->sameOriginHeaders($request, $requestOrigin))) {
            throw $this->unresolved();
        }

        $served = $this->sitesServedOn($requestOrigin, SiteLoader::getSites());
        $reference = $request->input('site');

        if (is_string($reference) && $reference !== '') {
            foreach ($served as $siteId) {
                if (ConsentSiteReference::names($reference, $siteId)) {
                    return $siteId;
                }
            }

            throw $this->unresolved();
        }

        if (count($served) !== 1) {
            throw $this->unresolved();
        }

        return $served[0];
    }

    /** Origin and Referer, when the browser sends them, must both be this request's own origin. */
    private function sameOriginHeaders(Request $request, SiteOriginData $requestOrigin): bool
    {
        $origin = $this->header($request, 'origin');
        if ($origin !== null && $origin !== 'null' && ! $this->sameOrigin($this->origin($origin), $requestOrigin)) {
            return false;
        }

        $referer = $this->header($request, 'referer');

        return $referer === null || $this->sameOrigin($this->origin($referer), $requestOrigin);
    }

    /**
     * Every site served on an origin: the one at its root and each one mounted under a path on it.
     *
     * @param  Collection<int, Site>  $sites
     * @return list<int>
     */
    private function sitesServedOn(SiteOriginData $origin, Collection $sites): array
    {
        $root = mb_rtrim($origin->rootUrl(), '/');
        $served = [];

        $rootSite = $this->siteFor($root . '/', $sites);
        if ($rootSite !== null) {
            $served[$rootSite] = true;
        }

        foreach ($sites as $site) {
            foreach ($site->siteDomains as $domain) {
                $mount = SiteDomainAddressing::normalizePath($domain->path);
                if (! $domain->status || $mount === '/') {
                    continue;
                }

                $mounted = $this->siteFor($root . $mount, $sites);
                if ($mounted !== null) {
                    $served[$mounted] = true;
                }
            }
        }

        return array_keys($served);
    }

    /** @param  Collection<int, Site>  $sites */
    private function siteFor(string $url, Collection $sites): ?int
    {
        try {
            [$site] = SiteResolver::resolve($url, $sites);
        } catch (SiteDomainNotFoundException|UrlSiteDomainNotFoundException) {
            return null;
        } catch (Throwable $throwable) {
            // A site that cannot be loaded is a configuration fault to fix, so it is reported,
            // and the address is treated as no site.
            report($throwable);

            return null;
        }

        $key = $site->getKey();

        return is_numeric($key) ? (int) $key : null;
    }

    private function header(Request $request, string $name): ?string
    {
        $value = $request->headers->get($name);

        return is_string($value) && $value !== '' ? $value : null;
    }

    private function origin(string $url): ?SiteOriginData
    {
        try {
            return SiteDomainAddressing::targetFromUrl($url)->origin;
        } catch (Throwable) {
            return null;
        }
    }

    private function sameOrigin(?SiteOriginData $page, SiteOriginData $request): bool
    {
        return $page instanceof SiteOriginData && $page->scheme === $request->scheme
            && $page->host === $request->host && $page->effectivePort === $request->effectivePort;
    }

    private function unresolved(): ValidationException
    {
        return ValidationException::withMessages([
            'site' => (string) __('capell-privacy-center::privacy.public.consent.site_unresolved'),
        ]);
    }
}
