{{-- Rendered hidden on every page; the consent runtime shows it until the visitor chooses under the current policy. --}}
<aside
    class="privacy-consent-banner"
    data-privacy-consent-banner
    aria-label="{{ __('capell-privacy-center::privacy.public.banner.label') }}"
    hidden
>
    <p>{{ __('capell-privacy-center::privacy.public.banner.copy') }}</p>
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
        <a href="{{ route('capell-privacy-center.consent.show') }}">
            {{ __('capell-privacy-center::privacy.public.banner.manage') }}
        </a>
    </div>
</aside>
