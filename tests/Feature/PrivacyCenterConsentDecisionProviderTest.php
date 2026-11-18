<?php

declare(strict_types=1);

use Capell\Core\Contracts\ActivitySettingsReader;
use Capell\Core\Contracts\Privacy\ConsentDecisionProvider;
use Capell\Core\Enums\ConsentDecision;
use Capell\Core\Models\ActivityBucket;
use Capell\Core\Models\ActivityVisitor;
use Capell\Core\Models\Language;
use Capell\Core\Models\Page;
use Capell\Core\Models\PageUrl;
use Capell\Core\Models\Site;
use Capell\Core\Models\SiteDomain;
use Capell\Frontend\Http\Controllers\ActivityBeaconController;
use Capell\PrivacyCenter\Actions\RegisterConsentPolicyAction;
use Capell\PrivacyCenter\Actions\ResolveConsentSiteIdAction;
use Capell\PrivacyCenter\Data\ConsentPolicyData;
use Capell\PrivacyCenter\Enums\PolicyType;
use Capell\PrivacyCenter\Support\ConsentCookie;
use Capell\PrivacyCenter\Support\PrivacyCenterConsentDecisionProvider;
use Capell\PrivacyCenter\Tests\PrivacyCenterTestCase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

uses(PrivacyCenterTestCase::class);

beforeEach(function (): void {
    // Package routes and the beacon resolve the site from the request host; these tests use the global policy.
    ResolveConsentSiteIdAction::shouldRun()->andReturn(null);
});

/**
 * @param  array<int, string>  $granted
 * @param  array<string, string>  $headers
 */
function privacyCenterConsentRequest(array $granted = [], ?string $version = '', array $headers = []): Request
{
    $cookies = $version === null ? [] : [ConsentCookie::NAME => json_encode(['id' => (string) Str::uuid(), 'v' => $version, 'c' => array_values($granted)], JSON_THROW_ON_ERROR)];
    $server = [];

    foreach ($headers as $name => $value) {
        $server['HTTP_' . strtoupper(str_replace('-', '_', $name))] = $value;
    }

    return Request::create('http://localhost/', 'GET', cookies: $cookies, server: $server);
}

it('binds Privacy Centre as Core\'s consent decision provider', function (): void {
    /** @var ConsentDecisionProvider $provider */
    $provider = resolve(ConsentDecisionProvider::class);

    expect($provider)->toBeInstanceOf(PrivacyCenterConsentDecisionProvider::class);
});

it('decides from the visitor\'s Privacy Centre choice', function (): void {
    $provider = resolve(ConsentDecisionProvider::class);
    $chosen = privacyCenterConsentRequest(['analytics']);

    expect($provider->decide('analytics', $chosen))->toBe(ConsentDecision::Granted)
        ->and($provider->decide('marketing', $chosen))->toBe(ConsentDecision::Denied)
        ->and($provider->decide('essential', $chosen))->toBe(ConsentDecision::Granted)
        ->and($provider->decide('unknown-purpose', $chosen))->toBe(ConsentDecision::Undecided)
        ->and($provider->decide('analytics', privacyCenterConsentRequest(version: null)))->toBe(ConsentDecision::Undecided)
        ->and($provider->decide('analytics', Request::create('/', cookies: [ConsentCookie::NAME => 'not json'])))->toBe(ConsentDecision::Undecided);
});

it('refuses analytics and marketing under Global Privacy Control or Do Not Track whatever the choice', function (string $header): void {
    $provider = resolve(ConsentDecisionProvider::class);
    $request = privacyCenterConsentRequest(['analytics', 'marketing', 'functional'], headers: [$header => '1']);

    expect($provider->decide('analytics', $request))->toBe(ConsentDecision::Denied)
        ->and($provider->decide('marketing', $request))->toBe(ConsentDecision::Denied)
        ->and($provider->decide('functional', $request))->toBe(ConsentDecision::Granted)
        ->and($provider->decide('analytics', privacyCenterConsentRequest(version: null, headers: [$header => '1'])))->toBe(ConsentDecision::Denied);
})->with(['Sec-GPC', 'DNT']);

