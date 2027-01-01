{{-- What switches the request form on. Each step has what it needs beside it: a setting to copy, or the way there. --}}
<ol
    style="
        display: grid;
        gap: 1rem;
        margin: 0.25rem 0 0;
        padding: 0;
        list-style: none;
    "
>
    @foreach ($steps as $step)
        <li style="display: flex; align-items: baseline; gap: 0.5rem">
            @if (count($steps) > 1)
                <span
                    aria-hidden="true"
                    style="min-width: 1rem"
                    >{{ $loop->iteration }}.</span
                >
            @endif

            <div
                style="
                    display: flex;
                    flex: 1;
                    flex-wrap: wrap;
                    align-items: center;
                    gap: 0.5rem 0.75rem;
                    min-width: 0;
                "
            >
                <span>{{ $step['text'] }}</span>

                @isset($step['setting'])
                    <div
                        style="
                            display: flex;
                            flex-basis: 100%;
                            flex-wrap: wrap;
                            align-items: center;
                            gap: 0.5rem 0.75rem;
                        "
                    >
                        <code
                            style="
                                max-width: 100%;
                                overflow-x: auto;
                                white-space: nowrap;
                                font-family: ui-monospace, Menlo, Consolas, monospace;
                                font-size: clamp(0.625rem, 2.75vw, 0.8125rem);
                            "
                            >{{ $step['setting'] }}</code
                        >
                        <x-filament::button
                            color="gray"
                            size="sm"
                            icon="heroicon-o-clipboard-document"
                            x-on:click="{!! $copy($step['setting']) !!}"
                        >
                            {{ __('capell-privacy-center::privacy.admin.request_form.copy_setting') }}
                        </x-filament::button>
                    </div>
                @endisset

                @isset($step['url'])
                    <div style="flex: none">
                        <x-filament::button
                            tag="a"
                            color="gray"
                            size="sm"
                            :href="$step['url']"
                        >
                            {{ $step['button'] }}
                        </x-filament::button>
                    </div>
                @endisset
            </div>
        </li>
    @endforeach
</ol>
