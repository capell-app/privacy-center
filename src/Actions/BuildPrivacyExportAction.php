<?php

declare(strict_types=1);

namespace Capell\PrivacyCenter\Actions;

use Capell\PrivacyCenter\Data\PrivacyExportData;
use Capell\PrivacyCenter\Models\ConsentRecord;
use Capell\PrivacyCenter\Models\PolicyAcceptance;
use Capell\PrivacyCenter\Models\PrivacyRequest;
use Capell\PrivacyCenter\Support\PrivacyIdentifier;
use Capell\PrivacyCenter\Support\PrivacySubjectEraserRegistry;
use Capell\PrivacyCenter\Support\PrivacySubjectExporterRegistry;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;

/**
 * @method static PrivacyExportData run(Model $subject, string $operation = 'export', ?int $requestId = null)
 */
final class BuildPrivacyExportAction
{
    use AsFake;
    use AsObject;

    public function __construct(
        private readonly PrivacySubjectExporterRegistry $exporters,
    ) {}

    public function handle(Model $subject, string $operation = 'export', ?int $requestId = null): PrivacyExportData
    {
        $subjectType = PrivacyIdentifier::morphType($subject) ?? $subject::class;
        $subjectId = $subject->getKey();

        $unresolved = app(PrivacySubjectEraserRegistry::class)->unresolvedCandidates($subject, $operation, $requestId);
        $packageData = $this->exporters->export($subject);
        foreach ($unresolved as $candidate) {
            $packageData[$candidate->contributor] = array_replace($packageData[$candidate->contributor] ?? [], [
                'status' => 'incomplete',
                'requires_manual_review' => true,
            ]);
        }

        return new PrivacyExportData(
            subjectType: $subjectType,
            subjectId: $subjectId,
            consentRecords: $this->exportRows(ConsentRecord::query()
                ->where('subject_type', $subjectType)
                ->where('subject_id', $subjectId)
                ->oldest('decided_at')
                ->get()
                ->map(static fn (ConsentRecord $record): array => Arr::except($record->toArray(), [
                    'id',
                    'subject_type',
                    'subject_id',
                    'source_type',
                    'source_id',
                    'ip_hash',
                    'user_agent_hash',
                ]))
                ->all()),
            policyAcceptances: $this->exportRows(PolicyAcceptance::query()
                ->where('subject_type', $subjectType)
                ->where('subject_id', $subjectId)
                ->oldest('accepted_at')
                ->get()
                ->map(static fn (PolicyAcceptance $acceptance): array => Arr::except($acceptance->toArray(), [
                    'id',
                    'subject_type',
                    'subject_id',
                    'ip_hash',
                    'user_agent_hash',
                ]))
                ->all()),
            privacyRequests: $this->exportRows(PrivacyRequest::query()
                ->where('subject_type', $subjectType)
                ->where('subject_id', $subjectId)
                ->oldest('submitted_at')
                ->get()
                ->map(static fn (PrivacyRequest $privacyRequest): array => Arr::except($privacyRequest->toArray(), [
                    'id',
                    'requester_type',
                    'requester_id',
                    'subject_type',
                    'subject_id',
                    'email_hash',
                ]) + [
                    // The person's own address, decrypted: it is their data, so it belongs in their copy.
                    'requester_email' => $privacyRequest->requester_email,
                ])
                ->all()),
            packageData: $packageData,
        );
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     * @return array<int, array<string, mixed>>
     */
    private function exportRows(array $rows): array
    {
        return array_values($rows);
    }
}
