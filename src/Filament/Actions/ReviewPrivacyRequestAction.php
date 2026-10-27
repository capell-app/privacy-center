<?php

declare(strict_types=1);

namespace Capell\PrivacyCenter\Filament\Actions;

use Capell\PrivacyCenter\Actions\BuildPrivacyRequestReviewAction;
use Capell\PrivacyCenter\Actions\SubmitPrivacyRequestReviewAction;
use Capell\PrivacyCenter\Data\PrivacyReviewDecisionData;
use Capell\PrivacyCenter\Data\PrivacyReviewItemData;
use Capell\PrivacyCenter\Enums\PrivacyRequestStatus;
use Capell\PrivacyCenter\Enums\PrivacyReviewResolution;
use Capell\PrivacyCenter\Models\PrivacyRequest;
use Filament\Actions\Action;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Utilities\Get;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Override;

final class ReviewPrivacyRequestAction extends Action
{
    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->name('review_candidates')
            ->label(__('capell-privacy-center::review.title'))
            ->icon('heroicon-o-shield-check')
            ->visible(fn (PrivacyRequest $record): bool => Gate::allows('review', $record))
            ->modalContent(fn (PrivacyRequest $record): View => view('capell-privacy-center::filament.review-candidates', [
                'items' => BuildPrivacyRequestReviewAction::run($record),
            ]))
            ->modalSubmitAction(fn (Action $action, PrivacyRequest $record): Action => $action->disabled($record->status !== PrivacyRequestStatus::Processing))
            ->schema([
                Select::make('candidate_id')->label(__('capell-privacy-center::review.candidate'))
                    ->options(fn (PrivacyRequest $record): array => collect(BuildPrivacyRequestReviewAction::run($record))
                        ->filter(fn (PrivacyReviewItemData $item): bool => $item->resolutions !== [])
                        ->mapWithKeys(fn (PrivacyReviewItemData $item): array => [$item->id => '#' . $item->id . ' ' . $item->contributor . ' ' . $item->candidateType . ':' . $item->candidateId])->all())
                    ->live()->required(),
                Select::make('resolution')->label(__('capell-privacy-center::review.decision'))
                    ->options(function (PrivacyRequest $record, Get $get): array {
                        $selectedId = $get('candidate_id');
                        if (! is_int($selectedId) && (! is_string($selectedId) || ! ctype_digit($selectedId))) {
                            return [];
                        }

                        $candidate = collect(BuildPrivacyRequestReviewAction::run($record))->first(fn (PrivacyReviewItemData $item): bool => $item->id === (int) $selectedId);

                        return collect($candidate->resolutions ?? [])
                            ->mapWithKeys(fn (string $resolution): array => [$resolution => __('capell-privacy-center::review.' . $resolution)])->all();
                    })->helperText(__('capell-privacy-center::review.decision_help'))->required(),
                TextInput::make('case_reference')->label(__('capell-privacy-center::review.case_reference'))
                    ->helperText(__('capell-privacy-center::review.case_help'))
                    ->required()->maxLength(500)->regex('/\A[A-Za-z0-9][A-Za-z0-9._:\/#-]{0,499}\z/'),
                Checkbox::make('confirmed')->label(__('capell-privacy-center::review.confirmed'))->accepted()->required(),
            ])
            ->action(function (PrivacyRequest $record, array $data): void {
                SubmitPrivacyRequestReviewAction::run($record, new PrivacyReviewDecisionData(
                    candidateId: (int) ($data['candidate_id'] ?? 0),
                    resolution: PrivacyReviewResolution::tryFrom((string) ($data['resolution'] ?? '')) ?? PrivacyReviewResolution::Linked,
                    caseReference: (string) ($data['case_reference'] ?? ''),
                    confirmed: ($data['confirmed'] ?? false) === true,
                ));
                Notification::make()->title(__('capell-privacy-center::review.saved'))->success()->send();
            });
    }
}
