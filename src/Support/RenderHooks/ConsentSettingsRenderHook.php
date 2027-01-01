<?php

declare(strict_types=1);

namespace Capell\PrivacyCenter\Support\RenderHooks;

use Capell\Core\Contracts\Rendering\RenderHookExtensionInterface;
use Capell\Core\Data\Rendering\RenderHookContext;
use Capell\PrivacyCenter\Actions\ResolveConsentSiteIdAction;
use Capell\PrivacyCenter\Enums\CookieCategory;
use Capell\PrivacyCenter\Support\ConsentSiteReference;
use Illuminate\Contracts\View\View;
use Override;

/**
 * The lasting way back to the cookie choices. It is the same for every visitor: the consent runtime puts the link in the
 * footer of the theme and fills in the visitor's own choices when the link is used.
 */
final class ConsentSettingsRenderHook implements RenderHookExtensionInterface
{
    #[Override]
    public function render(RenderHookContext $context): string
    {
        // Nobody chooses cookies in the visual editor of Layout Builder, where the bar is left out as well.
        if (request()->routeIs('capell-layout-builder.canvas')) {
            return '';
        }

        $view = view('capell-privacy-center::consent.settings', [
            'categories' => CookieCategory::cases(),
            'preferencesUrl' => ConsentSiteReference::preferencesUrl(ResolveConsentSiteIdAction::run(request()), false),
        ]);

        return $view instanceof View ? $view->render() : (string) $view;
    }
}
