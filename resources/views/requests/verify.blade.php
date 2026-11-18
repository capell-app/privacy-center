@php
    /** @var string|null $action */
    /** @var string|null $reference */
@endphp

<section
    class="privacy-request"
    data-privacy-request-verify
>
    @if ($action !== null)
        <h1>
            {{ __('capell-privacy-center::privacy.public.request_intake.verify.title') }}
        </h1>
        <p>{{ __('capell-privacy-center::privacy.public.request_intake.verify.intro') }}</p>
        <form
            method="POST"
            action="{{ $action }}"
        >
            @csrf
            <button type="submit">
                {{ __('capell-privacy-center::privacy.public.request_intake.verify.confirm') }}
            </button>
        </form>
    @elseif ($reference !== null)
        <h1>
            {{ __('capell-privacy-center::privacy.public.request_intake.verify.confirmed_title') }}
        </h1>
        <p role="status">{{ __('capell-privacy-center::privacy.public.request_intake.verify.confirmed', ['reference' => $reference]) }}</p>
    @else
        <h1>
            {{ __('capell-privacy-center::privacy.public.request_intake.verify.unavailable_title') }}
        </h1>
        <p role="alert">{{ __('capell-privacy-center::privacy.public.request_intake.verify.unavailable') }}</p>
        <p><a href="{{ route('capell-privacy-center.requests.show') }}">{{ __('capell-privacy-center::privacy.public.request_intake.verify.start_again') }}</a></p>
    @endif
</section>
