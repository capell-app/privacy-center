<?php

declare(strict_types=1);

use Capell\Core\Contracts\Privacy\PrivacyReviewResolutions;
use Capell\Core\Contracts\Privacy\PrivacySubjectEraser;
use Capell\Core\Data\Privacy\PrivacyErasureReceiptData;
use Capell\Core\Data\Privacy\PrivacyReviewCandidateData as CorePrivacyReviewCandidateData;
use Capell\Core\Data\Privacy\PrivacySubject;
use Capell\Core\Enums\PrivacyErasureMode;
use Capell\Core\Support\Privacy\PrivacySubjectRegistry;
use Capell\PrivacyCenter\Actions\BuildPrivacyExportAction;
use Capell\PrivacyCenter\Actions\MarkPrivacyRequestFulfilledAction;
use Capell\PrivacyCenter\Actions\MarkPrivacyRequestVerifiedAction;
use Capell\PrivacyCenter\Actions\OpenPrivacyRequestAction;
use Capell\PrivacyCenter\Actions\ResolvePrivacyReviewCandidateAction;
use Capell\PrivacyCenter\Data\PrivacyRequestData;
use Capell\PrivacyCenter\Enums\PrivacyRequestStatus;
use Capell\PrivacyCenter\Enums\PrivacyRequestType;
use Capell\PrivacyCenter\Enums\PrivacyReviewResolution;
use Capell\PrivacyCenter\Exceptions\PrivacyManualReviewRequiredException;
use Capell\PrivacyCenter\Models\PrivacyRequest;
use Capell\PrivacyCenter\Models\PrivacyReviewCandidate;
use Capell\PrivacyCenter\Support\PrivacySubjectEraserRegistry;
use Capell\PrivacyCenter\Support\PrivacySubjectExporterRegistry;
use Capell\PrivacyCenter\Tests\Fixtures\CorePrivacyTestContributor;
use Capell\PrivacyCenter\Tests\Fixtures\PlainCorePrivacyTestContributor;
use Capell\PrivacyCenter\Tests\Fixtures\PrivacyCenterTestSubject;
use Capell\PrivacyCenter\Tests\PrivacyCenterTestCase;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Auth\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;

require_once dirname(__DIR__) . '/autoload.php';

uses(PrivacyCenterTestCase::class);

beforeEach(function (): void {
    CorePrivacyTestContributor::reset();
    PlainCorePrivacyTestContributor::reset();
    $contributor = new CorePrivacyTestContributor;
    resolve(PrivacySubjectRegistry::class)->registerExporter($contributor)->registerEraser($contributor);

    $this->operator = new User;
    $this->operator->forceFill(['id' => 91]);
    $this->operator->exists = true;
    $this->actingAs($this->operator);
    Gate::before(static fn (): bool => true);
    $this->subject = PrivacyCenterTestSubject::query()->create(['name' => 'Core registry subject']);
});

function coreRegistryRequest(PrivacyCenterTestSubject $subject, PrivacyRequestType $type = PrivacyRequestType::Delete): PrivacyRequest
{
    $request = OpenPrivacyRequestAction::run(new PrivacyRequestData(type: $type), subject: $subject);
    MarkPrivacyRequestVerifiedAction::run($request);

    return $request;
}

it('exports a package registered only with Core beside packages registered with Privacy Center', function (): void {
    resolve(PrivacySubjectExporterRegistry::class)->register('legacy-notes', static fn (Model $subject): array => ['legacy' => true]);

    $export = BuildPrivacyExportAction::run($this->subject);

    expect($export->packageData)->toMatchArray([
        CorePrivacyTestContributor::KEY => ['notes' => ['Prefers email']],
        'legacy-notes' => ['legacy' => true],
    ])->and(resolve(PrivacySubjectExporterRegistry::class)->registeredKeys())->toBe(['legacy-notes', CorePrivacyTestContributor::KEY]);
});

it('exports and erases a package through Core only when it is registered both ways', function (): void {
    $legacyErasures = 0;
    resolve(PrivacySubjectExporterRegistry::class)->register(CorePrivacyTestContributor::KEY, static fn (Model $subject): array => ['legacy' => true]);
    resolve(PrivacySubjectEraserRegistry::class)->register(CorePrivacyTestContributor::KEY, static function (Model $subject) use (&$legacyErasures): int {
        $legacyErasures++;

        return 5;
    });

    expect(BuildPrivacyExportAction::run($this->subject)->packageData[CorePrivacyTestContributor::KEY])->toBe(['notes' => ['Prefers email']]);

    $fulfilled = MarkPrivacyRequestFulfilledAction::run(coreRegistryRequest($this->subject));

    expect($fulfilled->status)->toBe(PrivacyRequestStatus::Fulfilled)
        ->and(CorePrivacyTestContributor::$erasures)->toBe(1)
        ->and($legacyErasures)->toBe(0);
});

