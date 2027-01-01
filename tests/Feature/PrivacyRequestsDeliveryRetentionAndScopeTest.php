<?php

declare(strict_types=1);

use BezhanSalleh\FilamentShield\FilamentShieldServiceProvider;
use Capell\PrivacyCenter\Actions\AnonymizePrivacySubjectAction;
use Capell\PrivacyCenter\Actions\ApplyRetentionRuleAction;
use Capell\PrivacyCenter\Actions\BuildPrivacyCenterOverviewStatsAction;
use Capell\PrivacyCenter\Actions\CreatePrivacyExportDeliveryAction;
use Capell\PrivacyCenter\Actions\MarkPrivacyRequestFulfilledAction;
use Capell\PrivacyCenter\Actions\MarkPrivacyRequestVerifiedAction;
use Capell\PrivacyCenter\Actions\OpenPrivacyRequestAction;
use Capell\PrivacyCenter\Actions\PurgePrivacyExportDeliveriesAction;
use Capell\PrivacyCenter\Data\PrivacyExportDeliveryLinkData;
use Capell\PrivacyCenter\Data\PrivacyRequestData;
use Capell\PrivacyCenter\Enums\ConsentDecision;
use Capell\PrivacyCenter\Enums\CookieCategory;
use Capell\PrivacyCenter\Enums\PolicyType;
use Capell\PrivacyCenter\Enums\PrivacyRequestStatus;
use Capell\PrivacyCenter\Enums\PrivacyRequestType;
use Capell\PrivacyCenter\Enums\PrivacyReviewResolution;
use Capell\PrivacyCenter\Enums\RetentionAction;
use Capell\PrivacyCenter\Exceptions\PrivacyExportUnavailableException;
use Capell\PrivacyCenter\Filament\Resources\ConsentRecords\ConsentRecordResource;
use Capell\PrivacyCenter\Filament\Resources\PolicyAcceptances\PolicyAcceptanceResource;
use Capell\PrivacyCenter\Filament\Resources\PrivacyRequests\PrivacyRequestResource;
use Capell\PrivacyCenter\Filament\Resources\RetentionRules\RetentionRuleResource;
use Capell\PrivacyCenter\Models\ConsentRecord;
use Capell\PrivacyCenter\Models\PolicyAcceptance;
use Capell\PrivacyCenter\Models\PrivacyExportDelivery;
use Capell\PrivacyCenter\Models\PrivacyRequest;
use Capell\PrivacyCenter\Models\PrivacyReviewCandidate;
use Capell\PrivacyCenter\Models\RetentionRule;
use Capell\PrivacyCenter\Policies\PrivacyRequestPolicy;
use Capell\PrivacyCenter\Policies\RetentionRulePolicy;
use Capell\PrivacyCenter\Support\PrivacyCenterSiteScope;
use Capell\PrivacyCenter\Support\PrivacySubjectExporterRegistry;
use Capell\PrivacyCenter\Tests\Fixtures\PrivacyCenterTestSubject;
use Capell\PrivacyCenter\Tests\PrivacyCenterTestCase;
use Capell\Tests\Support\Filament\AdminSurfaceAssertions;
use Filament\Actions\Action;
use Filament\Tables\Filters\SelectFilter;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Auth\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;

uses(PrivacyCenterTestCase::class);

/**
 * @param  list<int>  $siteIds
 */
function privacyScopeStaff(array $siteIds, bool $global = false): User
{
    $user = new class extends User
    {
        /** @use HasFactory<Factory<static>> */
        use HasFactory;

        /** @var Collection<int, int> */
        public Collection $sites;

        public bool $global = false;

        public function checkPermissionTo(string $permission): bool
        {
            return true;
        }

        public function hasRole(string $role): bool
        {
            return $this->global && $role === 'super_admin';
        }

        /** @return Collection<int, int> */
        public function getAssignedSiteIds(): Collection
        {
            return $this->sites;
        }
    };
    $user->sites = collect($siteIds);
    $user->global = $global;
    $user->forceFill(['id' => $global ? 9001 : 9000 + count($siteIds)]);

    return $user;
}

