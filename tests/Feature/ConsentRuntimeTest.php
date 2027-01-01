<?php

declare(strict_types=1);

use Capell\Core\Data\Rendering\RenderHookContext;
use Capell\Core\Facades\CapellCore;
use Capell\Frontend\Contracts\FrontendOutputCacheInvalidator;
use Capell\HtmlCache\Contracts\CachePurger;
use Capell\HtmlCache\Support\Cache\Purgers\NullCachePurger;
use Capell\PrivacyCenter\Actions\RegisterConsentPolicyAction;
use Capell\PrivacyCenter\Actions\ResolveConsentSaveSiteAction;
use Capell\PrivacyCenter\Actions\ResolveConsentSiteIdAction;
use Capell\PrivacyCenter\Data\ConsentPolicyData;
use Capell\PrivacyCenter\Enums\ConsentDecision;
use Capell\PrivacyCenter\Enums\CookieCategory;
use Capell\PrivacyCenter\Enums\PolicyType;
use Capell\PrivacyCenter\Models\ConsentPolicy;
use Capell\PrivacyCenter\Models\ConsentRecord;
use Capell\PrivacyCenter\Support\ConsentCookie;
use Capell\PrivacyCenter\Support\ConsentRuntimeScript;
use Capell\PrivacyCenter\Support\RenderHooks\ConsentBannerRenderHook;
use Capell\PrivacyCenter\Support\RenderHooks\ConsentRuntimeRenderHook;
use Capell\PrivacyCenter\Tests\PrivacyCenterTestCase;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Http\Request;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;

uses(PrivacyCenterTestCase::class);

function consentRuntimePolicy(?int $siteId, string $version): ConsentPolicy
{
    return RegisterConsentPolicyAction::run(new ConsentPolicyData(
        key: 'cookies',
        version: $version,
        title: 'Cookie policy',
        type: PolicyType::Cookie,
        siteId: $siteId,
        publishedAt: now()->subMinute(),
    ));
}

/**
 * @param  TestResponse<Response>  $response
 * @return array{id: string, v: string, c: list<string>}
 */
function consentRuntimeCookie(TestResponse $response): array
{
    $cookie = $response->getCookie(ConsentCookie::NAME, decrypt: false);

    expect($cookie)->not->toBeNull();

    /** @var array{id: string, v: string, c: list<string>} $value */
    $value = json_decode((string) $cookie?->getValue(), true, flags: JSON_THROW_ON_ERROR);

    return $value;
}

/**
 * @param  list<string>  $categories
 * @param  array<string, string>  $headers
 * @return TestResponse<Response>
 */
function saveConsentRuntimeChoice(PrivacyCenterTestCase $test, array $categories, ?string $cookie = null, array $headers = []): TestResponse
{
    if ($cookie !== null) {
        $test->withUnencryptedCookie(ConsentCookie::NAME, $cookie);
    }

    return $test->withHeaders($headers)->post(route('capell-privacy-center.consent.store'), ['categories' => $categories]);
}

beforeEach(function (): void {
    $this->siteId = $this->createPrivacyCenterSite();
    ResolveConsentSiteIdAction::shouldRun()->andReturn($this->siteId);
    ResolveConsentSaveSiteAction::shouldRun()->andReturn($this->siteId);
});

it('records a choice against the site, the cookie policy version and the visitor consent ID', function (): void {
    consentRuntimePolicy(null, 'global-1');
    $policy = consentRuntimePolicy($this->siteId, '2026-11');

    $response = saveConsentRuntimeChoice($this, [CookieCategory::Analytics->value]);
    $cookie = consentRuntimeCookie($response);
    $records = ConsentRecord::query()->get();

    expect($cookie['v'])->toBe('2026-11')
        ->and($cookie['c'])->toBe(['analytics'])
        ->and(Str::isUuid($cookie['id']))->toBeTrue()
        ->and($records)->toHaveCount(count(CookieCategory::cases()))
        ->and($records->pluck('site_id')->unique()->all())->toBe([$this->siteId])
        ->and($records->pluck('policy_id')->unique()->all())->toBe([$policy->getKey()])
        ->and($records->pluck('policy_version')->unique()->all())->toBe(['2026-11'])
        ->and($records->pluck('consent_id')->unique()->all())->toBe([$cookie['id']])
        ->and($records->firstWhere('category', CookieCategory::Analytics)?->decision)->toBe(ConsentDecision::Granted)
        ->and($records->firstWhere('category', CookieCategory::Marketing)?->decision)->toBe(ConsentDecision::Denied);
});

