{{--
    The same for every visitor, so it can be stored with the page. It stands at the end of the page, where it covers
    nothing; the consent runtime moves it into the theme's footer. Without scripts the link opens the page of its own.
--}}
<div
    class="privacy-consent-settings"
    data-privacy-consent-settings
>
    <style>
        .privacy-consent-settings {
            box-sizing: border-box;
            width: 100%;
            grid-column: 1 / -1;
            padding: 0.25rem 1rem;
            font-size: 0.875rem;
            text-align: center;
        }

        .privacy-consent-settings[data-placed] {
            width: auto;
            grid-column: auto;
            padding: 0;
            font-size: inherit;
            text-align: start;
        }

        .privacy-consent-settings[hidden] {
            display: none;
        }

        .privacy-consent-settings a {
            display: inline-flex;
            align-items: center;
            min-height: 2.75rem;
            color: inherit;
            text-decoration: underline;
            text-underline-offset: 0.2em;
        }

        .privacy-consent-settings a:focus-visible {
            outline: 3px solid currentColor;
            outline-offset: 2px;
        }

        .privacy-consent-dialog {
            --privacy-consent-bg: var(
                --foundation-surface-bg,
                var(--theme-surface, Canvas)
            );
            --privacy-consent-fg: var(
                --foundation-body-fg,
                var(--theme-foreground, CanvasText)
            );
            --privacy-consent-action: var(
                --foundation-primary-action,
                var(--theme-primary, CanvasText)
            );
            --privacy-consent-action-fg: var(
                --foundation-primary-action-fg,
                var(--theme-primary-contrast, Canvas)
            );
            box-sizing: border-box;
            width: min(36rem, calc(100vw - 2rem));
            max-height: calc(100dvh - 2rem);
            margin: auto;
            overflow-y: auto;
            border: 1px solid
                color-mix(in srgb, var(--privacy-consent-fg) 18%, transparent);
            border-radius: min(var(--foundation-radius, 0.5rem), 0.75rem);
            background: var(--privacy-consent-bg);
            color: var(--privacy-consent-fg);
            padding: 1.25rem;
            font-family: inherit;
            font-size: 1rem;
            line-height: 1.5;
            text-align: start;
        }

        .dark .privacy-consent-dialog {
            color-scheme: dark;
        }

        .privacy-consent-dialog::backdrop {
            background: rgb(0 0 0 / 0.5);
        }

        .privacy-consent-dialog__head {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 1rem;
        }

        .privacy-consent-dialog h2 {
            margin: 0;
            color: inherit;
            font: inherit;
            font-size: 1.25rem;
            font-weight: 700;
        }

        .privacy-consent-dialog p {
            margin: 0.75rem 0;
        }

        .privacy-consent-dialog label {
            display: grid;
            grid-template-columns: auto 1fr;
            gap: 0 0.75rem;
            padding-block: 0.625rem;
            cursor: pointer;
        }

        .privacy-consent-dialog label + label {
            border-top: 1px solid
                color-mix(in srgb, var(--privacy-consent-fg) 15%, transparent);
        }

        .privacy-consent-dialog input {
            width: 1.25rem;
            height: 1.25rem;
            margin: 0.125rem 0 0;
            accent-color: var(--privacy-consent-action);
        }

        .privacy-consent-dialog label span {
            grid-column: 2;
            font-size: 0.9375rem;
        }

        .privacy-consent-dialog button {
            min-height: 2.75rem;
            border: 1px solid var(--privacy-consent-action);
            border-radius: min(var(--foundation-radius, 0.375rem), 0.75rem);
            background: var(--privacy-consent-action);
            color: var(--privacy-consent-action-fg);
            padding: 0.5rem 1rem;
            font: inherit;
            font-weight: 600;
            cursor: pointer;
        }

        .privacy-consent-dialog button[data-quiet] {
            border-color: transparent;
            background: transparent;
            color: inherit;
            text-decoration: underline;
            text-underline-offset: 0.2em;
        }

        .privacy-consent-dialog :is(button, input):focus-visible {
            outline: 3px solid var(--privacy-consent-fg);
            outline-offset: 2px;
        }

        .privacy-consent-dialog__actions {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 0.75rem;
            margin-top: 1rem;
        }

        /* Accepting and refusing are always the same size, side by side. */
        .privacy-consent-dialog__actions button:first-child {
            grid-column: 1 / -1;
        }

        /* Text that is read out when it appears; there is nothing in it to use. */
        .privacy-consent-dialog [data-privacy-consent-withdrawn] {
            outline: none;
        }
    </style>
    <a
        href="{{ $preferencesUrl }}"
        data-privacy-consent-open
        >{{ __('capell-privacy-center::privacy.public.settings.link') }}</a
    >
</div>
<dialog
    class="privacy-consent-dialog"
    data-privacy-consent-dialog
    aria-labelledby="privacy-consent-dialog-title"
>
    <div class="privacy-consent-dialog__head">
        <h2 id="privacy-consent-dialog-title">
            {{ __('capell-privacy-center::privacy.public.settings.link') }}
        </h2>
        <button
            type="button"
            data-quiet
            data-privacy-consent-close
        >
            {{ __('capell-privacy-center::privacy.public.settings.close') }}
        </button>
    </div>
    <form data-privacy-consent-form>
        <p>{{ __('capell-privacy-center::privacy.public.preferences.intro') }}</p>
        @foreach ($categories as $category)
            <label>
                <input
                    type="checkbox"
                    value="{{ $category->value }}"
                />
                <strong>{{ $category->getLabel() }}</strong>
                <span>
                    {{ __('capell-privacy-center::privacy.public.categories.' . $category->value) }}
                </span>
            </label>
        @endforeach
        <p data-privacy-consent-signal hidden>
            {{ __('capell-privacy-center::privacy.public.settings.signal') }}
        </p>
        <p
            role="alert"
            data-privacy-consent-error
            hidden
        >
            {{ __('capell-privacy-center::privacy.public.settings.save_failed') }}
        </p>
        <div class="privacy-consent-dialog__actions">
            <button type="submit">
                {{ __('capell-privacy-center::privacy.public.settings.save') }}
            </button>
            <button
                type="submit"
                value="all"
            >
                {{ __('capell-privacy-center::privacy.public.banner.accept') }}
            </button>
            <button
                type="submit"
                value="none"
            >
                {{ __('capell-privacy-center::privacy.public.banner.reject') }}
            </button>
        </div>
    </form>
    <div
        data-privacy-consent-withdrawn
        tabindex="-1"
        hidden
    >
        <p>
            <strong
                >{{ __('capell-privacy-center::privacy.public.settings.withdrawn') }}</strong
            >
        </p>
        <p>{{ __('capell-privacy-center::privacy.public.settings.withdrawn_limits') }}</p>
    </div>
</dialog>
