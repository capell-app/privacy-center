<?php

declare(strict_types=1);

namespace Capell\PrivacyCenter\Filament\Extenders;

use Capell\Admin\Support\Schemas\AbstractSiteSchemaExtender;
use Capell\PrivacyCenter\Support\PrivacyOverdueRecipients;
use Capell\PrivacyCenter\Support\PrivacyRequestIntake;
use Closure;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Schema;
use Override;

/**
 * Lets site editors open the public privacy-request form for their site. The toggle is saved
 * in the site's meta, next to the other online-presence details.
 */
final class PrivacyCenterSiteSchemaExtender extends AbstractSiteSchemaExtender
{
    #[Override]
    public function extendSiteMetaDetailsComponents(Schema $schema, array $components): array
    {
        $components[] = Toggle::make(PrivacyRequestIntake::SITE_META_KEY)
            ->label(__('capell-privacy-center::privacy.admin.request_intake.label'))
            ->helperText(static fn (): string => (string) (PrivacyRequestIntake::enabledGlobally()
                ? __('capell-privacy-center::privacy.admin.request_intake.help')
                : __('capell-privacy-center::privacy.admin.request_intake.help_disabled')))
            ->default(false);

        $components[] = Textarea::make(PrivacyOverdueRecipients::SITE_META_KEY)
            ->label(__('capell-privacy-center::privacy.admin.overdue_alerts.label'))
            ->helperText(__('capell-privacy-center::privacy.admin.overdue_alerts.help'))
            ->rows(2)
            ->rule(static fn (): Closure => static function (string $attribute, mixed $value, Closure $fail): void {
                $entries = is_string($value) ? array_filter(preg_split('/[,;\s]+/', $value) ?: []) : [];

                if (array_any($entries, static fn (string $entry): bool => filter_var($entry, FILTER_VALIDATE_EMAIL) === false)
                    || count(array_unique(array_map(mb_strtolower(...), $entries))) > PrivacyOverdueRecipients::MAX_RECIPIENTS) {
                    $fail((string) __('capell-privacy-center::privacy.admin.overdue_alerts.invalid'));
                }
            });

        return $components;
    }
}
