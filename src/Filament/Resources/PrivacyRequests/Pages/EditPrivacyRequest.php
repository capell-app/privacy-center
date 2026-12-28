<?php

declare(strict_types=1);

namespace Capell\PrivacyCenter\Filament\Resources\PrivacyRequests\Pages;

use Capell\PrivacyCenter\Filament\Forms\Components\RecordedDetailsKeyValue;
use Capell\PrivacyCenter\Filament\Resources\PrivacyRequests\PrivacyRequestResource;
use Capell\PrivacyCenter\Models\PrivacyRequest;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use LogicException;
use Override;

/**
 * Saving keeps whatever a workflow action, another tab or the requester did to the request while this page was open.
 */
final class EditPrivacyRequest extends EditRecord
{
    /** Whether the request still named a person when the page was filled; an erasure removes both links. */
    #[Locked]
    public bool $openedWithPerson = false;

    /** The stored deadline when the page was filled. */
    #[Locked]
    public ?string $openedDueAt = null;

    /** The deadline as the form showed it, which is empty while the requester is unconfirmed. */
    #[Locked]
    public ?string $openedDueAtField = null;

    protected static string $resource = PrivacyRequestResource::class;

    protected ?bool $hasDatabaseTransactions = true;

    #[Override]
    protected function getHeaderActions(): array
    {
        return array_map(
            fn (Action $action): Action => $action->after($this->showStoredRequest(...)),
            PrivacyRequestResource::privacyRequestWorkflowActions(),
        );
    }

    #[Override]
    protected function fillForm(): void
    {
        parent::fillForm();

        $request = $this->privacyRequest();

        $this->openedWithPerson = $this->namesPerson($request);
        $this->openedDueAt = $request->due_at?->toDateTimeString();
        $this->openedDueAtField = $this->dueAtField();
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    #[Override]
    protected function mutateFormDataBeforeSave(array $data): array
    {
        // The details fields have already locked this row, so it cannot change again before the save.
        $stored = PrivacyRequest::query()->whereKey($this->privacyRequest()->getKey())->lockForUpdate()->firstOrFail();

        // Text typed or moved between the fields before the erasure may repeat what the erasure removed.
        $changed = $this->changedDetails();

        if ($changed !== [] && $this->openedWithPerson && ! $this->namesPerson($stored)) {
            throw ValidationException::withMessages([
                $changed[0]->getStatePath() => __('capell-privacy-center::privacy.admin.messages.details_erased'),
            ]);
        }

        if (! $this->dueAtChanged()) {
            unset($data['due_at']);
        } elseif ($stored->due_at?->toDateTimeString() !== $this->openedDueAt) {
            throw ValidationException::withMessages([
                'data.due_at' => __('capell-privacy-center::privacy.admin.messages.details_changed_elsewhere', [
                    'entries' => __('capell-privacy-center::privacy.admin.fields.due_at'),
                ]),
            ]);
        }

        return $data;
    }

    /** @param array<string, mixed> $data */
    #[Override]
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        $record = parent::handleRecordUpdate($record, $data)->refresh();
        // The next save must compare the form with what is stored now.
        $this->fillForm();

        return $record;
    }

    private function namesPerson(PrivacyRequest $request): bool
    {
        return $request->subject_type !== null || $request->email_hash !== null;
    }

    private function sameTime(?string $one, ?string $other): bool
    {
        return $one === null || $other === null
            ? $one === $other
            : CarbonImmutable::parse($one)->equalTo(CarbonImmutable::parse($other));
    }

    /**
     * Shows the request as an action left it. A change the person has not saved stays on the page, still compared with
     * what the page showed when it was typed, so Save can refuse it if the action changed the same thing.
     */
    private function showStoredRequest(): void
    {
        $unsaved = [];

        foreach ($this->changedDetails() as $field) {
            $unsaved[$field->getStatePath()] = data_get($this, $field->getStatePath());
            $unsaved[$field->openedStatePath()] = data_get($this, $field->openedStatePath());
        }

        if ($unsaved !== []) {
            $unsaved['openedWithPerson'] = $this->openedWithPerson;
        }

        if ($this->dueAtChanged()) {
            $unsaved += ['data.due_at' => $this->dueAtField(), 'openedDueAt' => $this->openedDueAt, 'openedDueAtField' => $this->openedDueAtField];
        }

        $this->privacyRequest()->refresh();
        $this->fillForm();

        foreach ($unsaved as $path => $value) {
            data_set($this, $path, $value);
        }

        if ($unsaved === []) {
            $this->rememberData();
        }
    }

    /** @return list<RecordedDetailsKeyValue> */
    private function changedDetails(): array
    {
        return array_values(array_filter(
            $this->form->getFlatFields(withHidden: true),
            static fn (mixed $field): bool => $field instanceof RecordedDetailsKeyValue && $field->hasUnsavedChanges(),
        ));
    }

    private function dueAtChanged(): bool
    {
        return ! $this->sameTime($this->dueAtField(), $this->openedDueAtField);
    }

    private function dueAtField(): ?string
    {
        $value = data_get($this, 'data.due_at');

        return is_string($value) && $value !== '' ? $value : null;
    }

    private function privacyRequest(): PrivacyRequest
    {
        $record = $this->getRecord();

        return $record instanceof PrivacyRequest ? $record : throw new LogicException('This page edits privacy requests only.');
    }
}
