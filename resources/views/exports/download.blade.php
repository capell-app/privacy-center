@php
    /** @var string|null $action */
@endphp

@extendsFirst(['capell::visitor-page', 'capell-privacy-center::layouts.plain'])

@section('visitor_title', $action !== null ? __('capell-privacy-center::privacy.public.export_download.title') : __('capell-privacy-center::privacy.public.export_download.unavailable_title'))

@section('visitor_content')
    @if ($action !== null)
        <h1>
            {{ __('capell-privacy-center::privacy.public.export_download.title') }}
        </h1>
        <p>{{ __('capell-privacy-center::privacy.public.export_download.intro') }}</p>
        <form
            method="POST"
            action="{{ $action }}"
        >
            @csrf
            <button type="submit">
                {{ __('capell-privacy-center::privacy.public.export_download.confirm') }}
            </button>
        </form>
    @else
        <h1>
            {{ __('capell-privacy-center::privacy.public.export_download.unavailable_title') }}
        </h1>
        <p class="capell-visitor-page__box" role="alert">{{ __('capell-privacy-center::privacy.public.export_download.unavailable') }}</p>
    @endif
@endsection
