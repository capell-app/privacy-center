<?php

declare(strict_types=1);

namespace Capell\PrivacyCenter\Support\RenderHooks;

use Capell\Core\Contracts\Rendering\RenderHookExtensionInterface;
use Capell\Core\Data\Rendering\RenderHookContext;
use Capell\PrivacyCenter\Actions\BuildConsentRuntimeConfigAction;
use Capell\PrivacyCenter\Support\ConsentRuntimeScript;
use Override;

/**
 * Defines window.CapellPrivacy in the head, before any script or embed asks for consent. The fragment is cached
 * with the page, so it carries the shared configuration and a script URL and never a per-request CSP nonce.
 */
final class ConsentRuntimeRenderHook implements RenderHookExtensionInterface
{
    #[Override]
    public function render(RenderHookContext $context): string
    {
        $config = json_encode(BuildConsentRuntimeConfigAction::run(request()), JSON_THROW_ON_ERROR | JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES);

        return '<script type="application/json" id="capell-privacy-consent-config">' . $config . '</script>'
            . '<script src="' . e(ConsentRuntimeScript::url()) . '"></script>';
    }
}
