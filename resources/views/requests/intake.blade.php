@php
    use Capell\PrivacyCenter\Enums\PrivacyRequestType;

    /** @var array<int, PrivacyRequestType> $types */
    /** @var bool $submitted */
    /** @var int $hours */
    /** @var string $honeypot */
@endphp

<section
    class="privacy-request"
    data-privacy-request
>
    <h1>
        {{ __('capell-privacy-center::privacy.public.request_intake.title') }}
    </h1>
    <p>{{ __('capell-privacy-center::privacy.public.request_intake.intro') }}</p>

    @if ($submitted)
        <p role="status">{{ __('capell-privacy-center::privacy.public.request_intake.submitted', ['hours' => $hours]) }}</p>
    @endif

    <form
        method="POST"
        action="{{ route('capell-privacy-center.requests.store') }}"
        novalidate
    >
        @csrf

        <fieldset
            @error('type') aria-describedby="privacy-request-type-error" @enderror
        >
            <legend>
                {{ __('capell-privacy-center::privacy.public.request_intake.type_label') }}
            </legend>
            @foreach ($types as $type)
                <label>
                    <input
                        type="radio"
                        name="type"
                        value="{{ $type->value }}"
                        required
                        @checked(old('type') === $type->value)
                    />
                    <span
                        >{{ __('capell-privacy-center::privacy.public.request_intake.types.' . $type->value) }}</span
                    >
                </label>
            @endforeach
            @error('type')
                <p id="privacy-request-type-error" role="alert">{{ __('capell-privacy-center::privacy.public.request_intake.errors.type') }}</p>
            @enderror
        </fieldset>

        <label
            for="privacy-request-email"
            >{{ __('capell-privacy-center::privacy.public.request_intake.email_label') }}</label
        >
        <p id="privacy-request-email-help">{{ __('capell-privacy-center::privacy.public.request_intake.email_help') }}</p>
        <input
            id="privacy-request-email"
            type="email"
            name="email"
            autocomplete="email"
            required
            maxlength="254"
            value="{{ old('email') }}"
            aria-describedby="privacy-request-email-help @error('email') privacy-request-email-error @enderror"
            @error('email') aria-invalid="true" @enderror
        />
        @error('email')
            <p id="privacy-request-email-error" role="alert">{{ __('capell-privacy-center::privacy.public.request_intake.errors.email') }}</p>
        @enderror

        <div
            aria-hidden="true"
            style="position: absolute; left: -10000px; width: 1px; height: 1px; overflow: hidden"
        >
            <label
                for="privacy-request-{{ $honeypot }}"
                >{{ __('capell-privacy-center::privacy.public.request_intake.honeypot_label') }}</label
            >
            <input
                id="privacy-request-{{ $honeypot }}"
                type="text"
                name="{{ $honeypot }}"
                tabindex="-1"
                autocomplete="off"
                value=""
            />
        </div>

        <button type="submit">
            {{ __('capell-privacy-center::privacy.public.request_intake.submit') }}
        </button>
    </form>
</section>