function privacyFulfilledAccessRequest(int $siteId, string $name = 'Ada Example'): PrivacyRequest
{
    $subject = PrivacyCenterTestSubject::query()->create(['name' => $name]);
    ConsentRecord::query()->create([
        'site_id' => $siteId,
        'subject_type' => PrivacyCenterTestSubject::class,
        'subject_id' => $subject->getKey(),
        'category' => CookieCategory::Analytics,
        'decision' => ConsentDecision::Granted,
        'decided_at' => now(),
        'evidence' => ['note' => 'export-marker-' . $name],
    ]);
    $request = OpenPrivacyRequestAction::run(new PrivacyRequestData(
        type: PrivacyRequestType::Access,
        siteId: $siteId,
        email: 'ada@example.test',
    ), subject: $subject);
    MarkPrivacyRequestVerifiedAction::run($request);

    return MarkPrivacyRequestFulfilledAction::run($request);
}

beforeEach(function (): void {
    Storage::fake('local');
});

it('sends a fulfilled access request as an encrypted, expiring, limited and logged download', function (): void {
    config(['capell-privacy-center.exports.max_downloads' => 2]);
    $request = privacyFulfilledAccessRequest($this->createPrivacyCenterSite());

    $link = CreatePrivacyExportDeliveryAction::run($request);
    $delivery = $link->delivery;

    // The file at rest is encrypted, so a copy of the disk does not expose the person's data.
    expect(Storage::disk('local')->get($delivery->path))->not->toContain('export-marker');

    $first = $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.7'])->post($link->url);
    $first->assertOk()
        ->assertHeader('Content-Disposition', 'attachment; filename="privacy-export.json"')
        ->assertHeader('X-Content-Type-Options', 'nosniff');
    expect((string) $first->headers->get('Cache-Control'))->toContain('no-store')
        ->and($first->getContent())->toContain('export-marker-Ada Example')->toContain($request->reference);

    $this->post($link->url)->assertOk();
    // Used up: the third attempt is refused, and the page says so.
    $this->post($link->url)->assertStatus(410);
    $this->get($link->url)->assertStatus(410)->assertSee(__('capell-privacy-center::privacy.public.export_download.unavailable'));

    $delivery->refresh();
    expect($delivery->download_count)->toBe(2)
        ->and($delivery->first_downloaded_at)->not->toBeNull()
        ->and($delivery->last_download_ip_hash)->toHaveLength(64)
        ->and($delivery->last_download_ip_hash)->not->toContain('198.51.100.7');
});

it('refuses a forged, altered or expired download link', function (): void {
    $request = privacyFulfilledAccessRequest($this->createPrivacyCenterSite());
    $link = CreatePrivacyExportDeliveryAction::run($request);
    $token = $link->delivery->token;

    // Knowing the token is not enough without the signature.
    $this->get(route('capell-privacy-center.exports.download', ['token' => $token]))->assertForbidden();
    $this->get($link->url . 'x')->assertForbidden();
    $this->post(route('capell-privacy-center.exports.confirm', ['token' => $token]))->assertForbidden();
    $this->post($link->url . 'x')->assertForbidden();
    // A signature for another token does not carry over.
    $other = CreatePrivacyExportDeliveryAction::run(privacyFulfilledAccessRequest($this->createPrivacyCenterSite(), 'Grace'));
    $this->get(str_replace($other->delivery->token, $token, $other->url))->assertForbidden();

    // A link signed for longer than the delivery allows still stops at the delivery's expiry.
    $longLived = URL::temporarySignedRoute('capell-privacy-center.exports.download', now()->addYear(), ['token' => $token]);
    $this->travel(8)->days();
    $this->get($longLived)->assertStatus(410);
    $this->post($longLived)->assertStatus(410);
    expect($link->delivery->refresh()->download_count)->toBe(0);
});

it('answers gone for a correctly signed link whose token is not in the delivery log', function (): void {
    $unknown = URL::temporarySignedRoute('capell-privacy-center.exports.download', now()->addHour(), ['token' => '01jzzzzzzzzzzzzzzzzzzzzzzz']);

    $this->get($unknown)->assertStatus(410);
    $this->post($unknown)->assertStatus(410);
});