it('adds no rows when the same choice is saved again and keeps the consent ID when it changes', function (): void {
    consentRuntimePolicy($this->siteId, 'v1');
    $first = consentRuntimeCookie(saveConsentRuntimeChoice($this, ['analytics']));
    $raw = json_encode($first, JSON_THROW_ON_ERROR);

    saveConsentRuntimeChoice($this, ['analytics'], $raw);

    expect(ConsentRecord::query()->count())->toBe(count(CookieCategory::cases()));

    $changed = consentRuntimeCookie(saveConsentRuntimeChoice($this, ['analytics', 'functional'], $raw));

    expect($changed['id'])->toBe($first['id'])
        ->and(ConsentRecord::query()->count())->toBe(2 * count(CookieCategory::cases()))
        ->and(ConsentRecord::query()->where('consent_id', $first['id'])->count())->toBe(2 * count(CookieCategory::cases()));
});

it('cannot skip recording by presenting a cookie for a choice that was never stored', function (): void {
    consentRuntimePolicy($this->siteId, 'v1');
    $forged = json_encode(['id' => (string) Str::uuid(), 'v' => 'v1', 'c' => ['analytics']], JSON_THROW_ON_ERROR);

    saveConsentRuntimeChoice($this, ['analytics'], $forged);

    expect(ConsentRecord::query()->count())->toBe(count(CookieCategory::cases()));
});

it('replaces a malformed consent ID instead of storing it', function (): void {
    $response = saveConsentRuntimeChoice($this, [], json_encode(['id' => "' OR 1=1 --", 'v' => '', 'c' => []], JSON_THROW_ON_ERROR));

    expect(Str::isUuid(consentRuntimeCookie($response)['id']))->toBeTrue()
        ->and(ConsentRecord::query()->pluck('consent_id')->unique()->all())->toBe([consentRuntimeCookie($response)['id']]);
});

it('asks again after a new policy version and records the renewed choice under it', function (): void {
    consentRuntimePolicy($this->siteId, 'v1');
    $raw = json_encode(consentRuntimeCookie(saveConsentRuntimeChoice($this, ['analytics'])), JSON_THROW_ON_ERROR);

    $this->travel(1)->minutes();
    consentRuntimePolicy($this->siteId, 'v2');
    // The saved notice flashed by the first choice would otherwise take the place of the policy notice.
    $this->flushSession();

    $html = (string) $this->withUnencryptedCookie(ConsentCookie::NAME, $raw)
        ->get(route('capell-privacy-center.consent.show'))
        ->assertOk()
        ->assertSee(__('capell-privacy-center::privacy.public.preferences.policy_changed'))
        ->getContent();

    expect(preg_match('/value="analytics"\s+checked/', $html))->toBe(0);

    $renewed = consentRuntimeCookie(saveConsentRuntimeChoice($this, ['analytics'], $raw));

    expect($renewed['v'])->toBe('v2')
        ->and(ConsentRecord::query()->where('policy_version', 'v2')->count())->toBe(count(CookieCategory::cases()));
});

it('shows the current choice ticked on the preference centre', function (): void {
    $raw = json_encode(consentRuntimeCookie(saveConsentRuntimeChoice($this, ['functional'])), JSON_THROW_ON_ERROR);

    $html = $this->withUnencryptedCookie(ConsentCookie::NAME, $raw)
        ->get(route('capell-privacy-center.consent.show'))
        ->assertOk()
        ->getContent();

    expect(preg_match('/value="functional"\s+checked/', (string) $html))->toBe(1)
        ->and(preg_match('/value="analytics"\s+checked/', (string) $html))->toBe(0);
});

