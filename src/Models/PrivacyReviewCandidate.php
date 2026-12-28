<?php

declare(strict_types=1);

namespace Capell\PrivacyCenter\Models;

use Capell\Core\Support\TableName;
use Capell\PrivacyCenter\Enums\PrivacyReviewResolution;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Override;

/**
 * @property int $id
 * @property int|null $site_id
 * @property string|null $subject_type
 * @property int|null $subject_id
 * @property string $contributor
 * @property string $candidate_type
 * @property int $candidate_id
 * @property string $reason
 * @property CarbonImmutable $detected_at
 * @property CarbonImmutable $last_seen_at
 * @property PrivacyReviewResolution|null $resolution
 * @property CarbonImmutable|null $resolved_at
 * @property string|null $resolver_type
 * @property int|null $resolver_id
 * @property string|null $resolved_via
 * @property string|null $resolution_note
 * @property array<string, int|string|null>|null $corrected_from the wrong "erased" decision this one replaced, with its audit
 */
final class PrivacyReviewCandidate extends Model
{
    /** @use HasFactory<Factory<static>> */
    use HasFactory;

    #[Override]
    public function getTable(): string
    {
        $table = config('capell-privacy-center.tables.review_candidates');

        return TableName::resolve(is_string($table) ? $table : 'privacy_review_candidates');
    }

    public function hasDurableResolution(): bool
    {
        return $this->resolved_at !== null
            && $this->resolution !== null
            && $this->resolution !== PrivacyReviewResolution::Delivered;
    }

    /** @return HasMany<PrivacyReviewDelivery, $this> */
    public function deliveries(): HasMany
    {
        return $this->hasMany(PrivacyReviewDelivery::class, 'candidate_id');
    }

    /** @return MorphTo<Model, $this> */
    public function subject(): MorphTo
    {
        return $this->morphTo();
    }

    /** @return MorphTo<Model, $this> */
    public function resolver(): MorphTo
    {
        return $this->morphTo();
    }

    /** @return array<string, string> */
    #[Override]
    protected function casts(): array
    {
        return [
            'candidate_id' => 'integer',
            'resolution' => PrivacyReviewResolution::class,
            'detected_at' => 'immutable_datetime',
            'last_seen_at' => 'immutable_datetime',
            'resolved_at' => 'immutable_datetime',
            'corrected_from' => 'array',
        ];
    }
}