// Red before: every program that followed the link, such as a mail scanner, used up one of the few downloads.
it('uses up no download when the link is only opened', function (): void {
    $link = CreatePrivacyExportDeliveryAction::run(privacyFulfilledAccessRequest($this->createPrivacyCenterSite()));

    $page = $this->get($link->url)
        ->assertOk()
        ->assertSee(__('capell-privacy-center::privacy.public.export_download.confirm'))
        ->assertDontSee('export-marker');

    expect((string) $page->headers->get('Cache-Control'))->toContain('no-store')
        ->and($link->delivery->refresh()->download_count)->toBe(0)
        ->and($link->delivery->first_downloaded_at)->toBeNull();
});

it('withdraws earlier links when a new one is created and deletes their files', function (): void {
    $request = privacyFulfilledAccessRequest($this->createPrivacyCenterSite());
    $first = CreatePrivacyExportDeliveryAction::run($request);
    $second = CreatePrivacyExportDeliveryAction::run($request);

    $this->post($first->url)->assertStatus(410);
    $this->post($second->url)->assertOk();

    expect($first->delivery->refresh()->revoked_at)->not->toBeNull()
        ->and($first->delivery->purged_at)->not->toBeNull()
        ->and(Storage::disk('local')->exists($first->delivery->path))->toBeFalse()
        ->and(Storage::disk('local')->exists($second->delivery->path))->toBeTrue();
});

it('only delivers fulfilled access and export requests', function (): void {
    $siteId = $this->createPrivacyCenterSite();
    $subject = PrivacyCenterTestSubject::query()->create(['name' => 'Pending']);
    $open = OpenPrivacyRequestAction::run(new PrivacyRequestData(type: PrivacyRequestType::Access, siteId: $siteId), subject: $subject);
    $delete = OpenPrivacyRequestAction::run(new PrivacyRequestData(type: PrivacyRequestType::Delete, siteId: $siteId), subject: $subject);
    $delete->forceFill(['status' => PrivacyRequestStatus::Fulfilled])->save();

    expect(fn () => CreatePrivacyExportDeliveryAction::run($open))->toThrow(LogicException::class)
        ->and(fn () => CreatePrivacyExportDeliveryAction::run($delete))->toThrow(LogicException::class)
        ->and(PrivacyExportDelivery::query()->count())->toBe(0)
        ->and(Storage::disk('local')->allFiles())->toBe([]);
});

it("withdraws and deletes a person's downloads when they are erased", function (): void {
    $request = privacyFulfilledAccessRequest($this->createPrivacyCenterSite());
    $link = CreatePrivacyExportDeliveryAction::run($request);
    $subject = $request->subject;
    assert($subject instanceof PrivacyCenterTestSubject);

    AnonymizePrivacySubjectAction::run($subject);

    $this->post($link->url)->assertStatus(410);
    expect(Storage::disk('local')->exists($link->delivery->path))->toBeFalse()
        ->and($link->delivery->refresh()->purged_at)->not->toBeNull();
});

it('stores no export when the person is erased while it is being built', function (): void {
    $request = privacyFulfilledAccessRequest($this->createPrivacyCenterSite());
    resolve(PrivacySubjectExporterRegistry::class)->register('slow-package', static function (Model $subject): array {
        AnonymizePrivacySubjectAction::run($subject);

        return ['name' => 'export-marker'];
    });

    expect(fn () => CreatePrivacyExportDeliveryAction::run($request))->toThrow(PrivacyExportUnavailableException::class)
        ->and(PrivacyExportDelivery::query()->count())->toBe(0)
        ->and(Storage::disk('local')->allFiles())->toBe([]);
});

it('withdraws a download link created just before the erasure reaches the request', function (): void {
    $request = privacyFulfilledAccessRequest($this->createPrivacyCenterSite());
    $subject = $request->subject;
    assert($subject instanceof PrivacyCenterTestSubject);
    /** @var Collection<int, PrivacyExportDeliveryLinkData> $links */
    $links = new Collection;
    $creating = false;
    DB::listen(static function (QueryExecuted $query) use ($links, &$creating, $request): void {
        // The erasure's first change to the requests has run; the request still names the person.
        if (! $creating && str_starts_with($query->sql, 'update "privacy_requests" set "requester_email"')) {
            $creating = true;
            $links->push(CreatePrivacyExportDeliveryAction::run($request));
        }
    });
    AnonymizePrivacySubjectAction::run($subject);

    $this->post($links->sole()->url)->assertStatus(410);
    expect(Storage::disk('local')->allFiles())->toBe([]);
});

