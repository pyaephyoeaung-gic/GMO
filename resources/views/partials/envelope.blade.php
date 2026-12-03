@php
    $ok = (bool) ($result['ok'] ?? false);
    $encode = static fn ($value) => json_encode(
        $value,
        JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
    );
    $envelope = $ok
        ? ['ok' => true, 'data' => $result['data'] ?? []]
        : ['ok' => false, 'error' => $result['error'] ?? []];
    $status = $ok ? 200 : (int) ($result['error']['http_status'] ?? 422);
@endphp

<section class="card">
    <h2>
        {{ $title ?? ($ok ? 'Success response' : 'Error response') }}
        <span class="tag">{{ $ok ? '200 OK' : 'HTTP '.$status }}</span>
        @if (! empty($result['action']))
            <span class="tag tag-muted">{{ $result['action'] }}</span>
        @endif
    </h2>

    <div class="response-panel {{ $ok ? 'ok' : 'bad' }}">
        <div class="response-head">
            <span class="badge {{ $ok ? 'ok' : 'bad' }}">{{ $ok ? 'SUCCESS' : 'ERROR' }}</span>
            {{ $ok ? 'GMO accepted the request.' : 'GMO rejected the request.' }}
        </div>
        <pre class="json">{{ $encode($envelope) }}</pre>
    </div>

    <h3 style="margin-top:16px;">Step-by-step calls</h3>
    @include('partials.trace', ['steps' => $result['trace'] ?? []])
</section>
