<?php

declare(strict_types=1);

namespace Capell\PrivacyCenter\Filament\Components;

use Capell\Admin\Filament\Resources\Sites\SiteResource;
use Capell\Core\Models\Site;
use Capell\Core\Models\SiteDomain;
use Capell\PrivacyCenter\Support\PrivacyCenterSiteScope;
use Capell\PrivacyCenter\Support\PrivacyRequestIntake;
use Filament\Actions\Action;
use Filament\Schemas\Components\Callout;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Collection;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Js;

/**
 * Says above the privacy requests whether visitors can send one at all: where the form is, or
 * what keeps it switched off and where it is switched on. It names only the reader's own sites.
 */
final class RequestFormNotice
{
    /** What the server needs; the config file of this package reads it. */
    private const string SERVER_SETTING = 'CAPELL_PRIVACY_CENTER_REQUEST_INTAKE=true';

    public static function make(): Callout
    {
        $sites = Site::query()
            ->whereKey(array_keys(PrivacyCenterSiteScope::siteOptions()))
            ->with('siteDomains')
            ->orderBy('name')
            ->get();
        $on = $sites->filter(PrivacyRequestIntake::switchedOnBy(...));
        $off = $sites->reject(PrivacyRequestIntake::switchedOnBy(...));

        $notice = PrivacyRequestIntake::enabledGlobally() && $on->isNotEmpty()
            ? self::open($on, $off)
            : self::closed($off, $sites->count());

        return $notice
            ->key('requestFormNotice')
            ->visible($sites->isNotEmpty())
            ->columnSpanFull();
    }

    /**
     * @param  Collection<int, Site>  $on
     * @param  Collection<int, Site>  $off
     */
    private static function open(Collection $on, Collection $off): Callout
    {
        $addresses = $on
            ->mapWithKeys(static fn (Site $site): array => [$site->id => self::address($site)])
            ->filter();
        $links = $addresses->map(static fn (string $address): string => sprintf(
            '<a href="%1$s" target="_blank" rel="noopener" class="underline" style="overflow-wrap: anywhere">%1$s</a>',
            e($address),
        ));

        $lines = [match ($links->count()) {
            0 => e(self::text('on_without_address')),
            1 => __('capell-privacy-center::privacy.admin.request_form.on', ['address' => $links->implode('')]),
            default => e(self::text('on_several')) . '<br>' . $links->implode('<br>'),
        }];

        if ($off->isNotEmpty()) {
            $lines[] = e(self::text('off_elsewhere', ['sites' => $off->pluck('name')->implode(', ')]));
        }

        return Callout::make(self::text('on_title'))
            ->description(new HtmlString(implode('<br>', $lines)))
            ->icon(Heroicon::OutlinedInformationCircle)
            ->actions($addresses
                ->map(static fn (string $address, int $id): Action => self::copy(
                    $address,
                    $id,
                    $addresses->count() > 1 ? $on->firstWhere('id', $id)?->name : null,
                ))
                ->values()
                ->all());
    }

    /** @param  Collection<int, Site>  $off */
    private static function closed(Collection $off, int $siteCount): Callout
    {
        $steps = [];

        if (! PrivacyRequestIntake::enabledGlobally()) {
            $steps[] = ['text' => self::text('step_server'), 'setting' => self::SERVER_SETTING];
        }

        if ($off->isNotEmpty()) {
            $steps[] = [
                'text' => self::text($siteCount === 1 ? 'step_site' : 'step_sites', [
                    'switch' => (string) __('capell-privacy-center::privacy.admin.request_intake.label'),
                    'tab' => (string) __('capell-admin::generic.contact'),
                ]),
                ...self::wayToSettings($off),
            ];
        }

        return Callout::make(self::text('off_title'))
            ->description(new HtmlString(view('capell-privacy-center::filament.request-form-steps', [
                'steps' => $steps,
                'copy' => self::copyScript(...),
            ])->render()))
            ->warning();
    }

    /**
     * @param  Collection<int, Site>  $off
     * @return array{url?: string, button?: string}
     */
    private static function wayToSettings(Collection $off): array
    {
        $editable = $off->filter(static fn (Site $site): bool => SiteResource::canEdit($site));

        if ($editable->isEmpty()) {
            return [];
        }

        return $off->count() === 1
            ? ['url' => SiteResource::getUrl('edit', ['record' => $editable->firstOrFail()]), 'button' => self::text('open_site')]
            : ['url' => SiteResource::getUrl(), 'button' => self::text('open_sites')];
    }

    private static function copy(string $address, int $siteId, ?string $siteName): Action
    {
        return Action::make('copy_address_' . $siteId)
            ->label($siteName === null ? self::text('copy') : self::text('copy_for', ['site' => $siteName]))
            ->icon(Heroicon::OutlinedClipboardDocument)
            ->button()
            ->color('gray')
            ->alpineClickHandler(self::copyScript($address));
    }

    private static function copyScript(string $words): string
    {
        return sprintf(
            'window.navigator.clipboard.writeText(%s).then(() => $tooltip(%s, { theme: $store.theme, timeout: 2000 }))',
            Js::from($words),
            Js::from(self::text('copied')),
        );
    }

    /** The form answers on the domain itself, so a site that lives only below a path has no address for it. */
    private static function address(Site $site): ?string
    {
        $domain = $site->siteDomains
            ->filter(static fn (SiteDomain $domain): bool => $domain->status && in_array($domain->path, [null, '', '/'], true))
            ->sortByDesc('default')
            ->first();

        return $domain instanceof SiteDomain
            ? $domain->root_url . route('capell-privacy-center.requests.show', absolute: false)
            : null;
    }

    /** @param  array<string, string>  $replace */
    private static function text(string $key, array $replace = []): string
    {
        return (string) __('capell-privacy-center::privacy.admin.request_form.' . $key, $replace);
    }
}
