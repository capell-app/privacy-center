{{-- Rendered hidden on every page; the consent runtime shows it until the visitor chooses under the current policy. --}}
<aside
    class="privacy-consent-banner"
    data-privacy-consent-banner
    aria-label="{{ __('capell-privacy-center::privacy.public.banner.label') }}"
    hidden
>
    {{-- The banner styles itself: no theme is required to know it exists. --}}
    <style>
        .privacy-consent-banner {
            --privacy-consent-bg: color-mix(in srgb, Canvas 94%, CanvasText 6%);
            --privacy-consent-fg: CanvasText;
            --privacy-consent-border: color-mix(in srgb, CanvasText 18%, transparent);
            --privacy-consent-accent: var(--theme-primary, var(--foundation-primary-action, CanvasText));
            --privacy-consent-accent-fg: var(--theme-primary-contrast, Canvas);
            position: fixed;
            inset-inline: 0;
            bottom: 0;
            z-index: 60;
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: center;
            gap: 0.75rem 1.5rem;
            border-top: 1px solid var(--privacy-consent-border);
            background: var(--privacy-consent-bg);
            color: var(--privacy-consent-fg);
            padding: 1rem 1.25rem;
            font-family: ui-sans-serif, system-ui, -apple-system, 'Segoe UI', sans-serif;
            font-size: 0.875rem;
            line-height: 1.5;
        }

        .privacy-consent-banner[hidden] {
            display: none;
        }

        .privacy-consent-banner p {
            flex: 1 1 24rem;
            max-width: 46rem;
            margin: 0;
        }

        .privacy-consent-banner__actions {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 0.5rem;
        }

        .privacy-consent-banner__actions button,
        .privacy-consent-banner__actions a {
            display: inline-flex;
            align-items: center;
            min-height: 2.75rem;
            border: 1px solid var(--privacy-consent-border);
            border-radius: 0.25rem;
            background: transparent;
            color: inherit;
            padding: 0.5rem 0.85rem;
            font: inherit;
            font-weight: 600;
            text-decoration: none;
            cursor: pointer;
        }

        .privacy-consent-banner__actions [data-privacy-consent-accept] {
            border-color: var(--privacy-consent-accent);
            background: var(--privacy-consent-accent);
            color: var(--privacy-consent-accent-fg);
        }

        .privacy-consent-banner__actions button:hover,
        .privacy-consent-banner__actions a:hover {
            border-color: currentColor;
        }

        .privacy-consent-banner__actions button:focus-visible,
        .privacy-consent-banner__actions a:focus-visible {
            outline: 3px solid color-mix(in srgb, var(--privacy-consent-accent) 45%, transparent);
            outline-offset: 2px;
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
