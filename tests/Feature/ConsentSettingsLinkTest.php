<?php

declare(strict_types=1);

use Capell\Core\Data\Rendering\RenderHookContext;
use Capell\Frontend\Enums\RenderHookLocation;
use Capell\Frontend\Support\Render\FrontendHookRegistrar;
use Capell\Frontend\Support\Render\RenderHookRegistry;
use Capell\PrivacyCenter\Actions\BuildConsentRuntimeConfigAction;
use Capell\PrivacyCenter\Actions\RegisterPrivacyCenterFrontendRenderHooksAction;
use Capell\PrivacyCenter\Support\ConsentCookie;
use Capell\PrivacyCenter\Support\RenderHooks\ConsentSettingsRenderHook;
use Capell\PrivacyCenter\Tests\PrivacyCenterTestCase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

uses(PrivacyCenterTestCase::class);

function consentSettingsHtml(): string
{
    return (new ConsentSettingsRenderHook)->render(new RenderHookContext(location: 'bodyEnd', item: null));
}

it('gives every visitor the same link and the same empty choices, and leads to the page without scripts', function (): void {
    $html = consentSettingsHtml();
    request()->cookies->set(ConsentCookie::NAME, json_encode(['id' => 'x', 'v' => '', 'c' => ['analytics']]));

    expect(consentSettingsHtml())->toBe($html)
        ->and($html)->toMatch('#<a\s+href="/privacy/consent[^"]*"\s+data-privacy-consent-open#')
        ->toContain('value="analytics"')
        ->not->toContain('checked');
});

it('draws no link in the visual editor', function (): void {
    Route::get('drawn-in-the-editor', static fn (): string => 'drawn:' . consentSettingsHtml())->name('capell-layout-builder.canvas');

    expect($this->get('/drawn-in-the-editor')->assertOk()->getContent())->toBe('drawn:');
});

it('draws the link only while the cookie bar is switched on', function (bool $isOn): void {
    config()->set('capell-privacy-center.consent.runtime', $isOn);
    app()->instance(RenderHookRegistry::class, $registry = new RenderHookRegistry);
    app()->instance(FrontendHookRegistrar::class, new FrontendHookRegistrar($registry));

    RegisterPrivacyCenterFrontendRenderHooksAction::run(app(), 'capell-app/privacy-center');

    expect(str_contains($registry->renderAll(RenderHookLocation::BodyEnd), 'data-privacy-consent-open'))->toBe($isOn);
})->with([true, false]);

it('removes cookies of a refused category that no script can read', function (): void {
    config()->set('capell-privacy-center.consent.clear', ['marketing' => ['shop_pixel_*']]);

    $response = $this->disableCookieEncryption()
        ->withCookies(['capell_insights_visit' => '1', 'shop_pixel_a' => '1', 'cart' => '1'])
        ->post(route('capell-privacy-center.consent.store'), ['categories' => ['marketing']]);

    $response->assertCookieExpired('capell_insights_visit')
        ->assertCookieMissing('shop_pixel_a')
        ->assertCookieMissing('cart');
});

it('tells the page which names belong to which category, with those the site adds', function (): void {
    config()->set('capell-privacy-center.consent.clear', ['analytics' => ['our_counter']]);

    $clear = BuildConsentRuntimeConfigAction::run(Request::create('/'))['clear'];

    expect($clear['analytics'])->toContain('_ga', 'our_counter')
        ->and($clear)->not->toHaveKey('essential');
});