it('erases a package registered only with Core when an erasure request is fulfilled', function (): void {
    $fulfilled = MarkPrivacyRequestFulfilledAction::run(coreRegistryRequest($this->subject));

    expect($fulfilled->status)->toBe(PrivacyRequestStatus::Fulfilled)
        ->and($fulfilled->workflow_payload['erasure_completed'] ?? null)->toBeTrue()
        ->and(CorePrivacyTestContributor::$erasures)->toBe(1)
        ->and(resolve(PrivacySubjectEraserRegistry::class)->registeredKeys())->toContain(CorePrivacyTestContributor::KEY);
});

it('does not report an erasure fulfilled when a Core eraser fails', function (): void {
    CorePrivacyTestContributor::$fails = true;
    $request = coreRegistryRequest($this->subject);

    expect(fn (): PrivacyRequest => MarkPrivacyRequestFulfilledAction::run($request))
        ->toThrow(RuntimeException::class, 'Privacy erasure did not finish for: core-notes.');

    expect($request->refresh()->status)->not->toBe(PrivacyRequestStatus::Fulfilled)
        ->and($request->fulfilled_at)->toBeNull();
});

it('holds a request for review on a Core eraser candidate and passes the reviewer outcome back to it', function (): void {
    CorePrivacyTestContributor::$reviewCandidates = [
        new CorePrivacyReviewCandidateData(CorePrivacyTestContributor::KEY, 'note', 14, CorePrivacyReviewCandidateData::REASON_FOREIGN_DESCENDANT),
    ];
    $request = coreRegistryRequest($this->subject);

    $held = MarkPrivacyRequestFulfilledAction::run($request);
    $candidate = PrivacyReviewCandidate::query()->sole();

    expect($held->status)->toBe(PrivacyRequestStatus::Processing)
        ->and($held->workflow_payload['review_contributor'] ?? null)->toBe(CorePrivacyTestContributor::KEY)
        ->and(CorePrivacyTestContributor::$erasures)->toBe(0)
        ->and([$candidate->contributor, $candidate->candidate_type, $candidate->candidate_id, $candidate->reason])
        ->toBe([CorePrivacyTestContributor::KEY, 'note', 14, 'foreign_descendant'])
        ->and(resolve(PrivacySubjectEraserRegistry::class)->honoursRetainedScopes(CorePrivacyTestContributor::KEY))->toBeTrue();

    ResolvePrivacyReviewCandidateAction::run($candidate, PrivacyReviewResolution::Retain, $this->operator, 'ticket-4412');

    expect(MarkPrivacyRequestFulfilledAction::run($request)->status)->toBe(PrivacyRequestStatus::Fulfilled)
        ->and(CorePrivacyTestContributor::$erasures)->toBe(1)
        ->and(CorePrivacyTestContributor::$resolutionsSeen)->toBe([14 => PrivacyReviewResolution::Retain->value]);
});

it('holds an erasure while a Core eraser reports a copy held by another system', function (): void {
    CorePrivacyTestContributor::$externalCopies = [
        new CorePrivacyReviewCandidateData(CorePrivacyTestContributor::KEY, 'mailing_contact', 3, CorePrivacyReviewCandidateData::REASON_EXTERNAL_COPY),
    ];
    $request = coreRegistryRequest($this->subject);

    $held = MarkPrivacyRequestFulfilledAction::run($request);
    $candidate = PrivacyReviewCandidate::query()->sole();

    expect($held->status)->toBe(PrivacyRequestStatus::Processing)
        ->and(CorePrivacyTestContributor::$erasures)->toBe(0)
        ->and($candidate->reason)->toBe('external_copy');

    ResolvePrivacyReviewCandidateAction::run($candidate, PrivacyReviewResolution::Erased, $this->operator, 'deleted-at-provider');

    expect(MarkPrivacyRequestFulfilledAction::run($request)->status)->toBe(PrivacyRequestStatus::Fulfilled)
        ->and(CorePrivacyTestContributor::$erasures)->toBe(1);
});

it('reports no resolutions for an email-only subject', function (): void {
    expect(resolve(PrivacyReviewResolutions::class)
        ->for(PrivacySubject::forEmail('jane@example.test'), CorePrivacyTestContributor::KEY, 'note'))->toBe([]);
});