it('treats a choice made under an earlier cookie policy version as undecided', function (): void {
    RegisterConsentPolicyAction::run(new ConsentPolicyData(
        key: 'cookies',
        version: 'v2',
        title: 'Cookie policy',
        type: PolicyType::Cookie,
        siteId: null,
        publishedAt: now()->subMinute(),
    ));
    $provider = resolve(ConsentDecisionProvider::class);

    expect($provider->decide('analytics', privacyCenterConsentRequest(['analytics'], 'v1')))->toBe(ConsentDecision::Undecided)
        ->and($provider->decide('analytics', privacyCenterConsentRequest(['analytics'], 'v2')))->toBe(ConsentDecision::Granted);
});

it('maps purposes from Core\'s consent config and Privacy Centre\'s own', function (): void {
    config([
        'capell.privacy.consent.purposes' => ['youtube' => 'marketing'],
        'capell-privacy-center.consent.purposes' => ['openstreetmap' => 'functional', 'youtube' => 'functional', 'analytics' => 'marketing', 'broken' => 'nope'],
    ]);
    $provider = resolve(ConsentDecisionProvider::class);
    $request = privacyCenterConsentRequest(['functional']);

    expect($provider->purposes())->toBe(['youtube' => 'marketing', 'openstreetmap' => 'functional'])
        ->and($provider->decide('openstreetmap', $request))->toBe(ConsentDecision::Granted)
        ->and($provider->decide('youtube', $request))->toBe(ConsentDecision::Denied);
});

it('looks the cookie policy up once per request however many purposes it decides', function (): void {
    $provider = resolve(ConsentDecisionProvider::class);
    $request = privacyCenterConsentRequest(['analytics']);
    DB::enableQueryLog();

    expect($provider->decide('analytics', $request))->toBe(ConsentDecision::Granted)
        ->and($provider->decide('marketing', $request))->toBe(ConsentDecision::Denied)
        ->and($provider->decide('youtube', $request))->toBe(ConsentDecision::Denied)
        ->and(collect(DB::getQueryLog())->filter(static fn (array $query): bool => str_contains($query['query'], 'consent_policies'))->count())->toBe(1);

    // A new request looks again.
    $provider->decide('analytics', privacyCenterConsentRequest(['analytics']));

    expect(collect(DB::getQueryLog())->filter(static fn (array $query): bool => str_contains($query['query'], 'consent_policies'))->count())->toBe(2);
});

it('gives Core\'s page-view counter a visitor marker only when the visitor granted analytics in Privacy Centre', function (): void {
    config(['capell.privacy.first_party_counter' => true, 'activitylog.enabled' => false, 'activitylog.default_auth_driver' => null]);
    app()->instance(ActivitySettingsReader::class, new readonly class implements ActivitySettingsReader
    {
        public function collectionEnabled(): bool
        {
            return true;
        }

        public function searchCollectionEnabled(): bool
        {
            return false;
        }

        public function retentionDays(): int
        {
            return 1;
        }

        public function visitorRetentionDays(): int
        {
            return 30;
        }
    });
    $site = Site::query()->findOrFail($this->createPrivacyCenterSite());
    $language = Language::query()->findOrFail($site->language_id);
    SiteDomain::factory()->default()->site($site)->language($language)->create();
    $page = Page::factory()->site($site)->createOne();
    PageUrl::factory()->page($page)->language($language)->site($site)->state(['url' => '/about'])->create();
    // The controller comes from the container, so it asks whichever consent provider is bound.
    $beacon = static function (array $granted, array $headers = [], string $address = '203.0.113.40'): void {
        $request = privacyCenterConsentRequest($granted, headers: $headers + ['User-Agent' => 'Mozilla/5.0']);
        $request = Request::create('http://localhost/_capell/activity', 'POST', ['type' => 'page_view', 'path' => '/about'], $request->cookies->all(), server: $request->server->all() + ['REMOTE_ADDR' => $address]);

        expect(resolve(ActivityBeaconController::class)($request)->getStatusCode())->toBe(204);
    };

    // Refused in Privacy Centre: nothing is counted.
    $beacon(['functional']);
    expect(ActivityBucket::query()->exists())->toBeFalse()
        ->and(ActivityVisitor::query()->exists())->toBeFalse();

    // Granted, but the browser sends an opt-out signal: still nothing.
    $beacon(['analytics'], ['Sec-GPC' => '1'], '203.0.113.41');
    expect(ActivityVisitor::query()->exists())->toBeFalse();

    // Granted in Privacy Centre: the page view and the visitor marker.
    $beacon(['analytics'], address: '203.0.113.42');
    expect(ActivityBucket::query()->exists())->toBeTrue()
        ->and(ActivityVisitor::query()->count())->toBe(1);
});
