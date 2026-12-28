<?php

declare(strict_types=1);

namespace Capell\PrivacyCenter\Actions;

use Capell\PrivacyCenter\Data\RetentionExecutionResultData;
use Capell\PrivacyCenter\Enums\PrivacyRequestStatus;
use Capell\PrivacyCenter\Enums\PrivacyReviewResolution;
use Capell\PrivacyCenter\Enums\RetentionAction;
use Capell\PrivacyCenter\Models\ConsentRecord;
use Capell\PrivacyCenter\Models\PolicyAcceptance;
use Capell\PrivacyCenter\Models\PrivacyRequest;
use Capell\PrivacyCenter\Models\PrivacyReviewCandidate;
use Capell\PrivacyCenter\Models\RetentionRule;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder as QueryBuilder;
use InvalidArgumentException;
use LogicException;
use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;

/**
 * @method static RetentionExecutionResultData run(RetentionRule $rule, ?CarbonInterface $now = null, bool $dryRun = false)
 */
final class ApplyRetentionRuleAction
{
    use AsFake;
    use AsObject;

    public function handle(RetentionRule $rule, ?CarbonInterface $now = null, bool $dryRun = false): RetentionExecutionResultData
    {
        $recordType = $this->recordType($rule);
        $now = $now instanceof CarbonInterface ? CarbonImmutable::instance($now) : CarbonImmutable::now();
        $cutoff = $now->subDays($rule->retention_days);
        $expired = $this->expiredQuery($recordType, $rule, $cutoff);
        $eligible = $this->withoutHeldRecords(clone $expired, $recordType);
        $eligibleRecords = (clone $eligible)->count();
        // A rule never touches a record it has already dealt with, so a repeat run reports and
        // rewrites nothing for it.
        $query = $this->withoutAlreadyHandled($eligible, $rule);
        $matchedRecords = (clone $query)->count();
        $affectedRecords = $dryRun ? 0 : $this->applyAction($query, $rule);

        return new RetentionExecutionResultData(
            ruleId: (int) $rule->getKey(),
            recordType: $recordType,
            action: $rule->action,
            matchedRecords: $matchedRecords,
            affectedRecords: $affectedRecords,
            heldRecords: max(0, $expired->count() - $eligibleRecords),
        );
    }

    /**
     * @return class-string<Model>
     */
    private function recordType(RetentionRule $rule): string
    {
        $recordType = $rule->record_type;

        throw_if(! is_string($recordType) || $recordType === '' || ! is_subclass_of($recordType, Model::class), InvalidArgumentException::class, 'Privacy retention rules require a valid Eloquent record type.');

        return $recordType;
    }

    /**
     * @param  class-string<Model>  $recordType
     * @return Builder<Model>
     */
    private function expiredQuery(string $recordType, RetentionRule $rule, CarbonInterface $cutoff): Builder
    {
        /** @var Builder<Model> $query */
        $query = $recordType::query();

        if ($rule->site_id !== null) {
            $query->where('site_id', $rule->site_id);
        }

        return $query->where($this->dateColumn($recordType), '<=', $cutoff);
    }

    /**
     * Retention never removes what must be kept: a record on legal hold, a record a reviewer
     * chose to retain, a privacy request still being handled, or the history of a person
     * whose own request is still open and has to be answered from it.
     *
     * @param  Builder<Model>  $query
     * @param  class-string<Model>  $recordType
     * @return Builder<Model>
     */
    private function withoutHeldRecords(Builder $query, string $recordType): Builder
    {
        $model = $query->getModel();
        $table = $model->getTable();
        $schema = $model->getConnection()->getSchemaBuilder();

        if ($schema->hasColumn($table, 'legal_hold')) {
            $query->where($model->qualifyColumn('legal_hold'), false);
        }

        if ($recordType === PrivacyRequest::class) {
            $query->whereIn($model->qualifyColumn('status'), [
                PrivacyRequestStatus::Fulfilled->value,
                PrivacyRequestStatus::Rejected->value,
                PrivacyRequestStatus::Cancelled->value,
            ]);
        }

        $candidates = new PrivacyReviewCandidate;
        $query->whereNotExists(static fn (QueryBuilder $retained): QueryBuilder => $retained
            ->selectRaw('1')
            ->from($candidates->getTable())
            ->whereIn('candidate_type', array_values(array_unique([$model->getMorphClass(), $recordType])))
            ->whereColumn('candidate_id', $model->getQualifiedKeyName())
            ->where('resolution', PrivacyReviewResolution::Retain->value));

        if ($recordType !== PrivacyRequest::class && $schema->hasColumns($table, ['subject_type', 'subject_id'])) {
            $requests = new PrivacyRequest;
            $query->whereNotExists(static fn (QueryBuilder $open): QueryBuilder => $open
                ->selectRaw('1')
                ->from($requests->getTable())
                ->whereColumn($requests->qualifyColumn('subject_type'), $model->qualifyColumn('subject_type'))
                ->whereColumn($requests->qualifyColumn('subject_id'), $model->qualifyColumn('subject_id'))
                ->whereIn($requests->qualifyColumn('status'), [
                    PrivacyRequestStatus::Submitted->value,
                    PrivacyRequestStatus::Verifying->value,
                    PrivacyRequestStatus::Processing->value,
                ]));
        }

        return $query;
    }

