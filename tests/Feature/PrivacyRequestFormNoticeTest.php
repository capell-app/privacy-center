<?php

declare(strict_types=1);

namespace Capell\PrivacyCenter\Tests\Feature;

use Capell\Admin\Filament\Resources\Sites\SiteResource;
use Capell\Admin\Providers\AdminServiceProvider;
use Capell\Admin\Providers\Filament\AdminPanelProvider;
use Capell\Core\Facades\CapellCore;
use Capell\Core\Models\Site;
use Capell\Core\Models\SiteDomain;
use Capell\PrivacyCenter\Filament\Resources\PrivacyRequests\Pages\ListPrivacyRequests;
use Capell\PrivacyCenter\Providers\AdminServiceProvider as PrivacyAdminServiceProvider;
use Capell\PrivacyCenter\Providers\PrivacyCenterServiceProvider;
use Capell\PrivacyCenter\Support\PrivacyRequestIntake;
use Capell\Tests\AbstractTestCase;
use Capell\Tests\Support\Concerns\CreatesAdminUser;
use Livewire\Livewire;
use Livewire\LivewireServiceProvider;
use Override;

final class PrivacyRequestFormNoticeTest extends AbstractTestCase
{
    use CreatesAdminUser;

    public function test_a_form_switched_off_for_the_site_is_said_with_a_link_to_the_setting(): void
    {
        $this->actingAsAdmin();
        config()->set('capell-privacy-center.request_intake.enabled', true);
        $site = $this->site('growers.example.test', on: false);

        Livewire::test(ListPrivacyRequests::class)
            ->assertSeeText('cannot send a request')
            ->assertSeeText('Accept privacy requests from visitors')
            ->assertSee('href="' . SiteResource::getUrl('edit', ['record' => $site]) . '"', escape: false)
            ->assertDontSeeText('CAPELL_PRIVACY_CENTER_REQUEST_INTAKE');
    }

    public function test_a_form_switched_off_on_the_server_is_not_blamed_on_the_site(): void
    {
        $this->actingAsAdmin();
        config()->set('capell-privacy-center.request_intake.enabled', false);
        $this->site('growers.example.test', on: true);

        Livewire::test(ListPrivacyRequests::class)
            ->assertSeeText('CAPELL_PRIVACY_CENTER_REQUEST_INTAKE=true')
            ->assertDontSeeText('Accept privacy requests from visitors')
            ->assertDontSeeText('growers.example.test/privacy/requests');
    }

    public function test_an_open_form_shows_its_address_and_names_the_sites_without_one(): void
    {
        $this->actingAsAdmin();
        config()->set('capell-privacy-center.request_intake.enabled', true);
        $this->site('growers.example.test', on: true);
        $closed = $this->site('members.example.test', on: false);
        $closed->update(['name' => 'Members & friends']);

        Livewire::test(ListPrivacyRequests::class)
            ->assertSeeText('can send a request')
            ->assertSee('href="https://growers.example.test/privacy/requests"', escape: false)
            ->assertSee('Members & friends')
            ->assertDontSeeText('members.example.test/privacy/requests');
    }

    public function test_the_list_is_headed_in_the_language_of_the_reader(): void
    {
        $this->actingAsAdmin();
        app()->setLocale('de');

        $page = Livewire::test(ListPrivacyRequests::class)->instance();

        $this->assertInstanceOf(ListPrivacyRequests::class, $page);
        $this->assertSame('Datenschutzanfragen', $page->getTitle());
    }

    #[Override]
    protected function getPackageServiceName(): string
    {
        return 'capell-privacy-center';
    }

    /** @return list<class-string> */
    #[Override]
    protected function getPackageProviders(mixed $app): array
    {
        return [...array_values(parent::getPackageProviders($app)), AdminServiceProvider::class, PrivacyCenterServiceProvider::class, PrivacyAdminServiceProvider::class, AdminPanelProvider::class, LivewireServiceProvider::class];
    }

    #[Override]
    protected function getEnvironmentSetUp(mixed $app): void
    {
        parent::getEnvironmentSetUp($app);
        CapellCore::forcePackageInstalled(AdminServiceProvider::$packageName);
        CapellCore::forcePackageInstalled(PrivacyCenterServiceProvider::$packageName);
    }

    private function site(string $domain, bool $on): Site
    {
        $site = Site::factory()->create(['meta' => [PrivacyRequestIntake::SITE_META_KEY => $on]]);
        SiteDomain::query()->where('site_id', $site->id)->forceDelete();
        SiteDomain::factory()->create([
            'site_id' => $site->id,
            'language_id' => $site->language_id,
            'domain' => $domain,
            'scheme' => 'https',
            'path' => null,
            'default' => true,
            'status' => true,
        ]);

        return $site;
    }
}
