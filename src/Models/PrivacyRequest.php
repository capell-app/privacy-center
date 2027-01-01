<?php

declare(strict_types=1);

namespace Capell\PrivacyCenter\Models;

use Capell\Core\Models\Site;
use Capell\Core\Support\TableName;
use Capell\PrivacyCenter\Enums\PrivacyRequestStatus;
use Capell\PrivacyCenter\Enums\PrivacyRequestType;
use Capell\PrivacyCenter\Enums\PrivacyVerificationMethod;
use Capell\PrivacyCenter\Support\PrivacyCenterOverviewStatsCache;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Override;

/**
 * @property int $id
 * @property int|null $site_id
 * @property string|null $requester_type
 * @property int|string|null $requester_id
 * @property string|null $subject_type
 * @property int|string|null $subject_id
 * @property string $reference
 * @property PrivacyRequestType $type
 * @property PrivacyRequestStatus $status
 * @property string|null $email_hash
 * @property string|null $requester_email
 * @property CarbonImmutable $submitted_at
 * @property CarbonImmutable|null $due_at
 * @property CarbonImmutable|null $overdue_notified_at
 * @property CarbonImmutable|null $verified_at
 * @property string|null $verified_by_type
 * @property int|null $verified_by_id
 * @property PrivacyVerificationMethod|null $verification_method
 * @property string|null $verification_evidence
 * @property CarbonImmutable|null $fulfilled_at
 * @property CarbonImmutable|null $rejected_at
 * @property string|null $rejection_reason
 * @property array<array-key, mixed>|null $workflow_payload
 * @property array<array-key, mixed>|null $metadata
 */
class PrivacyRequest extends Model
{
    /** @use HasFactory<Factory<self>> */
    use HasFactory;

    /** @var array<string> */
    /**
     * @var list<string>
     */
    protected $fillable = [
        'site_id',
        'requester_type',
        'requester_id',
        'subject_type',
        'subject_id',
        'reference',
        'type',
        'status',
        'email_hash',
        'requester_email',
        'submitted_at',
        'due_at',
        'overdue_notified_at',
        'verified_at',
        'verified_by_type',
        'verified_by_id',
        'verification_method',
        'verification_evidence',
        'fulfilled_at',
        'rejected_at',
        'rejection_reason',
        'workflow_payload',
        'metadata',
    ];

    #[Override]
    public function getTable(): string
    {
        $tableName = config('capell-privacy-center.tables.privacy_requests');

        return TableName::resolve(is_string($tableName) ? $tableName : 'privacy_requests');
    }

    /** @return BelongsTo<Site, $this> */
    public function site(): BelongsTo
    {
        return $this->belongsTo(Site::class);
    }

    /**
     * @return MorphTo<Model, $this>
     */
    public function requester(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * @return HasMany<PrivacyExportDelivery, $this>
     */
    public function exportDeliveries(): HasMany
    {
        return $this->hasMany(PrivacyExportDelivery::class);
    }

    /**
     * @return MorphTo<Model, $this>
     */
    public function subject(): MorphTo
    {
        return $this->morphTo()->withTrashed();
    }

    #[Override]
    protected static function booted(): void
    {
        static::saved(static fn (PrivacyRequest $privacyRequest): null => self::flushOverviewStats());
        static::deleted(static fn (PrivacyRequest $privacyRequest): null => self::flushOverviewStats());
    }

    /**
     * Requests whose deadline has passed and which are still being handled. This is the one
     * definition of "overdue" used by the admin filter and the overdue alert.
     *
     * @param  Builder<static>  $query
     */
    protected function scopeOverdue(Builder $query, ?CarbonInterface $now = null): void
    {
        $query
            ->whereNotNull('due_at')
            ->where('due_at', '<', $now ?? now())
            // The clock has not started until the requester is verified, whatever due_at holds.
            ->whereNotIn('status', [
                PrivacyRequestStatus::Fulfilled->value,
                PrivacyRequestStatus::Rejected->value,
                PrivacyRequestStatus::Cancelled->value,
                PrivacyRequestStatus::Verifying->value,
            ]);
    }

    /** @param Builder<static> $query */
    #[Override]
    protected function performUpdate(Builder $query): bool
    {
        // Decide the transition from the pending change BEFORE saving: an `updated`
        // observer may refresh() the model, which clears its dirty state.
        $endsHandlingCycle = $this->isDirty('status') && $this->status !== PrivacyRequestStatus::Processing;

        return $this->getConnection()->transaction(function () use ($query, $endsHandlingCycle): bool {
            $saved = parent::performUpdate($query);

            // Ending a handling cycle invalidates all remaining evidence, including
            // older scopes. Keep the audit and the status change atomic for model callers.
            if ($saved && $endsHandlingCycle) {
                PrivacyReviewDelivery::query()->where('privacy_request_id', $this->id)
                    ->whereNull('consumed_at')->update(['consumed_at' => now()]);
            }

            return $saved;
        });
    }

    /**
     * @return array<string, string>
     */
    #[Override]
    protected function casts(): array
    {
        return [
            'type' => PrivacyRequestType::class,
            'status' => PrivacyRequestStatus::class,
            'submitted_at' => 'immutable_datetime',
            'due_at' => 'immutable_datetime',
            'overdue_notified_at' => 'immutable_datetime',
            'verified_at' => 'immutable_datetime',
            'verification_method' => PrivacyVerificationMethod::class,
            'fulfilled_at' => 'immutable_datetime',
            'rejected_at' => 'immutable_datetime',
            'workflow_payload' => 'array',
            'metadata' => 'array',
            // The address the request is answered at; ClearPrivacyRequestContactsAction removes it
            // once the request has closed or its confirmation link expired.
            'requester_email' => 'encrypted',
        ];
    }

    private static function flushOverviewStats(): null
    {
        PrivacyCenterOverviewStatsCache::flush();

        return null;
    }
}