    /**
     * @param  Builder<Model>  $query
     * @return Builder<Model>
     */
    private function withoutAlreadyHandled(Builder $query, RetentionRule $rule): Builder
    {
        $model = $query->getModel();

        if ($rule->action === RetentionAction::Anonymize) {
            $columns = array_keys($this->anonymizedAttributes($rule));

            return $query->where(static function (Builder $holding) use ($columns, $model): void {
                foreach ($columns as $column) {
                    $holding->orWhereNotNull($model->qualifyColumn($column));
                }
            });
        }

        if ($rule->action === RetentionAction::Review && $model->getConnection()->getSchemaBuilder()->hasColumn($model->getTable(), 'metadata')) {
            $query->whereJsonDoesntContainKey($model->qualifyColumn('metadata') . '->retention_review');
        }

        return $query;
    }

    /**
     * @param  class-string<Model>  $recordType
     */
    private function dateColumn(string $recordType): string
    {
        return match ($recordType) {
            ConsentRecord::class => 'decided_at',
            PolicyAcceptance::class => 'accepted_at',
            PrivacyRequest::class => 'submitted_at',
            default => 'created_at',
        };
    }

    /**
     * @param  Builder<Model>  $query
     */
    private function applyAction(Builder $query, RetentionRule $rule): int
    {
        return match ($rule->action) {
            RetentionAction::Delete => $this->delete($query),
            RetentionAction::Anonymize => $this->anonymize($query, $rule),
            RetentionAction::Review => $this->markForReview($query, $rule),
        };
    }

    /**
     * @param  Builder<Model>  $query
     */
    private function anonymize(Builder $query, RetentionRule $rule): int
    {
        $attributes = $this->anonymizedAttributes($rule);

        // Record by record, so model events and observers see the change.
        $affectedRecords = 0;
        $query->eachById(function (Model $record) use ($attributes, &$affectedRecords): void {
            if ($record->forceFill($attributes)->save()) {
                $affectedRecords++;
            }
        });

        return $affectedRecords;
    }

    /**
     * @return array<string, null>
     */
    private function anonymizedAttributes(RetentionRule $rule): array
    {
        return match ($rule->record_type) {
            ConsentRecord::class => [
                'subject_type' => null,
                'subject_id' => null,
                'source_type' => null,
                'source_id' => null,
                'ip_hash' => null,
                'user_agent_hash' => null,
                'evidence' => null,
                'metadata' => null,
            ],
            PolicyAcceptance::class => [
                'subject_type' => null,
                'subject_id' => null,
                'ip_hash' => null,
                'user_agent_hash' => null,
                'metadata' => null,
            ],
            PrivacyRequest::class => [
                'requester_type' => null,
                'requester_id' => null,
                'subject_type' => null,
                'subject_id' => null,
                'email_hash' => null,
                'requester_email' => null,
                'workflow_payload' => null,
                'metadata' => null,
                'verification_evidence' => null,
            ],
            default => throw new LogicException(sprintf(
                "Cannot anonymize retention rule record type [%s]: anonymization is only implemented for %s, %s and %s. Fix the rule's record_type or extend %s to support this model.",
                $rule->record_type,
                ConsentRecord::class,
                PolicyAcceptance::class,
                PrivacyRequest::class,
                self::class,
            )),
        };
    }

    /**
     * Deletes record by record, so model events, observers and soft deletes apply as they
     * would anywhere else; a listener that cancels a delete keeps that record.
     *
     * @param  Builder<Model>  $query
     */
    private function delete(Builder $query): int
    {
        $affectedRecords = 0;
        $query->eachById(function (Model $record) use (&$affectedRecords): void {
            if ($record->delete() === true) {
                $affectedRecords++;
            }
        });

        return $affectedRecords;
    }

    /**
     * @param  Builder<Model>  $query
     */
    private function markForReview(Builder $query, RetentionRule $rule): int
    {
        $affectedRecords = 0;

        $query->eachById(function (Model $record) use ($rule, &$affectedRecords): void {
            $affectedRecords += $record->getConnection()->transaction(static function () use ($record, $rule): int {
                // The batch may be old by now; writing its copy back would restore what an erasure has since removed.
                $current = $record->newQueryWithoutScopes()->whereKey($record->getKey())->lockForUpdate()->first();

                if (! $current instanceof Model) {
                    return 0;
                }

                $metadata = $current->getAttribute('metadata');
                $current->setAttribute('metadata', array_replace(is_array($metadata) ? $metadata : [], [
                    'retention_review' => [
                        'rule_id' => $rule->getKey(),
                        'data_domain' => $rule->data_domain,
                        'marked_at' => now()->toISOString(),
                    ],
                ]));
                $current->save();

                return 1;
            });
        });

        return $affectedRecords;
    }
}
