<?php

declare(strict_types=1);

namespace Capell\PrivacyCenter\Tests\Feature;

use Capell\Admin\Providers\AdminServiceProvider;
use Capell\Admin\Providers\Filament\AdminPanelProvider;
use Capell\Core\Facades\CapellCore;
use Capell\PrivacyCenter\Actions\MarkPrivacyRequestFulfilledAction;
use Capell\PrivacyCenter\Actions\MarkPrivacyRequestVerifiedAction;
use Capell\PrivacyCenter\Actions\OpenPrivacyRequestAction;
use Capell\PrivacyCenter\Data\PrivacyRequestData;
use Capell\PrivacyCenter\Enums\PrivacyRequestType;
use Capell\PrivacyCenter\Filament\Resources\PrivacyRequests\Pages\EditPrivacyRequest;
use Capell\PrivacyCenter\Models\PrivacyReviewCandidate;
use Capell\PrivacyCenter\Models\PrivacyReviewDelivery;
use Capell\PrivacyCenter\Providers\AdminServiceProvider as PrivacyAdminServiceProvider;
use Capell\PrivacyCenter\Providers\PrivacyCenterServiceProvider;
use Capell\PrivacyCenter\Support\PrivacySubjectEraserRegistry;
use Capell\Tests\AbstractTestCase;
use Capell\Tests\Support\Concerns\CreatesAdminUser;
use Illuminate\Database\Eloquent\Model;
use Livewire\Livewire;
use Livewire\LivewireServiceProvider;
use Override;

final class PrivacyReviewFilamentTest extends AbstractTestCase
{
    use CreatesAdminUser;

    public function test_it_reviews_and_records_request_delivery_through_the_real_edit_page(): void
    {
        $this->actingAsAdmin();
        config()->set('capell-privacy-center.hash_secret', 'test-review-secret');
        $subject = $this->authenticatedUser();
        resolve(PrivacySubjectEraserRegistry::class)->register('legacy', static fn (Model $subject): int => 0, static fn (Model $subject): bool => true);
        $request = OpenPrivacyRequestAction::run(new PrivacyRequestData(type: PrivacyRequestType::Export), subject: $subject);
        MarkPrivacyRequestVerifiedAction::run($request);
        MarkPrivacyRequestFulfilledAction::run($request);
        $candidate = PrivacyReviewCandidate::query()->sole();

        $page = Livewire::test(EditPrivacyRequest::class, ['record' => $request->getRouteKey()])
            ->assertSuccessful()
            ->mountAction('review_candidates')
            ->assertMountedActionModalSee('legacy')
            ->assertMountedActionModalSee('unscoped');
        $page->fillForm([
            'candidate_id' => $candidate->id,
            'resolution' => 'delivered',
            'case_reference' => 'CASE-FILAMENT-1',
            'confirmed' => true,
        ])->callMountedAction()->assertHasNoActionErrors();

        $delivery = PrivacyReviewDelivery::query()->sole();
        $this->assertSame($request->id, $delivery->privacy_request_id);
        $this->assertSame($subject->getKey(), $delivery->resolver_id);
        $this->assertSame('CASE-FILAMENT-1', $delivery->case_reference);
    }

    public function test_it_saves_a_request_that_holds_recorded_details_and_keeps_them(): void
    {
        $this->actingAsAdmin();
        $request = OpenPrivacyRequestAction::run(new PrivacyRequestData(type: PrivacyRequestType::Export), subject: $this->authenticatedUser());
        $notice = ['status' => 'sent', 'at' => '2026-01-01T00:00:00+00:00'];
        $request->forceFill(['metadata' => ['completion_notice' => $notice, 'note' => 'First'], 'workflow_payload' => ['scope' => ['account', 'consent']]])->save();

        $page = Livewire::test(EditPrivacyRequest::class, ['record' => $request->getRouteKey()])
            ->assertSee(__('capell-privacy-center::privacy.admin.fields.recorded_details'))
            ->fillForm(['metadata' => [['key' => 'note', 'value' => 'Second']]]);
        // Recorded by another process while the page was open.
        $later = ['recorded_at' => '2026-01-02T00:00:00+00:00'];
        $request->forceFill(['metadata' => ['completion_notice' => $notice, 'note' => 'First', 'no_matching_person' => $later]])->save();
        $page->call('save')->assertHasNoFormErrors();

        $request->refresh();
        $this->assertEquals(['note' => 'Second', 'completion_notice' => $notice, 'no_matching_person' => $later], $request->metadata);
        $this->assertSame(['scope' => ['account', 'consent']], $request->workflow_payload);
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
}
