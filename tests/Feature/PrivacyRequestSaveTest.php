<?php

declare(strict_types=1);

namespace Capell\PrivacyCenter\Tests\Feature;

use Capell\Admin\Providers\AdminServiceProvider;
use Capell\Admin\Providers\Filament\AdminPanelProvider;
use Capell\Core\Facades\CapellCore;
use Capell\Core\Models\Site;
use Capell\PrivacyCenter\Actions\MarkPrivacyRequestFulfilledAction;
use Capell\PrivacyCenter\Actions\MarkPrivacyRequestVerifiedAction;
use Capell\PrivacyCenter\Actions\NotifyOverduePrivacyRequestsAction;
use Capell\PrivacyCenter\Actions\OpenPrivacyRequestAction;
use Capell\PrivacyCenter\Data\PrivacyRequestData;
use Capell\PrivacyCenter\Enums\PolicyType;
use Capell\PrivacyCenter\Enums\PrivacyRequestStatus;
use Capell\PrivacyCenter\Enums\PrivacyRequestType;
use Capell\PrivacyCenter\Enums\PrivacyVerificationMethod;
use Capell\PrivacyCenter\Enums\RetentionAction;
use Capell\PrivacyCenter\Filament\Resources\ConsentPolicies\Pages\CreateConsentPolicy;
use Capell\PrivacyCenter\Filament\Resources\ConsentPolicies\Pages\EditConsentPolicy;
use Capell\PrivacyCenter\Filament\Resources\PrivacyRequests\Pages\EditPrivacyRequest;
use Capell\PrivacyCenter\Filament\Resources\RetentionRules\Pages\CreateRetentionRule;
use Capell\PrivacyCenter\Filament\Resources\RetentionRules\Pages\EditRetentionRule;
use Capell\PrivacyCenter\Models\ConsentPolicy;
use Capell\PrivacyCenter\Models\ConsentRecord;
use Capell\PrivacyCenter\Models\PrivacyRequest;
use Capell\PrivacyCenter\Models\PrivacyReviewCandidate;
use Capell\PrivacyCenter\Models\RetentionRule;
use Capell\PrivacyCenter\Notifications\PrivacyRequestsOverdueNotification;
use Capell\PrivacyCenter\Providers\AdminServiceProvider as PrivacyAdminServiceProvider;
use Capell\PrivacyCenter\Providers\PrivacyCenterServiceProvider;
use Capell\PrivacyCenter\Support\PrivacyOverdueRecipients;
use Capell\PrivacyCenter\Support\PrivacySubjectEraserRegistry;
use Capell\Tests\AbstractTestCase;
use Capell\Tests\Fixtures\Models\User;
use Capell\Tests\Support\Concerns\CreatesAdminUser;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Livewire\LivewireServiceProvider;
use Override;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Drives the real edit page and reads the stored row, because the faults here were a page writing back its own older
 * copy. Runs on SQLite by default and on MariaDB when DB_CONNECTION names one.
 */
final class PrivacyRequestSaveTest extends AbstractTestCase
{
    use CreatesAdminUser;

