@php
    use Capell\PrivacyCenter\Enums\CookieCategory;

    /** @var array<int, CookieCategory> $categories */
    /** @var array<int, CookieCategory> $granted */
    /** @var bool $policyChanged */
    /** @var array<int, CookieCategory> $refusedBySignal */
@endphp

<section
    class="privacy-consent"
    data-privacy-consent
>
    <h1>{{ __('capell-privacy-center::privacy.public.preferences.title') }}</h1>
    <p>{{ __('capell-privacy-center::privacy.public.preferences.intro') }}</p>

    @if (session('capell_privacy_center_consent_saved') === true)
        <p role="status">{{ __('capell-privacy-center::privacy.public.preferences.saved') }}</p>
    @elseif ($policyChanged)
        <p role="status">{{ __('capell-privacy-center::privacy.public.preferences.policy_changed') }}</p>
    @endif

    @if ($refusedBySignal !== [])
        <p>{{ __('capell-privacy-center::privacy.public.preferences.opt_out_signal', ['categories' => implode(', ', array_map(static fn (CookieCategory $category): string => $category->getLabel(), $refusedBySignal))]) }}</p>
    @endif

    <form
        method="POST"
        action="{{ route('capell-privacy-center.consent.store') }}"
    >
        @csrf

        @foreach ($categories as $category)
            @php($blockedBySignal = in_array($category, $refusedBySignal, true))
            <label>
                <input
                    type="checkbox"
                    name="categories[]"
                    value="{{ $category->value }}"
                    @checked($category === CookieCategory::Essential || (! $blockedBySignal && in_array($category, $granted, true)))
                    @disabled($category === CookieCategory::Essential || $blockedBySignal)
                />
                <span>{{ $category->getLabel() }}</span>
                <span>
                    {{ __('capell-privacy-center::privacy.public.categories.' . $category->value) }}
                </span>
            </label>
        @endforeach

        <button type="submit">
            {{ __('capell-privacy-center::privacy.public.preferences.save') }}
        </button>
    </form>
</section>
