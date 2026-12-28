<?php

declare(strict_types=1);

namespace Capell\PrivacyCenter\Console\Commands;

use Capell\PrivacyCenter\Actions\RecordPrivacyReviewDeliveryAction;
use Capell\PrivacyCenter\Actions\ResolvePrivacyReviewCandidateAction;
use Capell\PrivacyCenter\Enums\PrivacyReviewResolution;
use Capell\PrivacyCenter\Models\PrivacyRequest;
use Capell\PrivacyCenter\Models\PrivacyReviewCandidate;
use Capell\PrivacyCenter\Support\PrivacySubjectEraserRegistry;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;
use LogicException;

final class ResolvePrivacyReviewCandidateCommand extends Command
{
    protected $signature = 'privacy:review-resolve {candidate} {--resolution=} {--request=} {--note=} {--operator=} {--confirm}';

    protected $description = 'Resolve a stored privacy review candidate; dry run unless confirmed.';

    public function handle(): int
    {
        $id = $this->argument('candidate');
        $candidate = (is_string($id) || is_int($id)) && ctype_digit((string) $id) ? PrivacyReviewCandidate::query()->find($id) : null;
        $value = $this->option('resolution');
        $resolution = is_string($value) ? PrivacyReviewResolution::tryFrom($value) : null;
        $delivery = $value === 'delivered';
        $requestId = $this->option('request');
        $request = (is_string($requestId) || is_int($requestId)) && ctype_digit((string) $requestId)
            ? PrivacyRequest::query()->find($requestId) : null;
        $note = $this->option('note');
        $operator = $this->option('operator');
        $userClass = config('auth.providers.users.model');
        $resolver = is_string($userClass) && is_a($userClass, Model::class, true)
            && (is_string($operator) || is_int($operator)) && ctype_digit((string) $operator) ? $userClass::query()->find($operator) : null;

        if ($candidate === null || $resolution === null || $resolution === PrivacyReviewResolution::Linked
            || ! is_string($note) || preg_match('/\A[A-Za-z0-9][A-Za-z0-9._:\/#-]{0,499}\z/', $note) !== 1
            || $resolver === null || (! $delivery && $candidate->hasDurableResolution()
                && ! ($resolution === PrivacyReviewResolution::Unrelated && app(PrivacySubjectEraserRegistry::class)->stillReportsErased($candidate)))
            || ($delivery && $request === null) || (! $delivery && $requestId !== null)
            || ($candidate->candidate_type === 'unscoped' && $resolution === PrivacyReviewResolution::Retain)) {
            $this->error(__('capell-privacy-center::privacy.commands.review.invalid_resolution'));

            return self::FAILURE;
        }

        if ($resolution === PrivacyReviewResolution::Retain
            && ! app(PrivacySubjectEraserRegistry::class)->honoursRetainedScopes($candidate->contributor)) {
            $this->error(__('capell-privacy-center::privacy.commands.review.retention_unsupported'));

            return self::FAILURE;
        }

        try {
            if ($delivery && $request !== null) {
                app(RecordPrivacyReviewDeliveryAction::class)->assertRecordable($candidate, $request, $resolver, $note);
            }
        } catch (InvalidArgumentException|LogicException) {
            $this->error(__('capell-privacy-center::privacy.commands.review.invalid_resolution'));

            return self::FAILURE;
        }

        if ($this->option('confirm') !== true) {
            $this->info($delivery
                ? __('capell-privacy-center::privacy.commands.review.delivery_dry_run', ['id' => $candidate->id, 'resolution' => $resolution->value, 'request' => $request?->id])
                : __('capell-privacy-center::privacy.commands.review.dry_run', ['id' => $candidate->id, 'resolution' => $resolution->value, 'request' => $request?->id]));

            return self::SUCCESS;
        }

        try {
            if ($delivery && $request !== null) {
                RecordPrivacyReviewDeliveryAction::run($candidate, $request, $resolver, $note);
            } else {
                ResolvePrivacyReviewCandidateAction::run($candidate, $resolution, $resolver, $note);
            }
        } catch (InvalidArgumentException|LogicException) {
            $this->error(__('capell-privacy-center::privacy.commands.review.invalid_resolution'));

            return self::FAILURE;
        }
        $this->info($delivery
            ? __('capell-privacy-center::privacy.commands.review.delivery_recorded', ['id' => $candidate->id, 'resolution' => $resolution->value, 'request' => $request?->id])
            : __('capell-privacy-center::privacy.commands.review.resolved', ['id' => $candidate->id, 'resolution' => $resolution->value, 'request' => $request?->id]));

        return self::SUCCESS;
    }
}
