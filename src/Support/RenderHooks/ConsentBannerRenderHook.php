<?php

declare(strict_types=1);

namespace Capell\PrivacyCenter\Support\RenderHooks;

use Capell\Core\Contracts\Rendering\RenderHookExtensionInterface;
use Capell\Core\Data\Rendering\RenderHookContext;
use Capell\PrivacyCenter\Actions\ResolveConsentSiteIdAction;
use Capell\PrivacyCenter\Support\ConsentSiteReference;
use Illuminate\Contracts\View\View;
use Override;

/** The consent banner. It renders hidden; the runtime shows it until the visitor chooses under the current policy. */
final class ConsentBannerRenderHook implements RenderHookExtensionInterface
{
    #[Override]
    public function render(RenderHookContext $context): string
    {
        // The visual editor of Layout Builder draws the page for the person who edits it. The banner covered the page there, and its buttons did nothing.
        if (request()->routeIs('capell-layout-builder.canvas')) {
            return '';
        }

        // The page's own site, so "Manage preferences" opens that site's preferences rather than the host's root site.
        $view = view('capell-privacy-center::consent.banner', [
            'preferencesUrl' => ConsentSiteReference::preferencesUrl(ResolveConsentSiteIdAction::run(request()), false),
        ]);

        return $view instanceof View ? $view->render() : (string) $view;
    }
}
