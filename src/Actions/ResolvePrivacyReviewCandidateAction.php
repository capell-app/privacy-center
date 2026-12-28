<?php

declare(strict_types=1);

namespace Capell\PrivacyCenter\Actions;

use Capell\PrivacyCenter\Enums\PrivacyReviewResolution;
use Capell\PrivacyCenter\Models\PrivacyReviewCandidate;
use Capell\PrivacyCenter\Support\PrivacyIdentifier;
use Capell\PrivacyCenter\Support\PrivacySubjectEraserRegistry;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;
use LogicException;
use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;

/**
 * Records one final decision on a held record. Only a wrong "erased" can be corrected, and only to "unrelated": while the
 * package still names the record it was not erased, and the person's request could never finish.
 */
final class ResolvePrivacyReviewCandidateAction
{
    use AsFake;
    use AsObject;

    public function handle(
        PrivacyReviewCandidate $candidate,
        PrivacyReviewResolution $resolution,
        Model $resolver,
        string $note,
        string $via = 'console',
    ): PrivacyReviewCandidate {
        if ($resolution === PrivacyReviewResolution::Delivered || ! $resolver->exists || $resolver->getKey() === null
            || preg_match('/\A[A-Za-z0-9][A-Za-z0-9._:\/#-]{0,499}\z/', $note) !== 1
            || ! in_array($via, ['console', 'link', 'admin'], true)
            || ($resolution === PrivacyReviewResolution::Linked && $via !== 'link')
            || ($via === 'link' && ! in_array($resolution, [PrivacyReviewResolution::Linked, PrivacyReviewResolution::Unrelated], true))) {
            throw new InvalidArgumentException('Invalid privacy review resolution audit.');
        }

        return DB::transaction(function () use ($candidate, $resolution, $resolver, $note, $via): PrivacyReviewCandidate {
            $locked = PrivacyReviewCandidate::query()->whereKey($candidate->getKey())->lockForUpdate()->firstOrFail();
            $correcting = $resolution === PrivacyReviewResolution::Unrelated && $via !== 'link'
                && resolve(PrivacySubjectEraserRegistry::class)->stillReportsErased($locked);
            if ($locked->hasDurableResolution() && ! $correcting) {
                throw new LogicException('Privacy review candidate is already resolved.');
            }

            if ($resolution === PrivacyReviewResolution::Retain
                && ! resolve(PrivacySubjectEraserRegistry::class)->honoursRetainedScopes($locked->contributor)) {
                throw new InvalidArgumentException('Resolution refused: this contributor does not support retained scopes. Keep the request under manual review.');
            }

            if ($locked->candidate_type === 'unscoped'
                && ! in_array($resolution, [PrivacyReviewResolution::Unrelated, PrivacyReviewResolution::Erased], true)) {
                throw new InvalidArgumentException('Unscoped candidates require unrelated or erased resolution.');
            }

            $updated = PrivacyReviewCandidate::query()->whereKey($locked->getKey())->where(function (Builder $query) use ($correcting): void {
                $query->whereNull('resolved_at')->orWhere('resolution', PrivacyReviewResolution::Delivered->value);
                if ($correcting) {
                    $query->orWhere('resolution', PrivacyReviewResolution::Erased->value);
                }
            })->update([
                'resolution' => $resolution->value,
                'resolved_at' => now(),
                'resolver_type' => PrivacyIdentifier::morphType($resolver),
                'resolver_id' => $resolver->getKey(),
                'resolved_via' => $via,
                'resolution_note' => $note,
                ...($correcting ? ['corrected_from' => json_encode([
                    'resolution' => $locked->resolution?->value,
                    'resolved_at' => $locked->resolved_at?->toIso8601String(),
                    'resolver_type' => $locked->resolver_type,
                    'resolver_id' => $locked->resolver_id,
                    'resolved_via' => $locked->resolved_via,
                    'resolution_note' => $locked->resolution_note,
                ], JSON_THROW_ON_ERROR)] : []),
            ]);
            if ($updated !== 1) {
                throw new LogicException('Privacy review candidate was resolved concurrently.');
            }

            Log::notice('Privacy review candidate resolved.', [
                'candidate_id' => $locked->id,
                'subject_id' => $locked->subject_id,
                'resolver_id' => $resolver->getKey(),
                'resolution' => $resolution->value,
                ...($correcting ? ['corrected_from' => $locked->resolution?->value] : []),
            ]);

            return $locked->refresh();
        });
    }
}
