<?php

declare(strict_types=1);

namespace Capell\PrivacyCenter\Filament\Resources\RetentionRules\Pages;

use Capell\PrivacyCenter\Filament\Resources\RetentionRules\RetentionRuleResource;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Override;

final class EditRetentionRule extends EditRecord
{
    protected static string $resource = RetentionRuleResource::class;

    protected ?bool $hasDatabaseTransactions = true;

    /** @param array<string, mixed> $data */
    #[Override]
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        $record = parent::handleRecordUpdate($record, $data);
        // The next save must compare the details with what is stored now.
        $this->refreshFormData(['metadata']);

        return $record;
    }
}
