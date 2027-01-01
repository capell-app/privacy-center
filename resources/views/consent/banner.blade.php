{{-- Rendered hidden on every page; the consent runtime shows it until the visitor chooses under the current policy. --}}
<aside
    class="privacy-consent-banner"
    data-privacy-consent-banner
    aria-label="{{ __('capell-privacy-center::privacy.public.banner.label') }}"
    hidden
>
    {{--
        The banner styles itself: no theme is required to know it exists. It takes the colours of the site where the
        site names them, light and dark, and otherwise those of the browser. Accepting and refusing look the same.
    --}}
    <style>
        .privacy-consent-banner {
            --privacy-consent-bg: var(
                --foundation-surface-bg,
                var(--theme-surface, Canvas)
            );
            --privacy-consent-fg: var(
                --foundation-body-fg,
                var(--theme-foreground, CanvasText)
            );
            --privacy-consent-border: var(
                --foundation-border,
                color-mix(in srgb, var(--privacy-consent-fg) 18%, transparent)
            );
            --privacy-consent-action: var(
                --foundation-primary-action,
                var(--theme-primary, CanvasText)
            );
            --privacy-consent-action-fg: var(
                --foundation-primary-action-fg,
                var(--theme-primary-contrast, Canvas)
            );
            position: fixed;
            inset-inline: 0;
            bottom: 0;
            z-index: 60;
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: center;
            gap: 0.75rem 2rem;
            border-top: 1px solid var(--privacy-consent-border);
            background: var(--privacy-consent-bg);
            box-shadow: 0 -0.5rem 1.5rem rgb(0 0 0 / 0.12);
            color: var(--privacy-consent-fg);
            padding: 1rem 1.25rem;
            padding-bottom: max(1rem, env(safe-area-inset-bottom));
            font-family: inherit;
            font-size: 0.9375rem;
            line-height: 1.5;
        }

        .dark .privacy-consent-banner {
            color-scheme: dark;
        }

        .privacy-consent-banner[hidden] {
            display: none;
        }

        .privacy-consent-banner p {
            flex: 1 1 24rem;
            max-width: 44rem;
            margin: 0;
        }

        .privacy-consent-banner p[data-privacy-consent-error] {
            flex-basis: 100%;
            order: 1;
            max-width: none;
            font-weight: 600;
            text-align: center;
        }

        .privacy-consent-banner__actions {
            display: grid;
            grid-template-columns: repeat(2, minmax(9.5rem, 1fr)) auto;
            align-items: center;
            gap: 0.5rem 0.75rem;
        }

        .privacy-consent-banner__actions button {
            min-height: 2.75rem;
            border: 1px solid var(--privacy-consent-action);
            border-radius: min(var(--foundation-radius, 0.375rem), 0.75rem);
            background: var(--privacy-consent-action);
            color: var(--privacy-consent-action-fg);
            padding: 0.5rem 1rem;
            font: inherit;
            font-weight: 600;
            line-height: 1.25;
            cursor: pointer;
        }

        .privacy-consent-banner__actions a {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-height: 2.75rem;
            padding-inline: 0.5rem;
            color: inherit;
            text-decoration: underline;
            text-underline-offset: 0.2em;
        }

        .privacy-consent-banner__actions button:hover {
            opacity: 0.88;
        }

        .privacy-consent-banner__actions a:hover {
            text-decoration-thickness: 2px;
        }

        .privacy-consent-banner__actions button:focus-visible,
        .privacy-consent-banner__actions a:focus-visible {
            outline: 3px solid var(--privacy-consent-fg);
            outline-offset: 2px;
        }
        @media(max-width: 40rem)
        {
                   .privacy-consent-banner {
                       gap: 0.625rem;
                       padding: 0.75rem 1rem;
                       padding-bottom: max(0.25rem, env(safe-area-inset-bottom));
                       font-size: 0.875rem;
                       line-height: 1.4;
                   }

                   .privacy-consent-banner p {
                       flex-basis: 100%;
                   }

                   .privacy-consent-banner p[data-privacy-consent-error] {
                       order: 0;
                       text-align: start;
                   }

                   .privacy-consent-banner__actions {
                       flex: 1 1 100%;
                       grid-template-columns: repeat(2, minmax(0, 1fr));
                       row-gap: 0;
                   }

                   .privacy-consent-banner__actions button {
                       padding-inline: 0.5rem;
                   }

                   .privacy-consent-banner__actions a {
                       grid-column: 1 / -1;
                   }
               }
    </style>
    <p>{{ __('capell-privacy-center::privacy.public.banner.copy') }}</p>
    <p
        role="alert"
        data-privacy-consent-error
        hidden
    >
        {{ __('capell-privacy-center::privacy.public.banner.save_failed') }}
    </p>
    <div class="privacy-consent-banner__actions">
        <button
            type="button"
            data-privacy-consent-accept
        >
            {{ __('capell-privacy-center::privacy.public.banner.accept') }}
        </button>
        <button
            type="button"
            data-privacy-consent-reject
        >
            {{ __('capell-privacy-center::privacy.public.banner.reject') }}
        </button>
        <a
            href="{{ $preferencesUrl ?? route('capell-privacy-center.consent.show', absolute: false) }}"
        >
            {{ __('capell-privacy-center::privacy.public.banner.manage') }}
        </a>
    </div>
</aside>
