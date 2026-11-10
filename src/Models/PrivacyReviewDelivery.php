<?php

declare(strict_types=1);

namespace Capell\PrivacyCenter\Models;

use Capell\Core\Support\TableName;
use Capell\PrivacyCenter\Enums\PrivacyRequestStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Override;

/**
 * @property int $id
 * @property int $candidate_id
 * @property int $privacy_request_id
 * @property string $request_reference
 * @property string $subject_type
 * @property int|string $subject_id
 * @property string $operation
 * @property CarbonImmutable|null $consumed_at
 * @property string $resolver_type
 * @property int $resolver_id
 * @property string $case_reference
 * @property CarbonImmutable $delivered_at
 */
final class PrivacyReviewDelivery extends Model
{
    /** @use HasFactory<Factory<static>> */
    use HasFactory;

    public $timestamps = false;

    #[Override]
    public function getTable(): string
    {
        $table = config('capell-privacy-center.tables.review_deliveries');

        return TableName::resolve(is_string($table) ? $table : 'privacy_review_deliveries');
    }

    /** @return MorphTo<Model, $this> */
    public function resolver(): MorphTo
    {
        return $this->morphTo();
    }

    /** @param Builder<PrivacyReviewDelivery> $query */
    protected function scopeForRequest(Builder $query, PrivacyRequest $request): void
    {
        if ($request->status !== PrivacyRequestStatus::Processing) {
            $query->whereRaw('1 = 0');

            return;
        }

        $query->where('privacy_request_id', $request->id)
            ->where('request_reference', $request->reference)
            ->where('subject_type', $request->subject_type)
            ->where('subject_id', $request->subject_id)
            ->where('operation', $request->type->value)
            ->whereNull('consumed_at');
    }

    /** @return array<string, string> */
    #[Override]
    protected function casts(): array
    {
        return [
            'candidate_id' => 'integer',
            'privacy_request_id' => 'integer',
            'delivered_at' => 'immutable_datetime',
            'consumed_at' => 'immutable_datetime',
        ];
    }
}