it('deletes the files of expired links on the scheduled purge and keeps the log', function (): void {
    $link = CreatePrivacyExportDeliveryAction::run(privacyFulfilledAccessRequest($this->createPrivacyCenterSite()));

    expect(PurgePrivacyExportDeliveriesAction::run())->toBe(0);

    $this->travel(8)->days();
    expect(Artisan::call('privacy:purge-export-deliveries'))->toBe(0);

    expect(Storage::disk('local')->exists($link->delivery->path))->toBeFalse()
        ->and(PrivacyExportDelivery::query()->whereKey($link->delivery->getKey())->exists())->toBeTrue();
});

// Red before: a delete the disk refused was still recorded as done, so the file was never looked at again.
it('tries again to delete an expired export file the disk would not delete', function (): void {
    $link = CreatePrivacyExportDeliveryAction::run(privacyFulfilledAccessRequest($this->createPrivacyCenterSite()));
    $this->travel(8)->days();

    $working = Storage::disk('local');
    $failing = Mockery::mock(Filesystem::class);
    $failing->shouldReceive('delete')->andReturnFalse();
    Storage::set('local', $failing);
    PurgePrivacyExportDeliveriesAction::run();

    expect($link->delivery->refresh()->purged_at)->toBeNull();

    Storage::set('local', $working);
    PurgePrivacyExportDeliveriesAction::run();

    expect($link->delivery->refresh()->purged_at)->not->toBeNull()
        ->and($working->exists($link->delivery->path))->toBeFalse();
});

// Red before: staff were given a link although no file had been saved.
it('gives no download link when the disk cannot save the file', function (): void {
    $request = privacyFulfilledAccessRequest($this->createPrivacyCenterSite());
    $failing = Mockery::mock(Filesystem::class);
    $failing->shouldReceive('put')->andReturnFalse();
    $failing->shouldReceive('delete')->andReturnTrue();
    Storage::set('local', $failing);

    expect(fn () => CreatePrivacyExportDeliveryAction::run($request))->toThrow(PrivacyExportUnavailableException::class)
        ->and(PrivacyExportDelivery::query()->count())->toBe(0);
});

it('gives every request a unique ULID reference', function (): void {
    $siteId = $this->createPrivacyCenterSite();
    $this->freezeTime();

    $references = collect(range(1, 5))->map(static fn (): string => OpenPrivacyRequestAction::run(new PrivacyRequestData(
        type: PrivacyRequestType::Access,
        siteId: $siteId,
    ))->reference);

    expect($references->unique())->toHaveCount(5);
    $references->each(static function (string $reference): void {
        expect($reference)->toMatch('/^PR-[0-9A-HJKMNP-TV-Z]{26}$/');
    });
});

