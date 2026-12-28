<?php

declare(strict_types=1);

namespace Capell\PrivacyCenter\Bridges;

use Capell\Core\Facades\CapellCore;
use Capell\HtmlCache\Actions\ClearAllHtmlCacheAction;

/** Optional HTML Cache integration: Privacy Center works without it, so the call checks that it is installed first. */
final class HtmlCacheBridge
{
    /**
     * Takes every stored page away at once. The ordinary refresh keeps serving the old copy until a new one is ready,
     * and that copy would go on accepting a choice made under the old cookie policy.
     */
    public static function clearEveryPage(): void
    {
        if (! CapellCore::isPackageAvailable('capell-app/html-cache')) {
            return;
        }

        // Its files alone are not enough: while HTML Cache is off nothing sets up its services, so clearing would fail
        // the save, also on a site whose own configuration names a page cache disk.
        if (! CapellCore::isPackageInstalled('capell-app/html-cache')) {
            return;
        }

        ClearAllHtmlCacheAction::run();
    }
}