    private const string PERSON = 'Jane Example, 1 High Street';

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        config()->set('capell-privacy-center.hash_secret', 'test-save-secret');
        $this->actingAsAdmin();
    }

    /** @return array<string, array{PrivacyRequestType, string, array<string, mixed>, Closure(self, PrivacyRequest): void}> */
    public static function workflowActions(): array
    {
        $verified = static fn (self $test, PrivacyRequest $request): PrivacyRequest => MarkPrivacyRequestVerifiedAction::run($request);
        $needsReview = static fn (Model $subject): int => 0;

        return [
            'erase and fulfil' => [PrivacyRequestType::Delete, 'mark_fulfilled', [], static function (self $test, PrivacyRequest $request) use ($verified): void {
                $verified($test, $request);
            }],
            'fulfil, held for review' => [PrivacyRequestType::Delete, 'mark_fulfilled', [], static function (self $test, PrivacyRequest $request) use ($verified, $needsReview): void {
                resolve(PrivacySubjectEraserRegistry::class)->register('legacy', $needsReview, static fn (Model $subject): bool => true);
                $verified($test, $request);
            }],
            'record fulfilment' => [PrivacyRequestType::Export, 'mark_fulfilled', [], static function (self $test, PrivacyRequest $request) use ($verified): void {
                $verified($test, $request);
            }],
            'mark verified' => [PrivacyRequestType::Delete, 'mark_verified', [
                'verification_method' => PrivacyVerificationMethod::EmailConfirmation->value,
                'verification_evidence' => 'Confirmed by email.',
            ], static function (self $test, PrivacyRequest $request): void {
                $request->forceFill(['status' => PrivacyRequestStatus::Verifying, 'due_at' => null])->save();
            }],
            'link account' => [PrivacyRequestType::Delete, 'link_subject', ['subject_id' => 'person'], static function (self $test, PrivacyRequest $request) use ($verified): void {
                $verified($test, $request);
                $request->forceFill(['subject_type' => null, 'subject_id' => null])->save();
                MarkPrivacyRequestFulfilledAction::run($request);
            }],
            'close without a match' => [PrivacyRequestType::Delete, 'close_without_match', [], static function (self $test, PrivacyRequest $request) use ($verified): void {
                $verified($test, $request);
                $request->forceFill(['subject_type' => null, 'subject_id' => null, 'requester_email' => 'nobody@example.test'])->save();
            }],
            'create a download link' => [PrivacyRequestType::Export, 'create_export_link', [], static function (self $test, PrivacyRequest $request) use ($verified): void {
                $verified($test, $request);
                MarkPrivacyRequestFulfilledAction::run($request);
            }],
            'review a hold' => [PrivacyRequestType::Delete, 'review_candidates', [
                'candidate_id' => 'candidate', 'resolution' => 'unrelated', 'case_reference' => 'CASE-1', 'confirmed' => true,
            ], static function (self $test, PrivacyRequest $request) use ($verified, $needsReview): void {
                resolve(PrivacySubjectEraserRegistry::class)->register('legacy', $needsReview, static fn (Model $subject): bool => true);
                $verified($test, $request);
                MarkPrivacyRequestFulfilledAction::run($request);
            }],
            'reject' => [PrivacyRequestType::Delete, 'reject', ['reason' => 'Not the account holder.'], static function (self $test, PrivacyRequest $request): void {}],
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  Closure(self, PrivacyRequest): void  $prepare
     */
    #[DataProvider('workflowActions')]
    public function test_saving_after_a_workflow_action_changes_nothing_the_action_wrote(PrivacyRequestType $type, string $action, array $data, Closure $prepare): void
    {
        $person = $this->person();
        $request = $this->request($person, $type);
        $prepare($this, $request);

        if (($data['subject_id'] ?? null) === 'person') {
            $data['subject_id'] = $person->getKey();
        }

        if (($data['candidate_id'] ?? null) === 'candidate') {
            $data['candidate_id'] = PrivacyReviewCandidate::query()->sole()->id;
        }

        $before = $this->stored($request);
        $page = $this->page($request)->callAction($action, $data)->assertHasNoActionErrors();
        $written = $this->stored($request);

        if (! in_array($action, ['create_export_link', 'review_candidates'], true)) {
            $this->assertNotSame($before, $written);
        }

        $page->call('save')->assertHasNoFormErrors()->call('save')->assertHasNoFormErrors();
        $this->assertSame($written, $this->stored($request));
    }

    public function test_an_erasure_on_the_page_stays_after_a_save_and_leaves_the_page(): void
    {
        $request = $this->verifiedDeletion();
        $page = $this->page($request)->callAction('mark_fulfilled')->assertHasNoActionErrors();
        $this->assertStringNotContainsString('Jane', $this->pageData($page));
        $page->call('save')->assertHasNoFormErrors();

        $stored = $this->stored($request);
        $this->assertNull($stored['metadata']);
        $this->assertTrue(data_get($stored, 'workflow_payload.erasure_completed'));
        $this->assertIsInt(data_get($stored, 'workflow_payload.erased_records'));
        foreach (['requester_type', 'requester_id', 'subject_type', 'subject_id', 'email_hash', 'verification_evidence'] as $erased) {
            $this->assertNull($stored[$erased], $erased);
        }
    }

    public function test_a_page_opened_before_an_erasure_elsewhere_cannot_bring_the_data_back(): void
    {
        $person = $this->person();
        $request = $this->verifiedDeletion($person);
        // Another request by the same person is cleared by the same erasure without being fulfilled itself.
        $other = $this->request($person, PrivacyRequestType::Rectify);
        $untouched = $this->page($request);
        $otherPage = $this->page($other);
        $edited = $this->page($request)->fillForm(['metadata' => [['key' => 'note', 'value' => self::PERSON . ', back door']]]);
        $renamed = $this->page($request)->fillForm(['metadata' => [['key' => 'address', 'value' => self::PERSON]]]);
        $moved = $this->page($request)->fillForm(['metadata' => [], 'workflow_payload' => [['key' => 'note', 'value' => self::PERSON]]]);

        MarkPrivacyRequestFulfilledAction::run($request);
        $erased = $this->stored($request);
        $erasedOther = $this->stored($other);
        $this->assertNull($erased['metadata']);
        $this->assertNull($erasedOther['metadata']);

        $untouched->call('save')->assertHasNoFormErrors();
        $this->assertSame($erased, $this->stored($request));
        $otherPage->call('save')->assertHasNoFormErrors();
        $this->assertSame($erasedOther, $this->stored($other));

        foreach ([[$edited, 'metadata'], [$renamed, 'metadata'], [$moved, 'workflow_payload']] as [$page, $field]) {
            // Refused every time, not only on the first press.
            $page->call('save')->assertHasFormErrors([$field]);
            $page->call('save')->assertHasFormErrors([$field]);
            $this->assertSame($erased, $this->stored($request));
        }
    }

    public function test_text_typed_before_an_erasure_on_the_same_page_is_refused_out_loud(): void
    {
        $request = $this->verifiedDeletion();
        $page = $this->page($request)
            ->fillForm(['metadata' => [['key' => 'note', 'value' => self::PERSON], ['key' => 'phone', 'value' => '01632 960000']]])
            ->callAction('mark_fulfilled')->assertHasNoActionErrors();
        $erased = $this->stored($request);

        $page->call('save')->assertHasFormErrors(['metadata'])
            ->assertSee(__('capell-privacy-center::privacy.admin.messages.details_erased'));
        $this->assertSame($erased, $this->stored($request));
        $this->assertStringContainsString('01632 960000', $this->pageData($page));
    }

    public function test_an_unsaved_change_survives_an_action_that_did_not_touch_it(): void
    {
        $request = $this->request($this->person(), PrivacyRequestType::Delete);
        $page = $this->page($request)
            ->fillForm(['metadata' => [['key' => 'note', 'value' => 'Called back']]])
            ->callAction('mark_verified', ['verification_method' => PrivacyVerificationMethod::EmailConfirmation->value, 'verification_evidence' => 'Confirmed by email.'])
            ->assertHasNoActionErrors();
        $verified = $this->stored($request);
        $page->call('save')->assertHasNoFormErrors();

        $this->assertSame([...$verified, 'metadata' => ['note' => 'Called back']], $this->stored($request));
    }

    public function test_it_saves_a_change_beside_what_was_recorded_elsewhere(): void
    {
        $request = $this->request($this->person(), PrivacyRequestType::Export, ['note' => 'First', 'queue' => 'Post', 'calls' => 2]);
        $page = $this->page($request)->set('data.metadata.0.value', 'Second');
        $request->forceFill(['metadata' => ['note' => 'First', 'queue' => 'Email', 'calls' => 2, 'retained_erased.forms.hold' => '4, 5']])->save();

        $page->call('save')->assertHasNoFormErrors();
        $this->assertSame(['note' => 'Second', 'queue' => 'Email', 'calls' => 2, 'retained_erased.forms.hold' => '4, 5'], $this->stored($request)['metadata']);

        // The page now shows what is stored, so the next change is compared with that.
        $page->assertSet('data.metadata.1.value', 'Email')->set('data.metadata.0.value', 'Third')->call('save')->assertHasNoFormErrors();
        $this->assertSame(['note' => 'Third', 'queue' => 'Email', 'calls' => 2, 'retained_erased.forms.hold' => '4, 5'], $this->stored($request)['metadata']);

        // Removing an entry, and reordering the rest, are changes too.
        $page->fillForm(['metadata' => [['key' => 'queue', 'value' => 'Email'], ['key' => 'note', 'value' => 'Third']]])->call('save')->assertHasNoFormErrors();
        $this->assertSame(['queue' => 'Email', 'note' => 'Third'], $this->stored($request)['metadata']);
    }

    public function test_it_refuses_a_save_when_both_changed_the_same_entry(): void
    {
        $request = $this->request($this->person(), PrivacyRequestType::Export, ['note' => 'First']);
        $edited = $this->page($request)->set('data.metadata.0.value', 'Mine');
        $removed = $this->page($request)->fillForm(['metadata' => []]);
        $added = $this->page($request)->fillForm(['metadata' => [['key' => 'note', 'value' => 'First'], ['key' => 'notice', 'value' => 'Mine']]]);
        $theirs = ['note' => 'Theirs', 'notice' => ['status' => 'sent']];
        $request->forceFill(['metadata' => $theirs])->save();

        foreach ([[$edited, 'note'], [$removed, 'note'], [$added, 'notice']] as [$page, $entry]) {
            $page->call('save')->assertHasFormErrors(['metadata'])
                ->assertSee(__('capell-privacy-center::privacy.admin.messages.details_changed_elsewhere', ['entries' => $entry]));
            $this->assertSame($theirs, $this->stored($request)['metadata']);
        }

        // The same change by both is no conflict.
        $request->forceFill(['metadata' => ['note' => 'Mine']])->save();
        $edited->call('save')->assertHasNoFormErrors();
        $this->assertSame(['note' => 'Mine'], $this->stored($request)['metadata']);
    }

    public function test_a_page_opened_before_the_field_kept_its_entries_saves_only_when_nothing_differs(): void
    {
        $request = $this->verifiedDeletion();
        $page = $this->page($request)->set('data.metadata_opened')->call('save')->assertHasNoFormErrors();
        $this->assertSame(['note' => self::PERSON], $this->stored($request)['metadata']);

        $page->set('data.metadata_opened');
        MarkPrivacyRequestFulfilledAction::run($request);
        $erased = $this->stored($request);
        $page->call('save')->assertHasFormErrors(['metadata']);
        $this->assertSame($erased, $this->stored($request));
    }

    public function test_the_deadline_started_while_the_page_was_open_survives_a_save(): void
    {
        $request = $this->request($this->person(), PrivacyRequestType::Export);
        $request->forceFill(['status' => PrivacyRequestStatus::Verifying, 'due_at' => null])->save();
        $untouched = $this->page($request);
        // The requester opens the emailed link.
        MarkPrivacyRequestVerifiedAction::run($request);
        $due = $this->stored($request)['due_at'];
        $this->assertNotNull($due);

        $untouched->call('save')->assertHasNoFormErrors();
        $this->assertSame($due, $this->stored($request)['due_at']);

        $first = $this->page($request)->fillForm(['due_at' => '2027-03-01 09:00:00']);
        $second = $this->page($request)->fillForm(['due_at' => '2027-04-01 09:00:00']);
        $first->call('save')->assertHasNoFormErrors();
        $second->call('save')->assertHasFormErrors(['due_at']);
        $this->assertSame('2027-03-01 09:00:00', $this->stored($request)['due_at']);
    }

    /** Red before: the page ended in a server error, and nobody was told that the request is still open. */
    public function test_a_failed_erasure_is_explained_and_leaves_the_request_open(): void
    {
        resolve(PrivacySubjectEraserRegistry::class)->register('broken-package', static fn (Model $subject): int => throw new RuntimeException('Disk full.'));
        $request = $this->verifiedDeletion();

        $this->page($request)->callAction('mark_fulfilled')
            ->assertNotified((string) __('capell-privacy-center::privacy.admin.messages.privacy_request_not_finished'));

        $this->assertSame('processing', $this->stored($request)['status']);
    }

    /** Red before: staff were told that the request is fulfilled, and not that the account with its name and address stays. */
    public function test_staff_are_told_when_the_account_outlives_the_erasure(): void
    {
        $person = $this->person();

        $this->page($this->verifiedDeletion($person))->callAction('mark_fulfilled')->assertHasNoActionErrors()
            ->assertNotified((string) __('capell-privacy-center::privacy.admin.messages.privacy_request_account_remains'));

        $this->assertTrue($person->newQuery()->whereKey($person->getKey())->exists());
    }

    /** Red before: with no address set, a request ran past its deadline by law and only the log said so. */
    public function test_whoever_may_handle_an_overdue_request_hears_of_it_when_no_address_is_set(): void
    {
        Notification::fake();
        config()->set('capell-privacy-center.overdue_alerts', ['enabled' => true, 'recipients' => []]);
        $request = $this->request($this->person(), PrivacyRequestType::Access);
        $request->forceFill(['due_at' => now()->subDay()])->save();

        $result = NotifyOverduePrivacyRequestsAction::run();

        $this->assertSame([1, 0], [$result->requests, $result->unannounced]);
        Notification::assertSentOnDemandTimes(PrivacyRequestsOverdueNotification::class, 1);
        Notification::assertSentOnDemand(
            PrivacyRequestsOverdueNotification::class,
            fn (PrivacyRequestsOverdueNotification $notification, array $channels, AnonymousNotifiable $to): bool => $to->routes['mail'] === mb_strtolower($this->authenticatedUser()->email),
        );
    }

    public function test_policies_and_retention_rules_keep_details_recorded_while_their_page_is_open(): void
    {
        $policy = ConsentPolicy::query()->create(['key' => 'cookies', 'version' => '1', 'title' => 'Cookies', 'type' => PolicyType::Cookie, 'metadata' => ['owner' => 'Legal']]);
        $rule = RetentionRule::query()->create(['data_domain' => 'consent', 'record_type' => ConsentRecord::class, 'retention_days' => 30, 'action' => RetentionAction::Review, 'is_active' => true, 'metadata' => ['owner' => 'Legal']]);

        foreach ([[EditConsentPolicy::class, $policy], [EditRetentionRule::class, $rule]] as [$class, $record]) {
            $page = Livewire::test($class, ['record' => $record->getKey()]);
            $record->forceFill(['metadata' => ['owner' => 'Legal', 'imported' => 'yes']])->save();
            $page->call('save')->assertHasNoFormErrors();
            $this->assertSame(['owner' => 'Legal', 'imported' => 'yes'], $record->refresh()->metadata);

            $page->set('data.metadata.0.value', 'Finance')->call('save')->assertHasNoFormErrors()
                ->set('data.metadata.0.value', 'Support')->call('save')->assertHasNoFormErrors();
            $this->assertSame(['owner' => 'Support', 'imported' => 'yes'], $record->refresh()->metadata);
        }
    }

    /** Red before: a second policy with the same key and version ended in a server error, or was saved twice for every site. */
    public function test_the_same_policy_version_or_retention_rule_is_refused_on_the_form(): void
    {
        ConsentPolicy::query()->create(['key' => 'cookies', 'version' => '1', 'title' => 'Cookies', 'type' => PolicyType::Cookie]);
        RetentionRule::query()->create(['data_domain' => 'consent', 'record_type' => ConsentRecord::class, 'retention_days' => 30, 'action' => RetentionAction::Review, 'is_active' => true]);

        Livewire::test(CreateConsentPolicy::class)
            ->fillForm(['key' => 'cookies', 'version' => '1', 'title' => 'Again', 'type' => PolicyType::Cookie->value])
            ->call('create')->assertHasFormErrors(['version'])
            ->fillForm(['version' => '2'])
            ->call('create')->assertHasNoFormErrors();

        $rule = ['data_domain' => 'consent', 'record_type' => ConsentRecord::class, 'retention_days' => 60, 'action' => RetentionAction::Review->value];
        Livewire::test(CreateRetentionRule::class)
            ->fillForm($rule)
            ->call('create')->assertHasFormErrors(['record_type'])
            // A minus number would reach into the future and take in every record.
            ->fillForm(array_replace($rule, ['data_domain' => 'other', 'retention_days' => -30]))
            ->call('create')->assertHasFormErrors(['retention_days'])
            // No days at all would take every record in the next nightly run.
            ->fillForm(['retention_days' => 0])
            ->call('create')->assertHasFormErrors(['retention_days']);
    }

    /** Red before: roles were looked up with no site chosen, so whoever handles only one site was never found by the daily run. */
    public function test_the_person_who_handles_only_the_site_of_an_overdue_request_is_told(): void
    {
        Notification::fake();
        config()->set('capell-privacy-center.overdue_alerts.recipients', []);
        config()->set('permission.teams', true);

        $registrar = resolve(PermissionRegistrar::class);
        $registrar->teams = true;

        auth()->logout();
        User::query()->delete();
        [$site, $otherSite] = [Site::factory()->create(), Site::factory()->create()];
        $permission = Permission::findOrCreate('Update:PrivacyRequest', 'web');
        Role::findOrCreate('privacy_reviewer', 'web')->givePermissionTo($permission);
        $handler = $this->createUser(['email' => 'handler@example.test']);
        $handler->assignRoleForSite($site, 'privacy_reviewer');
        $this->createUser(['email' => 'other@example.test'])->assignRoleForSite($otherSite, 'privacy_reviewer');
        $registrar->setPermissionsTeamId(null);
        $request = $this->request($this->person(), PrivacyRequestType::Access);
        $request->forceFill(['site_id' => $site->getKey(), 'status' => PrivacyRequestStatus::Processing, 'due_at' => now()->subDay()])->save();

        $this->assertSame(['handler@example.test'], PrivacyOverdueRecipients::whoMayHandle($request));
        $this->assertNull($registrar->getPermissionsTeamId());
        $this->assertSame(1, NotifyOverduePrivacyRequestsAction::run()->recipients);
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

    private function person(): User
    {
        return $this->createUser(['name' => 'Jane Example', 'email' => 'jane@example.test']);
    }

    /** @param array<string, mixed> $metadata */
    private function request(User $person, PrivacyRequestType $type, array $metadata = ['note' => self::PERSON]): PrivacyRequest
    {
        return OpenPrivacyRequestAction::run(new PrivacyRequestData(
            type: $type,
            email: 'jane@example.test',
            workflowPayload: ['scope' => 'jane@example.test'],
            metadata: $metadata,
        ), requester: $person, subject: $person);
    }

    private function verifiedDeletion(?User $person = null): PrivacyRequest
    {
        return MarkPrivacyRequestVerifiedAction::run($this->request($person ?? $this->person(), PrivacyRequestType::Delete), evidence: 'Jane showed a passport.');
    }

    private function page(PrivacyRequest $request): Testable
    {
        return Livewire::test(EditPrivacyRequest::class, ['record' => $request->getRouteKey()])->assertSuccessful();
    }

    private function pageData(Testable $page): string
    {
        return json_encode($page->get('data'), JSON_THROW_ON_ERROR);
    }

    /** @return array<string, mixed> The row as stored, read past the model. */
    private function stored(PrivacyRequest $request): array
    {
        $row = (array) DB::table($request->getTable())->where('id', $request->id)->sole();
        unset($row['updated_at']);

        foreach (['metadata', 'workflow_payload'] as $column) {
            $row[$column] = is_string($row[$column]) ? json_decode($row[$column], true, flags: JSON_THROW_ON_ERROR) : null;
        }

        return $row;
    }
}