it('keeps analytics and marketing refused for a browser that sends an opt-out signal', function (string $header, string $evidence): void {
    $response = saveConsentRuntimeChoice($this, ['analytics', 'marketing', 'functional'], headers: [$header => '1']);

    expect(consentRuntimeCookie($response)['c'])->toBe(['functional'])
        ->and(ConsentRecord::query()->where('category', CookieCategory::Marketing)->sole()->decision)->toBe(ConsentDecision::Denied)
        ->and(ConsentRecord::query()->where('category', CookieCategory::Analytics)->sole()->decision)->toBe(ConsentDecision::Denied)
        ->and(ConsentRecord::query()->first()?->evidence)->toMatchArray([$evidence => true]);

    $html = (string) $this->withHeaders([$header => '1'])->get(route('capell-privacy-center.consent.show'))->getContent();

    expect($html)->toContain(e(__('capell-privacy-center::privacy.public.preferences.opt_out_signal', ['categories' => 'Analytics, Marketing'])))
        ->and(preg_match('/value="marketing"\s+disabled/', $html))->toBe(1)
        ->and(preg_match('/value="analytics"\s+disabled/', $html))->toBe(1)
        ->and(preg_match('/value="functional"\s+disabled/', $html))->toBe(0);
})->with([
    'Global Privacy Control' => ['Sec-GPC', 'global_privacy_control'],
    'Do Not Track' => ['DNT', 'do_not_track'],
]);

it('answers the banner with JSON and the consent cookie', function (): void {
    $response = $this->postJson(route('capell-privacy-center.consent.store'), ['categories' => ['preferences'], 'surface' => 'banner']);

    $response->assertOk()->assertExactJson(['version' => '', 'granted' => ['preferences']]);

    expect(consentRuntimeCookie($response)['c'])->toBe(['preferences'])
        ->and(ConsentRecord::query()->first()?->evidence)->toMatchArray(['surface' => 'banner']);
});

it('throttles by consent ID and caps an address that rotates consent IDs', function (): void {
    $limiter = RateLimiter::limiter('capell-privacy-center-consent');
    assert($limiter instanceof Closure);
    $request = static function (?string $consentId, string $ip): Request {
        $request = Request::create('/privacy/consent', 'POST', cookies: $consentId === null ? [] : [ConsentCookie::NAME => json_encode(['id' => $consentId, 'v' => '', 'c' => []], JSON_THROW_ON_ERROR)]);
        $request->server->set('REMOTE_ADDR', $ip);

        return $request;
    };
    $keys = static fn (array $limits): array => array_map(static fn ($limit): string => (string) $limit->key, $limits);

    $first = $keys($limiter($request('8f0b8d5e-4c3a-4f0e-9c1d-1a2b3c4d5e6f', '203.0.113.5')));
    $rotated = $keys($limiter($request('0d9e3c1a-7b6f-4e2d-8c9b-6a5f4e3d2c1b', '203.0.113.5')));

    expect($first[0])->toContain('8f0b8d5e-4c3a-4f0e-9c1d-1a2b3c4d5e6f')
        ->and($first[0])->not->toBe($rotated[0])
        ->and($first[1])->toBe($rotated[1]);
});

it('keeps the consent cookie readable by the public runtime', function (): void {
    expect(resolve(EncryptCookies::class)->isDisabled(ConsentCookie::NAME))->toBeTrue();
});

it('renders a cache-safe runtime with the current policy version and a hidden banner', function (): void {
    consentRuntimePolicy($this->siteId, '2026-11</script><script>alert(1)</script>');
    $context = new RenderHookContext(location: 'headOpen', item: null);

    $runtime = (new ConsentRuntimeRenderHook)->render($context);
    preg_match('#<script type="application/json" id="capell-privacy-consent-config">(.*?)</script>#s', $runtime, $config);
    /** @var array{version: string, purposes: array<string, string>, optOutCategories: list<string>, endpoint: string} $decoded */
    $decoded = json_decode($config[1] ?? '', true, flags: JSON_THROW_ON_ERROR);

    expect($decoded['version'])->toBe('2026-11</script><script>alert(1)</script>')
        ->and($decoded['purposes'])->toBe(['vimeo' => 'marketing', 'youtube' => 'marketing', 'openstreetmap' => 'functional'])
        ->and($decoded['optOutCategories'])->toBe(['analytics', 'marketing'])
        ->and($decoded['endpoint'])->toBe('/privacy/consent')
        ->and($runtime)->not->toContain('<script>alert(1)')
        ->and($runtime)->toContain('<script src="/privacy/consent-runtime.js?v=')
        ->and((new ConsentBannerRenderHook)->render($context))->toContain('data-privacy-consent-banner')
        ->toContain('hidden');
});

