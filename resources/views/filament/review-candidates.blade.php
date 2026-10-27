<div class="space-y-4">
    <p>{{ __('capell-privacy-center::review.guidance') }}</p>
    @forelse ($items as $item)
        <section
            class="space-y-2 rounded-lg border border-gray-200 p-4 dark:border-gray-700"
        >
            <h3>
                #{{ $item->id }} · {{ $item->contributor }} · {{ $item->candidateType }}:{{ $item->candidateId }}
            </h3>
            <p>{{ $item->reason }}</p>
            <dl>
                <dt>{{ __('capell-privacy-center::review.blocked') }}</dt>
                <dd>
                    {{ $item->blockedOperations === [] ? __('capell-privacy-center::review.clear') : implode(', ', array_map(fn (string $operation): string => __('capell-privacy-center::privacy.privacy_request_types.' . $operation), $item->blockedOperations)) }}
                </dd>
                <dt>{{ __('capell-privacy-center::review.audit') }}</dt>
                <dd>
                    {{ $item->resolvedAt === null ? __('capell-privacy-center::review.unresolved') : __('capell-privacy-center::review.audit_entry', ['resolution' => $item->resolution, 'operator' => $item->resolverType . ':' . $item->resolverId, 'via' => $item->resolvedVia, 'case' => $item->caseReference, 'at' => $item->resolvedAt]) }}
                </dd>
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
