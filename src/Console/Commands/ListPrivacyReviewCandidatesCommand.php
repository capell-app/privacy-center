<?php

declare(strict_types=1);

namespace Capell\PrivacyCenter\Console\Commands;

use Capell\PrivacyCenter\Models\PrivacyRequest;
use Capell\PrivacyCenter\Models\PrivacyReviewCandidate;
use Capell\PrivacyCenter\Models\PrivacyReviewDelivery;
use Capell\PrivacyCenter\Support\PrivacySubjectEraserRegistry;
use Illuminate\Console\Command;

final class ListPrivacyReviewCandidatesCommand extends Command
{
    protected $signature = 'privacy:review-candidates {--request=} {--subject-type=} {--subject-id=} {--unresolved} {--all}';

    protected $description = 'List stored privacy review candidate identifiers and resolutions.';

    public function handle(): int
    {
        $type = $this->option('subject-type');
        $id = $this->option('subject-id');
        $requestId = $this->option('request');
        if ($requestId !== null) {
            $request = (is_string($requestId) || is_int($requestId)) && ctype_digit((string) $requestId) ? PrivacyRequest::query()->find($requestId) : null;
            if ($request === null || $request->subject_type === null || $request->subject_id === null
                || $type !== null || $id !== null) {
                $this->error(__('capell-privacy-center::privacy.commands.review.invalid_scope'));

                return self::FAILURE;
            }
            $type = $request->subject_type;
            $id = $request->subject_id;
        }
        if (($type === null) !== ($id === null) || ($this->option('all') === true && $this->option('unresolved') === true)) {
            $this->error(__('capell-privacy-center::privacy.commands.review.invalid_scope'));

            return self::FAILURE;
        }

        $query = PrivacyReviewCandidate::query()->orderBy('id');
        if ($type !== null) {
            $query->where('subject_type', $type)->where('subject_id', $id);
        }
        $registry = app(PrivacySubjectEraserRegistry::class);
        $candidates = $query->with('deliveries')->get();
        if ($this->option('unresolved') === true) {
            $candidates = $candidates->filter(fn (PrivacyReviewCandidate $candidate): bool => $registry->blockedOperations($candidate) !== []);
        }
        $this->table([
            __('capell-privacy-center::privacy.commands.review.id'),
            __('capell-privacy-center::privacy.commands.review.contributor'),
            __('capell-privacy-center::privacy.commands.review.reason'),
            __('capell-privacy-center::privacy.commands.review.candidate_type'),
            __('capell-privacy-center::privacy.commands.review.candidate_id'),
            __('capell-privacy-center::privacy.commands.review.resolution'),
            __('capell-privacy-center::privacy.commands.review.blocked_operations'),
            __('capell-privacy-center::privacy.commands.review.deliveries'),
        ], $candidates->map(static fn (PrivacyReviewCandidate $candidate): array => [
            $candidate->id, $candidate->contributor, $candidate->reason,
            $candidate->candidate_type, $candidate->candidate_id, $candidate->resolution?->value,
            implode(', ', $registry->blockedOperations($candidate)),
            $candidate->deliveries->map(static fn (PrivacyReviewDelivery $delivery): string => '#' . $delivery->id . ' request:' . $delivery->privacy_request_id . ' ' . $delivery->delivered_at->toIso8601String())->implode(', '),
        ])->all());

        return self::SUCCESS;
    }
}
