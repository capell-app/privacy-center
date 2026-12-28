<?php

declare(strict_types=1);

namespace Capell\PrivacyCenter\Filament\Resources\ConsentPolicies\Pages;

use Capell\PrivacyCenter\Filament\Resources\ConsentPolicies\ConsentPolicyResource;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Override;

final class EditConsentPolicy extends EditRecord
{
    protected static string $resource = ConsentPolicyResource::class;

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
