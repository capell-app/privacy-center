<?php

declare(strict_types=1);

use Capell\Core\Contracts\Privacy\ConsentDecisionProvider;
use Capell\Core\Data\Rendering\RenderHookContext;
use Capell\Core\Enums\ConsentDecision;
use Capell\Frontend\Data\FrontendRenderContextData;
use Capell\Frontend\Support\Render\PublicViewQueryGuard;
use Capell\Frontend\Support\Routing\FrontendRouteMiddlewareRegistry;
use Capell\PrivacyCenter\Actions\RegisterConsentPolicyAction;
use Capell\PrivacyCenter\Actions\RegisterPrivacyCenterFrontendRenderHooksAction;
use Capell\PrivacyCenter\Actions\ResolveConsentSiteIdAction;
use Capell\PrivacyCenter\Data\ConsentPolicyData;
use Capell\PrivacyCenter\Enums\CookieCategory;
use Capell\PrivacyCenter\Enums\PolicyType;
use Capell\PrivacyCenter\Http\Middleware\PrimeConsentPolicyVersion;
use Capell\PrivacyCenter\Support\ConsentCookie;
use Capell\PrivacyCenter\Support\RenderHooks\ConsentRuntimeRenderHook;
use Capell\PrivacyCenter\Tests\PrivacyCenterTestCase;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

uses(PrivacyCenterTestCase::class);

/**
 * Runs Privacy Center's middleware from the frontend route group, as a public page request would
 * before its page renders.
 */
function runPrivacyCenterFrontendMiddleware(Request $request): void
{
    $privacyMiddleware = array_filter(
        resolve(FrontendRouteMiddlewareRegistry::class)->all(),
        static fn (string $middleware): bool => str_starts_with($middleware, 'Capell\\PrivacyCenter\\'),
    );

    foreach ($privacyMiddleware as $middleware) {
        resolve($middleware)->handle($request, static fn (): Response => new Response);
    }
}

beforeEach(function (): void {
    app()->singleton(FrontendRouteMiddlewareRegistry::class);
    RegisterPrivacyCenterFrontendRenderHooksAction::run(app(), 'privacy-center');

    config([
        'capell-frontend.public_view_query_guard.enabled' => true,
        'capell-frontend.public_view_query_guard.mode' => 'exception',
        'capell-frontend.public_view_query_guard.ignored_connections' => [],
    ]);

    $siteId = $this->createPrivacyCenterSite();
    ResolveConsentSiteIdAction::shouldRun()->andReturn($siteId);
    RegisterConsentPolicyAction::run(new ConsentPolicyData(
        key: 'cookies',
        version: '2026-11-guarded',
        title: 'Cookie policy',
        type: PolicyType::Cookie,
        siteId: $siteId,
        publishedAt: now()->subMinute(),
    ));
});

it('renders the consent runtime and consent decisions on a public page without querying while it renders', function (): void {
    $request = Request::create('/');
    $request->cookies->set(ConsentCookie::NAME, json_encode(['id' => (string) Str::uuid(), 'v' => '2026-11-guarded', 'c' => [CookieCategory::Marketing->value]], JSON_THROW_ON_ERROR));
    app()->instance('request', $request);

    runPrivacyCenterFrontendMiddleware($request);

    $queries = [];
    DB::listen(static function (QueryExecuted $query) use (&$queries): void {
        $queries[] = $query->sql;
    });

    $guard = resolve(PublicViewQueryGuard::class);
    $runtime = '';
    $decision = null;
    $guard->guard(new FrontendRenderContextData(null, null, null, null, null), static function () use ($request, &$runtime, &$decision): void {
        $runtime = (new ConsentRuntimeRenderHook)->render(new RenderHookContext(location: 'headOpen', item: null));
        $decision = resolve(ConsentDecisionProvider::class)->decide('marketing', $request);
    });

    preg_match('#<script type="application/json" id="capell-privacy-consent-config">(.*?)</script>#s', $runtime, $config);
    /** @var array{version: string} $decoded */
    $decoded = json_decode($config[1] ?? '', true, flags: JSON_THROW_ON_ERROR);

    expect($decoded['version'])->toBe('2026-11-guarded')
        ->and($decision)->toBe(ConsentDecision::Granted)
        ->and($queries)->toBe([]);
});

it('looks the policy version up last in the frontend route group, after the site is resolved', function (): void {
    $middleware = resolve(FrontendRouteMiddlewareRegistry::class)->all();

    expect(array_slice($middleware, -1))->toBe([PrimeConsentPolicyVersion::class])
        ->and(array_search('frontend.resolve', $middleware, true))->toBeLessThan(count($middleware) - 1);
});
