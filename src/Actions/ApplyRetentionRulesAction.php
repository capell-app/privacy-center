<?php

declare(strict_types=1);

namespace Capell\PrivacyCenter\Actions;

use Capell\PrivacyCenter\Data\RetentionExecutionResultData;
use Capell\PrivacyCenter\Models\RetentionRule;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;
use Throwable;

/**
 * @method static Collection<int, RetentionExecutionResultData> run(?CarbonInterface $now = null)
 */
final class ApplyRetentionRulesAction
{
    use AsFake;
    use AsObject;

    /**
     * @return Collection<int, RetentionExecutionResultData>
     */
    public function handle(?CarbonInterface $now = null): Collection
    {
        return RetentionRule::query()
            ->where('is_active', true)
            ->orderBy('id')
            ->get()
            ->map(fn (RetentionRule $rule): RetentionExecutionResultData => $this->applyRule($rule, $now));
    }

    /**
     * One broken rule must not stop the others, or the contact clean-up that follows the run.
     */
    private function applyRule(RetentionRule $rule, ?CarbonInterface $now): RetentionExecutionResultData
    {
        try {
            return ApplyRetentionRuleAction::run($rule, $now);
        } catch (Throwable $throwable) {
            report($throwable);

            return new RetentionExecutionResultData(
                ruleId: $rule->id,
                recordType: is_string($rule->record_type) ? $rule->record_type : '',
                action: $rule->action,
                matchedRecords: 0,
                affectedRecords: 0,
                failure: $throwable->getMessage(),
            );
        }
    }
}
