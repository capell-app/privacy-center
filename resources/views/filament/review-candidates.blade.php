<div class="space-y-4">
    <p>{{ __('capell-privacy-center::review.guidance') }}</p>
    @forelse ($items as $item)
        <section
            class="space-y-2 rounded-lg border border-gray-200 p-4 dark:border-gray-700"
        >
            <h3>#{{ $item->id }} · {{ $item->contributor }}</h3>
            <details>
                <summary>
                    {{ __('capell-privacy-center::privacy.admin.technical_details') }}
                </summary>
                <p>{{ $item->candidateType }}:{{ $item->candidateId }}</p>
            </details>
            @php($reasonKey = in_array($item->reason, ['email_match', 'foreign_descendant', 'external_copy', 'unscoped'], true) ? $item->reason : 'unknown')
            <p><strong>{{ __('capell-privacy-center::review.reasons.' . $reasonKey . '.label') }}</strong></p>
            @php($packageHint = 'capell-privacy-center::review.package_hints.' . $item->contributor . '.' . $reasonKey)
            <p>{{ __(\Illuminate\Support\Facades\Lang::has($packageHint) ? $packageHint : 'capell-privacy-center::review.reasons.' . $reasonKey . '.hint') }}</p>
            @if ($item->stillThere)
                <p><strong>{{ __('capell-privacy-center::review.still_there') }}</strong></p>
            @endif
            <dl>
                <dt>{{ __('capell-privacy-center::review.blocked') }}</dt>
                <dd>
                    {{ $item->blockedOperations === [] ? __('capell-privacy-center::review.clear') : implode(', ', array_map(fn (string $operation): string => __('capell-privacy-center::privacy.privacy_request_types.' . $operation), $item->blockedOperations)) }}
                </dd>
                <dt>{{ __('capell-privacy-center::review.audit') }}</dt>
                <dd>
                    {{ $item->resolvedAt === null ? __('capell-privacy-center::review.unresolved') : __('capell-privacy-center::review.audit_entry', ['resolution' => $item->resolution, 'operator' => $item->resolverType . ':' . $item->resolverId, 'via' => $item->resolvedVia, 'case' => $item->caseReference, 'at' => $item->resolvedAt]) }}
                </dd>
                @if ($item->correctedFrom !== null)
                    <dt>{{ __('capell-privacy-center::review.corrected') }}</dt>
                    <dd>
                        {{ __('capell-privacy-center::review.audit_entry', ['resolution' => $item->correctedFrom['resolution'] ?? '', 'operator' => ($item->correctedFrom['resolver_type'] ?? '') . ':' . ($item->correctedFrom['resolver_id'] ?? ''), 'via' => $item->correctedFrom['resolved_via'] ?? '', 'case' => $item->correctedFrom['resolution_note'] ?? '', 'at' => $item->correctedFrom['resolved_at'] ?? '']) }}
                    </dd>
                @endif
                <dt>{{ __('capell-privacy-center::review.deliveries') }}</dt>
                @foreach ($item->deliveries as $delivery)
                    <dd>{{ $delivery }}</dd>
                @endforeach
            </dl>
        </section>
    @empty
        <p>{{ __('capell-privacy-center::review.empty') }}</p>
    @endforelse
</div>
