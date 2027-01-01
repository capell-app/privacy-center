<?php

declare(strict_types=1);

namespace Capell\PrivacyCenter\Actions;

use Capell\Frontend\Enums\RenderHookLocation;
use Capell\Frontend\Events\FrontendRenderPreparing;
use Capell\Frontend\Support\Render\FrontendHookRegistrar;
use Capell\Frontend\Support\Routing\FrontendRouteMiddlewareRegistry;
use Capell\PrivacyCenter\Http\Middleware\PrimeConsentPolicyVersion;
use Capell\PrivacyCenter\Support\RenderHooks\ConsentBannerRenderHook;
use Capell\PrivacyCenter\Support\RenderHooks\ConsentRuntimeRenderHook;
use Capell\PrivacyCenter\Support\RenderHooks\ConsentSettingsRenderHook;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Http\Request;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Event;
use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;

final class RegisterPrivacyCenterFrontendRenderHooksAction
{
    use AsFake;
    use AsObject;

    public function handle(Application $app, string $owner): void
    {
        // Consent decisions made while a page renders need it too, whether or not the runtime is on.
        $this->primePolicyVersionBeforeRendering($app);
        $this->primePolicyVersionWhenRenderingIsPrepared();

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

        $registrar->contribute(
            location: RenderHookLocation::BodyEnd,
            extension: new ConsentSettingsRenderHook,
            owner: $owner,
            key: 'consent-settings',
            cacheSafe: true,
        );
    }

    // The consent runtime and consent decisions need the cookie policy version, and public Blade may not query.
    // Last in the group, after frontend.resolve, so the request's site is known when the version is looked up.
    private function primePolicyVersionBeforeRendering(Application $app): void
    {
        if (! class_exists(FrontendRouteMiddlewareRegistry::class) || ! $app->bound(FrontendRouteMiddlewareRegistry::class)) {
            return;
        }

        $middleware = $app->make(FrontendRouteMiddlewareRegistry::class);

        if (in_array(PrimeConsentPolicyVersion::class, $middleware->all(), true)) {
            return;
        }

        $middleware->append([PrimeConsentPolicyVersion::class]);
        // Late installation can activate after Core has materialised this group.
        $app->make(Router::class)->middlewareGroup('capell-frontend', $middleware->all());
    }

    // An admin preview draws the public page on its own route, outside the frontend group, so no middleware ran. Every
    // renderer announces this event once the site is known and before any Blade runs.
    private function primePolicyVersionWhenRenderingIsPrepared(): void
    {
        Event::listen(FrontendRenderPreparing::class, static function (): void {
            ResolveCurrentCookiePolicyVersionAction::run(resolve(Request::class));
        });
    }
}
