<?php

declare(strict_types=1);

namespace Capell\PrivacyCenter\Filament\Forms\Components;

use Filament\Forms\Components\KeyValue;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;
use Override;

/**
 * Edits the text entries of a stored map. Nested entries, such as details the system recorded, are shown above the
 * field to read and are saved back exactly as they were, because the field itself can hold only text.
 *
 * Saving writes only what the person changed since the page was opened, so an entry recorded or removed elsewhere in
 * the meantime stays that way. When both changed the same entry the save is refused. A page that stays open after a
 * save must fill this field again, so the next save compares with what is stored now.
 *
 * Document Lifecycle, Privacy Center and Site Monitor each have a copy, because they share no package that could hold
 * it. KeyValueFieldStorageTest fails when the copies differ.
 */
final class RecordedDetailsKeyValue extends KeyValue
{
    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->formatStateUsing(static function (RecordedDetailsKeyValue $component): array {
            // Older Filament versions empty the field when its first entry is nested, so read the state before they do.
            $entries = self::entries($component->getRawState());
            $text = array_diff_key($entries, self::nested($entries));
            // Kept as one string, because a browser reorders the numeric keys of a map.
            $page = $component->getLivewire();
            data_set($page, $component->openedStatePath(), self::encode($text));

            return $text;
        });

        $this->dehydrateStateUsing(static function (RecordedDetailsKeyValue $component, mixed $state, ?Model $record): mixed {
            if (! $record instanceof Model) {
                return $state;
            }

            // Read again, because another process may have changed the details while the page was open. The lock holds
            // inside the page's transaction, so nothing can change them between this check and the save.
            $stored = $record->newQueryWithoutScopes()->whereKey($record->getKey())->lockForUpdate()->first()?->getAttribute($component->getName());

            return $component->hasUnsavedChanges() ? $component->mergeInto((array) $stored, (array) $state) : $stored;
        });

        $this->aboveContent(static function (RecordedDetailsKeyValue $component, ?Model $record): array {
            $nested = self::nested($record?->getAttribute($component->getName()));

            return $nested === [] ? [] : [
                __('capell-privacy-center::privacy.admin.fields.recorded_details'),
                ...array_map(
                    static fn (int|string $key, array $value): string => $key . ': ' . json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
                    array_keys($nested),
                    $nested,
                ),
            ];
        });
    }

    /** Where the page keeps the text entries as they were when it was filled. */
    public function openedStatePath(): string
    {
        return $this->getStatePath() . '_opened';
    }

    /** Whether the person changed an entry, or the order of the entries, since the page was filled. */
    public function hasUnsavedChanges(): bool
    {
        return self::encode(self::entries($this->getRawState())) !== data_get($this->getLivewire(), $this->openedStatePath());
    }

    /** @return array<array-key, mixed> */
    private static function entries(mixed $state): array
    {
        $state = (array) $state;
        $isRows = $state !== [] && array_is_list($state) && array_all($state, static fn (mixed $row): bool => is_array($row) && array_key_exists('key', $row) && array_key_exists('value', $row));

        return $isRows ? array_column($state, 'value', 'key') : $state;
    }

    /** @return array<array-key, array<array-key, mixed>> */
    private static function nested(mixed $state): array
    {
        return array_filter((array) $state, is_array(...));
    }

    private static function encode(mixed $value): string
    {
        return json_encode($value, JSON_THROW_ON_ERROR);
    }

    /**
     * @param  array<array-key, mixed>  $one
     * @param  array<array-key, mixed>  $other
     */
    private static function sameEntry(array $one, array $other, int|string $key): bool
    {
        return array_key_exists($key, $one) === array_key_exists($key, $other) && self::encode($one[$key] ?? null) === self::encode($other[$key] ?? null);
    }

    /** @return array<array-key, mixed>|null Null when the page was opened before this field kept its entries. */
    private function openedEntries(): ?array
    {
        $opened = data_get($this->getLivewire(), $this->openedStatePath());

        return is_string($opened) ? (array) json_decode($opened, true, flags: JSON_THROW_ON_ERROR) : null;
    }

    /**
     * @param  array<array-key, mixed>  $stored
     * @param  array<array-key, mixed>  $typed
     * @return array<array-key, mixed>
     */
    private function mergeInto(array $stored, array $typed): array
    {
        $opened = $this->openedEntries();
        // Without the opened entries nobody can tell who changed what, so any difference counts as a change by both.
        $known = $opened ?? array_diff_key($stored, self::nested($stored));
        $changed = array_filter(array_keys($typed + $known), static fn (int|string $key): bool => ! self::sameEntry($typed, $known, $key));
        $conflicts = array_filter($changed, static fn (int|string $key): bool => ($opened === null || ! self::sameEntry($stored, $opened, $key)) && ! self::sameEntry($stored, $typed, $key));

        if ($conflicts !== []) {
            throw ValidationException::withMessages([
                $this->getStatePath() => __('capell-privacy-center::privacy.admin.messages.details_changed_elsewhere', ['entries' => implode(', ', $conflicts)]),
            ]);
        }

        $changed = array_flip($changed);
        $kept = array_diff_key($stored, $changed);
        $saved = [];

        // Follow the order on the page, then add what was recorded elsewhere.
        foreach ($typed as $key => $value) {
            if (array_key_exists($key, $changed)) {
                $saved[$key] = $value;
            } elseif (array_key_exists($key, $kept)) {
                $saved[$key] = $kept[$key];
            }
        }

        return $saved + $kept;
    }
}
