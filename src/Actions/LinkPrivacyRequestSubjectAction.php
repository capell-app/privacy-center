<?php

declare(strict_types=1);

namespace Capell\PrivacyCenter\Actions;

use Capell\PrivacyCenter\Enums\PrivacyRequestStatus;
use Capell\PrivacyCenter\Models\PrivacyRequest;
use Capell\PrivacyCenter\Support\PrivacyEmailAddress;
use Capell\PrivacyCenter\Support\PrivacyIdentifier;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use LogicException;
use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;

/**
 * Links the account a request concerns when it arrived with only an email address, such as a
 * request from the public form. Only an account whose email matches the requester's address can
 * be linked, so staff confirm a match rather than choose any person, and a linked subject is
 * never replaced.
 *
 * @method static PrivacyRequest run(PrivacyRequest $privacyRequest, int|string $subjectId, ?Model $linkedBy = null)
 */
final class LinkPrivacyRequestSubjectAction
{
    use AsFake;
    use AsObject;

    /**
     * Every account holding the requester's address, compared in one normalised form so case,
     * Unicode composition and a punycode or Unicode domain do not hide a match. Soft-deleted
     * accounts are included: their data is still held, so the request cannot be treated as having
     * no matching person.
     *
     * @return Collection<int, Model>
     */
    public function candidates(PrivacyRequest $privacyRequest): Collection
    {
        $model = self::subjectModel();
        $requesterEmail = trim((string) $privacyRequest->requester_email);

        if ($model === null || $requesterEmail === '') {
            return new Collection;
        }

        $column = self::emailColumn();
        $qualified = $model->qualifyColumn($column);
        $email = PrivacyEmailAddress::normalise($requesterEmail);
        $query = $model->newQuery();

        if (in_array(SoftDeletes::class, class_uses_recursive($model), true)) {
            $query->withoutGlobalScope(SoftDeletingScope::class);
        }

        // The case-insensitive LIKE narrows the search portably; an address may contain the
        // LIKE wildcards "_" and "%", so only an exact normalised match is offered.
        return $query
            ->where(static function (Builder $query) use ($qualified, $requesterEmail): void {
                foreach (PrivacyEmailAddress::storedForms($requesterEmail) as $form) {
                    $query->orWhereLike($qualified, $form);
                }
            })
            ->orderBy($model->getKeyName())
            ->get()
            ->filter(static function (Model $candidate) use ($column, $email): bool {
                $candidateEmail = $candidate->getAttribute($column);

                return is_string($candidateEmail) && PrivacyEmailAddress::normalise($candidateEmail) === $email;
            })
            ->values();
    }

    public function handle(PrivacyRequest $privacyRequest, int|string $subjectId, ?Model $linkedBy = null): PrivacyRequest
    {
        return DB::transaction(function () use ($privacyRequest, $subjectId, $linkedBy): PrivacyRequest {
            $locked = PrivacyRequest::query()->whereKey($privacyRequest->getKey())->lockForUpdate()->firstOrFail();

            if ($locked->subject_type !== null || $locked->subject_id !== null) {
                throw new LogicException('This privacy request already has a linked subject.');
            }

            // Linking waits until the requester is verified, so an address nobody has proved they
            // control cannot pick out an account.
            if ($locked->status !== PrivacyRequestStatus::Processing) {
                throw new LogicException('Only a verified privacy request in processing can be linked to a subject.');
            }

            $subject = $this->candidates($locked)
                ->first(static fn (Model $candidate): bool => self::keyMatches($candidate->getKey(), $subjectId));

            if (! $subject instanceof Model) {
                throw new InvalidArgumentException('Only an account holding the requester\'s email address can be linked.');
            }

            $payload = $locked->workflow_payload ?? [];
            // The hold that only waited for a link is released; any other review hold stays.
            if (($payload['requires_subject_link'] ?? false) === true) {
                unset($payload['requires_subject_link'], $payload['requires_manual_review'], $payload['review_contributor']);
                if (($payload['erasure_completed'] ?? null) === false) {
                    unset($payload['erasure_completed']);
                }
            }

            $metadata = is_array($locked->metadata) ? $locked->metadata : [];
            $metadata['subject_link'] = [
                'linked_at' => now()->toIso8601String(),
                'linked_by_type' => PrivacyIdentifier::morphType($linkedBy),
                'linked_by_id' => $linkedBy?->getKey(),
            ];

            $locked->forceFill([
                'subject_type' => PrivacyIdentifier::morphType($subject),
                'subject_id' => $subject->getKey(),
                'workflow_payload' => $payload === [] ? null : $payload,
                'metadata' => $metadata,
            ])->save();

            return $locked->refresh();
        });
    }

    private static function keyMatches(mixed $key, int|string $subjectId): bool
    {
        return (is_int($key) || is_string($key)) && (string) $key === (string) $subjectId;
    }

    private static function subjectModel(): ?Model
    {
        $class = config('capell-privacy-center.request_subjects.model') ?? config('auth.providers.users.model');

        return is_string($class) && is_a($class, Model::class, true) ? new $class : null;
    }

    private static function emailColumn(): string
    {
        $column = config('capell-privacy-center.request_subjects.email_column');

        return is_string($column) && $column !== '' ? $column : 'email';
    }
}