it('keeps held, retained and still-needed records when a retention rule deletes', function (): void {
    $siteId = $this->createPrivacyCenterSite();
    $old = now()->subYears(3);
    $plain = ConsentRecord::query()->create(['site_id' => $siteId, 'category' => CookieCategory::Analytics, 'decision' => ConsentDecision::Denied, 'decided_at' => $old]);
    $retained = ConsentRecord::query()->create(['site_id' => $siteId, 'category' => CookieCategory::Marketing, 'decision' => ConsentDecision::Denied, 'decided_at' => $old]);
    (new PrivacyReviewCandidate)->forceFill([
        'site_id' => $siteId,
        'subject_type' => 'someone',
        'subject_id' => 1,
        'contributor' => 'legal',
        'candidate_type' => $retained->getMorphClass(),
        'candidate_id' => $retained->getKey(),
        'reason' => 'Litigation hold',
        'detected_at' => now(),
        'last_seen_at' => now(),
        'resolution' => PrivacyReviewResolution::Retain,
        'resolved_at' => now(),
    ])->save();
    $subject = PrivacyCenterTestSubject::query()->create(['name' => 'Open request']);
    $needed = ConsentRecord::query()->create([
        'site_id' => $siteId, 'category' => CookieCategory::Functional, 'decision' => ConsentDecision::Granted, 'decided_at' => $old,
        'subject_type' => PrivacyCenterTestSubject::class, 'subject_id' => $subject->getKey(),
    ]);
    OpenPrivacyRequestAction::run(new PrivacyRequestData(type: PrivacyRequestType::Access, siteId: $siteId), subject: $subject);

    $deleting = [];
    ConsentRecord::deleting(static function (ConsentRecord $record) use (&$deleting): void {
        $deleting[] = $record->getKey();
    });
    $rule = RetentionRule::query()->create([
        'site_id' => $siteId, 'data_domain' => 'consent', 'record_type' => ConsentRecord::class,
        'retention_days' => 365, 'action' => RetentionAction::Delete, 'is_active' => true,
    ]);

    $dryRun = ApplyRetentionRuleAction::run($rule, dryRun: true);
    $result = ApplyRetentionRuleAction::run($rule);

    expect($dryRun->matchedRecords)->toBe(1)
        ->and($dryRun->heldRecords)->toBe(2)
        ->and($result->affectedRecords)->toBe(1)
        ->and($deleting)->toBe([$plain->getKey()])
        ->and(ConsentRecord::query()->whereKey([$retained->getKey(), $needed->getKey()])->count())->toBe(2)
        ->and(ConsentRecord::query()->whereKey($plain->getKey())->exists())->toBeFalse();
});

it('never deletes a privacy request that is still being handled and lets a listener keep a record', function (): void {
    $siteId = $this->createPrivacyCenterSite();
    $open = OpenPrivacyRequestAction::run(new PrivacyRequestData(type: PrivacyRequestType::Access, siteId: $siteId, submittedAt: now()->subYears(3)));
    $closed = OpenPrivacyRequestAction::run(new PrivacyRequestData(type: PrivacyRequestType::Access, siteId: $siteId, submittedAt: now()->subYears(3)));
    $closed->forceFill(['status' => PrivacyRequestStatus::Rejected])->save();
    $protected = OpenPrivacyRequestAction::run(new PrivacyRequestData(type: PrivacyRequestType::Access, siteId: $siteId, submittedAt: now()->subYears(3)));
    $protected->forceFill(['status' => PrivacyRequestStatus::Fulfilled])->save();
    PrivacyRequest::deleting(static fn (PrivacyRequest $request): bool => $request->getKey() !== $protected->getKey());

    $rule = RetentionRule::query()->create([
        'site_id' => $siteId, 'data_domain' => 'requests', 'record_type' => PrivacyRequest::class,
        'retention_days' => 365, 'action' => RetentionAction::Delete, 'is_active' => true,
    ]);

    $result = ApplyRetentionRuleAction::run($rule);

    expect($result->affectedRecords)->toBe(1)
        ->and(PrivacyRequest::query()->whereKey($open->getKey())->exists())->toBeTrue()
        ->and(PrivacyRequest::query()->whereKey($protected->getKey())->exists())->toBeTrue()
        ->and(PrivacyRequest::query()->whereKey($closed->getKey())->exists())->toBeFalse();
});