it('exports the contents of a Core section file without exposing where they are stored', function (): void {
    Storage::fake('private-uploads');
    Storage::disk('private-uploads')->put('people/41/passport scan.pdf', 'PDF-BYTES');
    PlainCorePrivacyTestContributor::$data = ['files' => ['uploaded 2 files'], 'consented' => true];
    PlainCorePrivacyTestContributor::$files = ['private-uploads:people/41/passport scan.pdf', 'private-uploads:people/41/deleted.pdf'];
    resolve(PrivacySubjectRegistry::class)->registerExporter(new PlainCorePrivacyTestContributor);

    $section = BuildPrivacyExportAction::run($this->subject)->packageData[PlainCorePrivacyTestContributor::KEY];

    expect($section)->toBe([
        'data' => ['files' => ['uploaded 2 files'], 'consented' => true],
        'files' => [
            ['name' => 'passport scan.pdf', 'mime_type' => 'application/pdf', 'content_base64' => base64_encode('PDF-BYTES')],
            ['name' => 'deleted.pdf', 'unavailable' => true],
        ],
    ])
        ->and(json_encode($section, JSON_THROW_ON_ERROR))->not->toContain('private-uploads')->not->toContain('people/41');
});

it('names a file on an unknown disk as unavailable instead of failing the export', function (): void {
    PlainCorePrivacyTestContributor::$files = ['no-such-disk:people/41/cv.pdf'];
    resolve(PrivacySubjectRegistry::class)->registerExporter(new PlainCorePrivacyTestContributor);

    expect(BuildPrivacyExportAction::run($this->subject)->packageData[PlainCorePrivacyTestContributor::KEY]['files'])
        ->toBe([['name' => 'cv.pdf', 'unavailable' => true]]);
});

it('keeps a legacy review hold for a package whose Core eraser does not report review candidates', function (): void {
    resolve(PrivacySubjectRegistry::class)->registerEraser(new PlainCorePrivacyTestContributor);
    resolve(PrivacySubjectEraserRegistry::class)->register(
        PlainCorePrivacyTestContributor::KEY,
        static fn (Model $subject): int => 0,
        static fn (Model $subject): bool => true,
        honoursRetainedScopes: true,
    );
    $request = coreRegistryRequest($this->subject);

    $held = MarkPrivacyRequestFulfilledAction::run($request);

    expect($held->status)->toBe(PrivacyRequestStatus::Processing)
        ->and($held->workflow_payload['review_contributor'] ?? null)->toBe(PlainCorePrivacyTestContributor::KEY)
        ->and(PlainCorePrivacyTestContributor::$erasures)->toBe(0)
        ->and(resolve(PrivacySubjectEraserRegistry::class)->honoursRetainedScopes(PlainCorePrivacyTestContributor::KEY))->toBeTrue();
});

it('parks a request for review when a Core eraser refuses records still awaiting a reviewer, even beside a genuine failure', function (): void {
    resolve(PrivacySubjectRegistry::class)
        ->registerEraser(new class implements PrivacySubjectEraser
        {
            public function contributor(): string
            {
                return 'held-records';
            }

            public function supports(PrivacySubject $subject): bool
            {
                return true;
            }

            public function erase(PrivacySubject $subject, PrivacyErasureMode $mode): PrivacyErasureReceiptData
            {
                throw new PrivacyManualReviewRequiredException('held-records');
            }

            public function retainsSuppressionMarker(): bool
            {
                return false;
            }
        })
        ->registerEraser(new class implements PrivacySubjectEraser
        {
            public function contributor(): string
            {
                return 'broken-records';
            }

            public function supports(PrivacySubject $subject): bool
            {
                return true;
            }

            public function erase(PrivacySubject $subject, PrivacyErasureMode $mode): PrivacyErasureReceiptData
            {
                throw new RuntimeException('Storage unavailable.');
            }

            public function retainsSuppressionMarker(): bool
            {
                return false;
            }
        });

    $held = MarkPrivacyRequestFulfilledAction::run(coreRegistryRequest($this->subject));

    expect($held->status)->toBe(PrivacyRequestStatus::Processing)
        ->and($held->workflow_payload)->toMatchArray(['requires_manual_review' => true, 'review_contributor' => 'held-records'])
        ->and(json_encode($held->workflow_payload, JSON_THROW_ON_ERROR))->not->toContain('did not finish');
});

it('fulfils an erasure and records on the request which records a package kept under legal hold', function (): void {
    resolve(PrivacySubjectRegistry::class)->registerEraser(new class implements PrivacySubjectEraser
    {
        public function contributor(): string
        {
            return 'held-submissions';
        }

        public function supports(PrivacySubject $subject): bool
        {
            return true;
        }

        public function erase(PrivacySubject $subject, PrivacyErasureMode $mode): PrivacyErasureReceiptData
        {
            return new PrivacyErasureReceiptData('held-submissions', PrivacyErasureMode::Delete, 1, retainedRecords: [PrivacyErasureReceiptData::RETAINED_LEGAL_HOLD => [12, 15]]);
        }

        public function retainsSuppressionMarker(): bool
        {
            return false;
        }
    });

    $fulfilled = MarkPrivacyRequestFulfilledAction::run(coreRegistryRequest($this->subject));

    expect($fulfilled->status)->toBe(PrivacyRequestStatus::Fulfilled)
        ->and($fulfilled->refresh()->metadata)->toMatchArray(['retained.held-submissions.legal_hold' => '12, 15']);
});
