<?php

declare(strict_types=1);

namespace Capell\PrivacyCenter\Filament\Resources\ConsentRecords;

use BackedEnum;
use Capell\Core\Facades\CapellCore;
use Capell\PrivacyCenter\Enums\ConsentDecision;
use Capell\PrivacyCenter\Enums\CookieCategory;
use Capell\PrivacyCenter\Filament\Clusters\PrivacyCenterCluster;
use Capell\PrivacyCenter\Filament\Components\SiteColumn;
use Capell\PrivacyCenter\Filament\Forms\Components\RecordedDetailsKeyValue;
use Capell\PrivacyCenter\Filament\Resources\ConsentRecords\Pages\ListConsentRecords;
use Capell\PrivacyCenter\Models\ConsentRecord;
use Capell\PrivacyCenter\Providers\PrivacyCenterServiceProvider;
use Capell\PrivacyCenter\Support\PrivacyCenterSiteScope;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Override;

final class ConsentRecordResource extends Resource
{
    protected static ?string $cluster = PrivacyCenterCluster::class;

    protected static ?string $slug = 'consent-records';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCheckCircle;

    /**
     * @return Builder<Model>
     */
    #[Override]
    public static function getEloquentQuery(): Builder
    {
        return PrivacyCenterSiteScope::apply(parent::getEloquentQuery(), includeShared: false);
    }

    #[Override]
    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('site_id')->helperText(__('capell-privacy-center::helpers.ConsentRecordResource.site_id'))->label(__('capell-privacy-center::privacy.admin.fields.site_id'))->numeric()->disabled(),
            TextInput::make('subject_type')->helperText(__('capell-privacy-center::helpers.ConsentRecordResource.subject_type'))->label(__('capell-privacy-center::privacy.admin.fields.subject_type'))->disabled(),
            TextInput::make('subject_id')->helperText(__('capell-privacy-center::helpers.ConsentRecordResource.subject_id'))->label(__('capell-privacy-center::privacy.admin.fields.subject_id'))->disabled(),
            TextInput::make('policy_version')->helperText(__('capell-privacy-center::helpers.ConsentRecordResource.policy_version'))->label(__('capell-privacy-center::privacy.admin.fields.policy_version'))->disabled(),
            Select::make('category')->helperText(__('capell-privacy-center::helpers.ConsentRecordResource.category'))->label(__('capell-privacy-center::privacy.admin.fields.category'))->options(self::categoryOptions())->disabled(),
            Select::make('decision')->helperText(__('capell-privacy-center::helpers.ConsentRecordResource.decision'))->label(__('capell-privacy-center::privacy.admin.fields.decision'))->options(self::decisionOptions())->disabled(),
            TextInput::make('jurisdiction')->helperText(__('capell-privacy-center::helpers.ConsentRecordResource.jurisdiction'))->label(__('capell-privacy-center::privacy.admin.fields.jurisdiction'))->disabled(),
            DateTimePicker::make('decided_at')->label(__('capell-privacy-center::privacy.admin.fields.decided_at'))->disabled(),
            DateTimePicker::make('expires_at')->label(__('capell-privacy-center::privacy.admin.fields.expires_at'))->disabled(),
            DateTimePicker::make('revoked_at')->label(__('capell-privacy-center::privacy.admin.fields.revoked_at'))->disabled(),
            RecordedDetailsKeyValue::make('metadata')->helperText(__('capell-privacy-center::helpers.ConsentRecordResource.metadata'))->label(__('capell-privacy-center::privacy.admin.fields.metadata'))->disabled()->columnSpanFull(),
        ]);
    }

    #[Override]
    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('category')->label(__('capell-privacy-center::privacy.admin.fields.category'))->badge()->sortable(),
                SiteColumn::make(),
                TextColumn::make('decision')->label(__('capell-privacy-center::privacy.admin.fields.decision'))->badge()->sortable(),
                TextColumn::make('policy_version')->label(__('capell-privacy-center::privacy.admin.fields.policy_version'))->toggleable(),
                TextColumn::make('jurisdiction')->label(__('capell-privacy-center::privacy.admin.fields.jurisdiction'))->toggleable(),
                TextColumn::make('decided_at')->label(__('capell-privacy-center::privacy.admin.fields.decided_at'))->dateTime()->sortable(),
                TextColumn::make('expires_at')->label(__('capell-privacy-center::privacy.admin.fields.expires_at'))->dateTime()->toggleable(),
            ])
            ->filters([
                SelectFilter::make('category')
                    ->label(__('capell-privacy-center::privacy.admin.fields.category'))
                    ->options(self::categoryOptions()),
                SelectFilter::make('decision')
                    ->label(__('capell-privacy-center::privacy.admin.fields.decision'))
                    ->options(self::decisionOptions()),
                SelectFilter::make('jurisdiction')
                    ->label(__('capell-privacy-center::privacy.admin.fields.jurisdiction'))
                    ->options(fn (): array => self::jurisdictionOptions()),
            ]);
    }

    #[Override]
    public static function getModel(): string
    {
        return ConsentRecord::class;
    }

    #[Override]
    public static function getNavigationLabel(): string
    {
        return __('capell-privacy-center::privacy.admin.resources.consent_records');
    }

    #[Override]
    public static function shouldRegisterNavigation(): bool
    {
        return CapellCore::isPackageInstalled(PrivacyCenterServiceProvider::$packageName);
    }

    /**
     * @return array<string, string>
     */
    #[Override]
    public static function getPages(): array
    {
        return ['index' => ListConsentRecords::route('/')];
    }

    /**
     * @return array<string, string>
     */
    private static function categoryOptions(): array
    {
        return collect(CookieCategory::cases())->mapWithKeys(fn (CookieCategory $category): array => [$category->value => $category->getLabel()])->all();
    }

    /**
     * @return array<string, string>
     */
    private static function decisionOptions(): array
    {
        return collect(ConsentDecision::cases())->mapWithKeys(fn (ConsentDecision $decision): array => [$decision->value => $decision->getLabel()])->all();
    }

    /**
     * @return array<string, string>
     */
    private static function jurisdictionOptions(): array
    {
        /** @var array<string, string> $options */
        $options = PrivacyCenterSiteScope::apply(ConsentRecord::query())
            ->whereNotNull('jurisdiction')
            ->where('jurisdiction', '!=', '')
            ->distinct()
            ->orderBy('jurisdiction')
            ->pluck('jurisdiction', 'jurisdiction')
            ->all();

        return $options;
    }
}