it("shows site staff only their own sites' privacy records and figures", function (): void {
    $mine = $this->createPrivacyCenterSite();
    $theirs = $this->createPrivacyCenterSite();
    foreach ([$mine, $theirs, null] as $siteId) {
        OpenPrivacyRequestAction::run(new PrivacyRequestData(type: PrivacyRequestType::Access, siteId: $siteId));
        ConsentRecord::query()->create(['site_id' => $siteId, 'category' => CookieCategory::Analytics, 'decision' => ConsentDecision::Granted, 'decided_at' => now()]);
        RetentionRule::query()->create(['site_id' => $siteId, 'data_domain' => 'd', 'record_type' => ConsentRecord::class, 'retention_days' => 30, 'action' => RetentionAction::Review, 'is_active' => true]);
    }

    $this->actingAs(privacyScopeStaff([$mine]));

    expect(PrivacyRequestResource::getEloquentQuery()->pluck('site_id')->all())->toBe([$mine])
        ->and(ConsentRecordResource::getEloquentQuery()->pluck('site_id')->all())->toBe([$mine])
        // Shared rules are visible to site staff; another site's rules are not.
        ->and(RetentionRuleResource::getEloquentQuery()->pluck('site_id')->sort()->values()->all())->toBe([null, $mine])
        ->and(BuildPrivacyCenterOverviewStatsAction::run())->toBe([
            'consent_records' => 1,
            'granted_consents' => 1,
            'open_privacy_requests' => 1,
            'active_retention_rules' => 2,
        ])
        ->and(array_keys(PrivacyCenterSiteScope::siteOptions()))->toBe([$mine]);

    // The cached figures for one site are never served to another.
    $this->actingAs(privacyScopeStaff([$mine, $theirs]));
    expect(BuildPrivacyCenterOverviewStatsAction::run()['open_privacy_requests'])->toBe(2);

    $this->actingAs(privacyScopeStaff([], global: true));
    expect(BuildPrivacyCenterOverviewStatsAction::run()['open_privacy_requests'])->toBe(3)
        ->and(PrivacyRequestResource::getEloquentQuery()->count())->toBe(3);

    auth()->logout();
    expect(PrivacyRequestResource::getEloquentQuery()->count())->toBe(0);
});

it('lets only global staff change records that apply to every site', function (): void {
    // Permission names come from the Shield configuration, which a bare test application does not carry.
    app()->register(FilamentShieldServiceProvider::class);
    Config::set('filament-shield.permissions.separator', ':');
    Config::set('filament-shield.permissions.case', 'pascal');

    $siteStaff = privacyScopeStaff([10]);
    $global = privacyScopeStaff([], global: true);
    $sharedRule = new RetentionRule(['site_id' => null]);
    $sharedRequest = new PrivacyRequest(['site_id' => null]);

    expect((new RetentionRulePolicy)->view($siteStaff, $sharedRule))->toBeTrue()
        ->and((new RetentionRulePolicy)->update($siteStaff, $sharedRule))->toBeFalse()
        ->and((new RetentionRulePolicy)->delete($siteStaff, $sharedRule))->toBeFalse()
        ->and((new RetentionRulePolicy)->update($global, $sharedRule))->toBeTrue()
        // Personal records without a site are not shared with site staff.
        ->and((new PrivacyRequestPolicy)->view($siteStaff, $sharedRequest))->toBeFalse()
        ->and((new PrivacyRequestPolicy)->view($global, $sharedRequest))->toBeTrue()
        ->and((new RetentionRulePolicy)->update($siteStaff, new RetentionRule(['site_id' => 10])))->toBeTrue();
});

it('tells staff in plain translated words why a download link was not created', function (): void {
    $siteId = $this->createPrivacyCenterSite();
    $subject = PrivacyCenterTestSubject::query()->create(['name' => 'Not yet']);
    $open = OpenPrivacyRequestAction::run(new PrivacyRequestData(type: PrivacyRequestType::Access, siteId: $siteId), subject: $subject);
    app()->setLocale('de');

    $thrown = null;

    try {
        CreatePrivacyExportDeliveryAction::run($open);
    } catch (PrivacyExportUnavailableException $privacyExportUnavailableException) {
        $thrown = $privacyExportUnavailableException;
    }

    // The staff-facing action shows this message as it stands, so it must be the translated sentence.
    expect($thrown)->toBeInstanceOf(PrivacyExportUnavailableException::class)
        ->and($thrown?->getMessage())->toBe(__('capell-privacy-center::privacy.admin.messages.export_unavailable.not_fulfilled'))
        ->and($thrown?->getMessage())->toContain('Markieren Sie die Anfrage')
        ->and(fn (): mixed => PrivacyRequestResource::createExportLinkAction()->record($open)->call())->not->toThrow(Throwable::class);
});

