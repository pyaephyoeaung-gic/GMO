@php
    $steps = $steps ?? [];
    $encode = static fn ($value) => json_encode(
        $value,
        JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
    );
@endphp

@if (count($steps) === 0)
    <p class="empty">No GMO calls recorded for this step yet.</p>
@else
    <ul class="timeline">
        @foreach ($steps as $index => $step)
            <li class="tl-item {{ ($step['ok'] ?? false) ? 'tl-ok' : 'tl-bad' }}">
                <details @if ($loop->first) open @endif>
                    <summary>
                        <span class="tl-num">{{ $index + 1 }}</span>
                        <span>{{ $step['step'] ?? 'Call' }}</span>
                        <span class="mono tl-ep">{{ $step['endpoint'] ?? '' }}</span>
                        <span class="badge {{ ($step['ok'] ?? false) ? 'ok' : 'bad' }}">
                            {{ ($step['ok'] ?? false) ? 'OK' : 'ERROR' }}
                        </span>
                        <span class="tl-ms">{{ $step['duration_ms'] ?? 0 }} ms</span>
                    </summary>
                    <div class="json-grid">
                        <div>
                            <h4>Request</h4>
                            <pre class="json">{{ $encode($step['request'] ?? []) }}</pre>
                        </div>
                        <div>
                            <h4>Response</h4>
                            <pre class="json">{{ $encode($step['response'] ?? []) }}</pre>
                        </div>
                    </div>
                    @if (! empty($step['error']))
                        <p class="tl-error">Error: {{ $step['error'] }}</p>
                    @endif
                </details>
            </li>
        @endforeach
    </ul>
@endif