it('leaves the banner out of the page that the visual editor draws, where nobody can answer it', function (): void {
    // Layout Builder names its drawing route so. A page a visitor opens is drawn on any other route.
    $draw = static fn (): string => 'drawn:' . (new ConsentBannerRenderHook)->render(new RenderHookContext(location: 'bodyEnd', item: null));
    Route::get('drawn-in-the-editor', $draw)->name('capell-layout-builder.canvas');
    Route::get('opened-by-a-visitor', $draw)->name('some-page');

    $this->get('/opened-by-a-visitor')->assertOk()->assertSee('data-privacy-consent-banner', false);
    expect($this->get('/drawn-in-the-editor')->assertOk()->getContent())->toBe('drawn:');
});

it('keeps every per-request CSP nonce out of the cached runtime fragment', function (): void {
    $context = new RenderHookContext(location: 'headOpen', item: null);

    Vite::useCspNonce('first-visitor-nonce');
    $first = (new ConsentRuntimeRenderHook)->render($context);
    Vite::useCspNonce('second-visitor-nonce');
    $second = (new ConsentRuntimeRenderHook)->render($context);

    // The fragment is cached with the page, so a nonce in it would be replayed to every later visitor.
    expect($first)->toBe($second)
        ->and($first)->not->toContain('nonce')
        ->and($first)->not->toContain('first-visitor-nonce')
        ->and($first)->not->toContain('window.CapellPrivacy');
});

it('serves the runtime as a cacheable same-origin script that sets no cookie', function (): void {
    preg_match('#<script src="([^"]+)"></script>#', (new ConsentRuntimeRenderHook)->render(new RenderHookContext(location: 'headOpen', item: null)), $url);

    $response = $this->get(html_entity_decode($url[1] ?? ''));

    $response->assertOk()
        ->assertHeader('Content-Type', 'text/javascript; charset=UTF-8')
        ->assertHeader('X-Content-Type-Options', 'nosniff');
    expect($response->headers->get('Cache-Control'))->toContain('immutable')->toContain('max-age=31536000')
        ->and($response->headers->getCookies())->toBe([])
        ->and($response->getContent())->toContain('window.CapellPrivacy');
});

it('never lets a year-long cache hold a script under a hash that is not its own', function (): void {
    $current = route('capell-privacy-center.consent.runtime-script', ['v' => ConsentRuntimeScript::version()], absolute: false);

    foreach (['', '?v=', '?v=deadbeef0000', '?v=' . str_repeat('a', 400), '?v[]=x'] as $suffix) {
        $response = $this->get('/privacy/consent-runtime.js' . $suffix);

        $response->assertRedirect($current);
        expect($response->headers->get('Cache-Control'))->toContain('no-store')->not->toContain('immutable')
            ->and($response->getContent())->not->toContain('window.CapellPrivacy');
    }

    $this->get($current)->assertOk();
});

it('registers the runtime script route outside the web group so it cannot start a session', function (): void {
    $route = Route::getRoutes()->getByName('capell-privacy-center.consent.runtime-script');
    expect($route)->not->toBeNull();
    $middleware = $route?->gatherMiddleware() ?? [];

    expect($middleware)->not->toContain('web')
        ->and(array_intersect($middleware, [StartSession::class, EncryptCookies::class, AddQueuedCookiesToResponse::class]))->toBe([])
        ->and($middleware)->toContain('throttle:capell-privacy-center-runtime-script');
});