it('writes no export file and keeps the earlier link when the new delivery cannot be saved', function (): void {
    $request = privacyFulfilledAccessRequest($this->createPrivacyCenterSite());
    $first = CreatePrivacyExportDeliveryAction::run($request);
    PrivacyExportDelivery::creating(static function (): never {
        throw new RuntimeException('Database unavailable');
    });

    expect(fn () => CreatePrivacyExportDeliveryAction::run($request))->toThrow(RuntimeException::class, 'Database unavailable')
        ->and(Storage::disk('local')->allFiles())->toBe([$first->delivery->path])
        ->and($first->delivery->refresh()->revoked_at)->toBeNull();
});

it('does not hand out a link for a request that stopped being fulfilled while the export was built', function (): void {
    $request = privacyFulfilledAccessRequest($this->createPrivacyCenterSite());
    // Reading the person's consent records is part of building the export; a colleague rejects the request meanwhile.
    ConsentRecord::retrieved(static function () use ($request): void {
        PrivacyRequest::query()->whereKey($request->id)->update(['status' => PrivacyRequestStatus::Rejected->value]);
    });

    expect(fn () => CreatePrivacyExportDeliveryAction::run($request))->toThrow(PrivacyExportUnavailableException::class)
        ->and(PrivacyExportDelivery::query()->count())->toBe(0)
        ->and(Storage::disk('local')->allFiles())->toBe([]);
});

it('warns before a retention run that it permanently changes records, per action', function (string $action, string $needle): void {
    $siteId = $this->createPrivacyCenterSite();
    $rule = RetentionRule::query()->create([
        'site_id' => $siteId, 'data_domain' => 'consent', 'record_type' => ConsentRecord::class,
        'retention_days' => 30, 'action' => RetentionAction::from($action), 'is_active' => true,
    ]);
    $table = RetentionRuleResource::table(AdminSurfaceAssertions::table());
    $run = null;
    foreach ($table->getRecordActions() as $candidate) {
        if ($candidate instanceof Action && $candidate->getName() === 'run_retention') {
            $run = $candidate;
        }
    }

    throw_unless($run instanceof Action, RuntimeException::class, 'The run_retention action is missing.');
    $description = $run->record($rule)->getModalDescription();

    expect(is_string($description) ? $description : '')->toContain($needle);
})->with([
    'delete' => ['delete', 'cannot be undone'],
    'anonymize' => ['anonymize', 'cannot be undone'],
    'review' => ['review', 'changes no personal data'],
]);

it('names the site of a row only for staff who see more than one', function (): void {
    $first = $this->createPrivacyCenterSite();
    $second = $this->createPrivacyCenterSite();

    foreach ([[[$first], false], [[$first, $second], true]] as [$siteIds, $shown]) {
        $this->actingAs(privacyScopeStaff($siteIds));
        expect(PrivacyCenterSiteScope::actorSeesSeveralSites())->toBe($shown);
    }

    expect(PrivacyRequest::query()->make(['site_id' => $second])->site?->getKey())->toBe($second);
});

// Red before: the choices of the filters came from the records of every site.
it('offers in a filter only what the staff member may see', function (string $resource, string $model, string $column, array $values): void {
    $own = $this->createPrivacyCenterSite();
    $foreign = $this->createPrivacyCenterSite();
    $model::query()->create([...$values, 'site_id' => $own, $column => 'own-value']);
    $model::query()->create([...$values, 'site_id' => $foreign, $column => 'foreign-value']);
    $this->actingAs(privacyScopeStaff([$own]));

    $filter = $resource::table(AdminSurfaceAssertions::table())->getFilter($column);

    expect($filter instanceof SelectFilter ? array_keys($filter->getOptions()) : null)->toBe(['own-value']);
})->with([
    'consent records' => [ConsentRecordResource::class, ConsentRecord::class, 'jurisdiction', [
        'category' => CookieCategory::Analytics, 'decision' => ConsentDecision::Denied, 'decided_at' => '2026-01-01 00:00:00',
    ]],
    'policy acceptances' => [PolicyAcceptanceResource::class, PolicyAcceptance::class, 'context', [
        'policy_type' => PolicyType::DataProcessing, 'policy_key' => 'terms', 'policy_version' => '1', 'accepted_at' => '2026-01-01 00:00:00',
    ]],
]);
