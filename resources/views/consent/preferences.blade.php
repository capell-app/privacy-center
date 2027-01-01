@php
    use Capell\PrivacyCenter\Enums\CookieCategory;

    /** @var array<int, CookieCategory> $categories */
    /** @var array<int, CookieCategory> $granted */
    /** @var bool $policyChanged */
    /** @var array<int, CookieCategory> $refusedBySignal */
    /** @var string|null $siteReference */
    /** @var string|null $siteUnresolved */
@endphp

@extendsFirst(['capell::visitor-page', 'capell-privacy-center::layouts.plain'])

@section('visitor_title', __('capell-privacy-center::privacy.public.preferences.title'))

@section('visitor_content')
    <h1>{{ __('capell-privacy-center::privacy.public.preferences.title') }}</h1>
    <p>{{ __('capell-privacy-center::privacy.public.preferences.intro') }}</p>

    @if (session('capell_privacy_center_consent_saved') === true)
        <p class="capell-visitor-page__box" role="status">{{ __('capell-privacy-center::privacy.public.preferences.saved') }}</p>
    @elseif ($policyChanged)
        <p class="capell-visitor-page__box" role="status">{{ __('capell-privacy-center::privacy.public.preferences.policy_changed') }}</p>
    @endif

    @if ($errors->any() || $siteUnresolved !== null)
        <div
            class="capell-visitor-page__box capell-visitor-page__error"
            role="alert"
        >
            @if ($siteUnresolved !== null)
                <p>{{ $siteUnresolved }}</p>
            @endif
            @foreach ($errors->all() as $message)
                <p>{{ $message }}</p>
            @endforeach
        </div>
    @endif

    @if ($refusedBySignal !== [])
        <p>{{ __('capell-privacy-center::privacy.public.preferences.opt_out_signal', ['categories' => implode(', ', array_map(static fn (CookieCategory $category): string => $category->getLabel(), $refusedBySignal))]) }}</p>
    @endif

    <form
        method="POST"
        action="{{ route('capell-privacy-center.consent.store') }}"
    >
        @csrf
        @if ($siteReference !== null)
            <input
                type="hidden"
                name="site"
                value="{{ $siteReference }}"
            />
        @endif

        @foreach ($categories as $category)
            @php($blockedBySignal = in_array($category, $refusedBySignal, true))
            <label class="capell-visitor-page__choice">
                <input
                    type="checkbox"
                    name="categories[]"
                    value="{{ $category->value }}"
                    @checked($category === CookieCategory::Essential || (! $blockedBySignal && in_array($category, $granted, true)))
                    @disabled($category === CookieCategory::Essential || $blockedBySignal)
                />
                <strong>{{ $category->getLabel() }}</strong>
                <span>
                    {{ __('capell-privacy-center::privacy.public.categories.' . $category->value) }}
                </span>
            </label>
        @endforeach

        <button type="submit">
            {{ __('capell-privacy-center::privacy.public.preferences.save') }}
        </button>
    </form>
@endsection
