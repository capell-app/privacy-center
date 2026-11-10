<?php

declare(strict_types=1);

namespace Capell\PrivacyCenter\Actions;

use Capell\Frontend\Enums\RenderHookLocation;
use Capell\Frontend\Support\Render\FrontendHookRegistrar;
use Capell\PrivacyCenter\Support\RenderHooks\ConsentBannerRenderHook;
use Capell\PrivacyCenter\Support\RenderHooks\ConsentRuntimeRenderHook;
use Illuminate\Contracts\Foundation\Application;
use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;

final class RegisterPrivacyCenterFrontendRenderHooksAction
{
    use AsFake;
    use AsObject;

    public function handle(Application $app, string $owner): void
    {
        if (! class_exists(FrontendHookRegistrar::class) || ! $app->bound(FrontendHookRegistrar::class)) {
            return;
        }

        if (config('capell-privacy-center.consent.runtime', true) !== true) {
            return;
        }

        $registrar = $app->make(FrontendHookRegistrar::class);

        // Early in the head, so it is defined before theme and widget scripts.
        $registrar->contribute(
            location: RenderHookLocation::HeadOpen,
            extension: new ConsentRuntimeRenderHook,
            owner: $owner,
            key: 'consent-runtime',
            priority: 1,
            cacheSafe: true,
        );

        $registrar->contribute(
            location: RenderHookLocation::BodyEnd,
            extension: new ConsentBannerRenderHook,
            owner: $owner,
            key: 'consent-banner',
            cacheSafe: true,
        );
    }
}
