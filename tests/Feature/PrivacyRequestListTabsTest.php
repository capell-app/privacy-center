<?php

declare(strict_types=1);

namespace Capell\PrivacyCenter\Tests\Feature;

use Capell\Admin\Providers\AdminServiceProvider;
use Capell\Admin\Providers\Filament\AdminPanelProvider;
use Capell\Core\Facades\CapellCore;
use Capell\PrivacyCenter\Enums\PrivacyRequestStatus;
use Capell\PrivacyCenter\Enums\PrivacyRequestType;
use Capell\PrivacyCenter\Filament\Resources\PrivacyRequests\Pages\ListPrivacyRequests;
use Capell\PrivacyCenter\Models\PrivacyRequest;
use Capell\PrivacyCenter\Providers\AdminServiceProvider as PrivacyAdminServiceProvider;
use Capell\PrivacyCenter\Providers\PrivacyCenterServiceProvider;
use Capell\Tests\AbstractTestCase;
use Capell\Tests\Support\Concerns\CreatesAdminUser;
use Illuminate\Support\Collection;
use Livewire\Livewire;
use Livewire\LivewireServiceProvider;
use Override;
use PHPUnit\Framework\Attributes\DataProvider;

final class PrivacyRequestListTabsTest extends AbstractTestCase
{
    use CreatesAdminUser;

    /** @return array<string, array{string, list<string>}> */
    public static function tabs(): array
    {
        return [
            'open' => ['open', ['submitted', 'verifying', 'processing-due', 'processing-late']],
            'overdue' => ['overdue', ['processing-late']],
            'closed' => ['closed', ['fulfilled', 'rejected']],
        ];
    }

    /** @param  list<string>  $expectedReferences */
    #[DataProvider('tabs')]
    public function test_each_tab_shows_its_requests_and_counts_open_and_overdue_ones(string $tab, array $expectedReferences): void
    {
        $this->actingAsAdmin();
        $requests = $this->createRequests();
        $expected = $requests->only($expectedReferences);

        $page = Livewire::test(ListPrivacyRequests::class)
            ->set('activeTab', $tab)
            ->assertSuccessful()
            ->assertCountTableRecords($expected->count())
            ->assertCanSeeTableRecords($expected)
            ->assertCanNotSeeTableRecords($requests->except($expectedReferences));

        $tabs = capell_test_instance($page->instance(), ListPrivacyRequests::class)->getTabs();
        $this->assertSame('4', $tabs['open']->getBadge());
        $this->assertSame('1', $tabs['overdue']->getBadge());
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

    /** @return Collection<string, PrivacyRequest> */
    private function createRequests(): Collection
    {
        return collect([
            'submitted' => [PrivacyRequestStatus::Submitted, null],
            // Verification has not started the clock, so a past due date is not overdue.
            'verifying' => [PrivacyRequestStatus::Verifying, now()->subDay()],
            'processing-due' => [PrivacyRequestStatus::Processing, now()->addDays(5)],
            'processing-late' => [PrivacyRequestStatus::Processing, now()->subDay()],
            'fulfilled' => [PrivacyRequestStatus::Fulfilled, now()->subDay()],
            'rejected' => [PrivacyRequestStatus::Rejected, null],
        ])->map(fn (array $state, string $reference): PrivacyRequest => PrivacyRequest::query()->create([
            'reference' => $reference,
            'type' => PrivacyRequestType::Access,
            'status' => $state[0],
            'due_at' => $state[1],
            'submitted_at' => now(),
        ]));
    }
}