it('clears cached pages when a cookie policy changes so visitors are asked again', function (): void {
    $invalidations = 0;
    app()->instance(FrontendOutputCacheInvalidator::class, new class($invalidations) implements FrontendOutputCacheInvalidator
    {
        public function __construct(private int &$count) {}

        public function invalidateAll(): void
        {
            $this->count++;
        }
    });

    consentRuntimePolicy($this->siteId, 'v1');
    RegisterConsentPolicyAction::run(new ConsentPolicyData(key: 'privacy', version: '1', title: 'Privacy', type: PolicyType::Privacy, siteId: $this->siteId));

    expect($invalidations)->toBe(1);
});

it('clears cached pages only once a changed cookie policy is saved for good', function (): void {
    $invalidations = 0;
    app()->instance(FrontendOutputCacheInvalidator::class, new class($invalidations) implements FrontendOutputCacheInvalidator
    {
        public function __construct(private int &$count) {}

        public function invalidateAll(): void
        {
            $this->count++;
        }
    });
    $policy = consentRuntimePolicy($this->siteId, 'v1');
    $invalidations = 0;

    DB::transaction(function () use ($policy, &$invalidations): void {
        $policy->update(['version' => 'v2']);

        expect($invalidations)->toBe(0);
    });
    expect($invalidations)->toBe(1);

    $policy->update(['type' => PolicyType::Privacy]);
    expect($invalidations)->toBe(2);
});

it('takes every stored page away when a cookie policy changes, with HTML Cache installed', function (): void {
    CapellCore::forcePackageInstalled('capell-app/html-cache');
    config()->set('filesystems.disks.page_cache', ['driver' => 'local', 'root' => storage_path('framework/testing/disks/page_cache')]);
    app()->bind(CachePurger::class, NullCachePurger::class);
    $disk = Storage::fake('page_cache');
    $disk->put('localhost/pricing.html', 'the page with the old policy version');

    consentRuntimePolicy($this->siteId, 'v1');

    expect($disk->allFiles())->toBe([]);
});

it('saves a cookie policy while HTML Cache is not installed, also with a page cache disk set up', function (): void {
    CapellCore::forcePackageInstalled('capell-app/html-cache', false);
    config()->set('filesystems.disks.page_cache', ['driver' => 'local', 'root' => storage_path('framework/testing/disks/page_cache')]);

    $policy = consentRuntimePolicy($this->siteId, 'v1');

    expect($policy->exists)->toBeTrue()
        ->and(app()->bound(CachePurger::class))->toBeFalse();
});

it('ships the cookie banner with its own layout, so it is never left as loose text at the foot of the page', function (): void {
    $banner = (new ConsentBannerRenderHook)->render(new RenderHookContext(location: 'bodyClose', item: null));

    // No theme styles this banner, so without its own rules it renders unstyled wherever the markup lands.
    expect($banner)->toContain('<style>')
        ->toContain('.privacy-consent-banner {')
        ->toContain('position: fixed')
        ->toContain('.privacy-consent-banner[hidden]')
        ->toContain('.privacy-consent-banner__actions')
        ->toContain(':focus-visible')
        // The banner must stay hidden until the consent runtime decides to show it.
        ->toMatch('/\.privacy-consent-banner\[hidden\]\s*\{\s*display:\s*none/');
});

it('gives accepting and refusing the same look, in the colours of the site', function (): void {
    $banner = (new ConsentBannerRenderHook)->render(new RenderHookContext(location: 'bodyClose', item: null));
    preg_match('#<style>(.*?)</style>#s', $banner, $style);
    preg_match_all('#<button\b([^>]*)>#', $banner, $buttons);

    // No rule and no attribute sets one of the two apart; only the hook of the script differs.
    expect($style[1] ?? '')->not->toContain('data-privacy-consent-accept')
        ->not->toContain('data-privacy-consent-reject')
        ->toContain('--foundation-surface-bg')
        ->toContain('--foundation-primary-action')
        ->and(array_map(static fn (string $attributes): string => mb_trim((string) preg_replace('/\s+/', ' ', $attributes)), $buttons[1]))
        ->toBe(['type="button" data-privacy-consent-accept', 'type="button" data-privacy-consent-reject']);
});
