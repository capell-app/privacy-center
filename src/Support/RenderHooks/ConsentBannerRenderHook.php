<?php

declare(strict_types=1);

namespace Capell\PrivacyCenter\Support\RenderHooks;

use Capell\Core\Contracts\Rendering\RenderHookExtensionInterface;
use Capell\Core\Data\Rendering\RenderHookContext;
use Illuminate\Contracts\View\View;
use Override;

/** The consent banner. It renders hidden; the runtime shows it until the visitor chooses under the current policy. */
final class ConsentBannerRenderHook implements RenderHookExtensionInterface
{
    #[Override]
    public function render(RenderHookContext $context): string
    {
        $view = view('capell-privacy-center::consent.banner');

        return $view instanceof View ? $view->render() : (string) $view;
    }
}
