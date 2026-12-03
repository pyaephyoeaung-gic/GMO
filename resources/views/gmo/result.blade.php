@extends('layouts.app')

@php
    $statusMeta = [
        'pending'     => ['Pending', 'warn', '…', 'The payment is being processed.'],
        'authorizing' => ['Authenticating', 'warn', '…', 'Waiting for the 3-D Secure result.'],
        'unknown'     => ['Confirming', 'warn', '…', 'We are checking the payment status. Please wait a moment.'],
        'checked'     => ['Card verified', 'warn', '…', 'The card was verified without an immediate charge.'],
        'authorized'  => ['Authorized', 'ok', '✓', 'The card authorization completed successfully.'],
        'captured'    => ['Paid', 'ok', '✓', 'The payment is complete.'],
        'void'        => ['Cancelled', 'muted', '—', 'This payment was cancelled.'],
        'returned'    => ['Refunded', 'muted', '—', 'This payment was refunded.'],
        'failed'      => ['Failed', 'bad', '✕', 'The payment failed. Try another card.'],
    ];

    $meta = $statusMeta[$order->status] ?? [$order->status, 'muted', '—', ''];
    [$label, $tone, $icon, $message] = $meta;
    $pending = in_array($order->status, ['pending', 'authorizing', 'unknown', 'checked'], true);

    $canCapture = $order->status === 'authorized';
    $canVoid = in_array($order->status, ['authorized', 'checked'], true);
    $canRefund = $order->status === 'captured';
    $groups = $order->api_log ?? [];
@endphp

@section('title', 'Payment result')

@section('head')
    @if ($pending)
        <meta http-equiv="refresh" content="5">
    @endif
@endsection

@section('content')
    @if ($errors->any())
        <div class="alert alert-error">
            <ul>
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    @if (session('action_result'))
        @include('partials.envelope', [
            'result' => session('action_result'),
            'title' => session('action_result.ok') ? 'Action success JSON' : 'Action error JSON',
        ])
    @endif

    <div class="grid">
        <section class="card tone-{{ $tone }}">
            <div class="result-head">
                <div class="result-icon">{{ $icon }}</div>
                <h1 class="result-label">{{ $label }}</h1>
                <p class="result-msg">{{ $message }}</p>
            </div>

            <table class="kv">
                <tr>
                    <th>Order ID</th>
                    <td class="mono break">{{ $order->order_id }}</td>
                </tr>
                <tr>
                    <th>Amount (excl. tax)</th>
                    <td>&yen;{{ number_format($order->amount) }}</td>
                </tr>
                <tr>
                    <th>Tax / shipping</th>
                    <td>&yen;{{ number_format($order->tax) }}</td>
                </tr>
                <tr>
                    <th>Total</th>
                    <td class="total">&yen;{{ number_format($order->totalAmount()) }}</td>
                </tr>
                <tr>
                    <th>Status</th>
                    <td>
                        <span class="status-pill pill-{{ $tone }}">{{ $order->status }}</span>
                    </td>
                </tr>
                @if ($order->tran_id)
                    <tr>
                        <th>Transaction ID</th>
                        <td class="mono break">{{ $order->tran_id }}</td>
                    </tr>
                @endif
                @if ($order->paid_at)
                    <tr>
                        <th>Paid at</th>
                        <td>{{ $order->paid_at->format('Y-m-d H:i:s') }}</td>
                    </tr>
                @endif
            </table>

            @if ($pending)
                <p class="hint" style="margin-top:16px; text-align:center;">
                    Confirming the result. This page refreshes every 5 seconds.
                </p>
            @endif

            @if ($canCapture || $canVoid || $canRefund)
                <div class="row-actions" style="margin-top:18px; justify-content:center;">
                    @if ($canCapture)
                        <form method="post" action="{{ route('payments.action', [$order, 'capture']) }}">
                            @csrf
                            <button type="submit" class="btn btn-sm">Capture payment</button>
                        </form>
                    @endif
                    @if ($canVoid)
                        <form method="post" action="{{ route('payments.action', [$order, 'void']) }}">
                            @csrf
                            <button type="submit" class="btn btn-sm btn-danger">Void payment</button>
                        </form>
                    @endif
                    @if ($canRefund)
                        <form method="post" action="{{ route('payments.action', [$order, 'refund']) }}">
                            @csrf
                            <button type="submit" class="btn btn-sm">Refund payment</button>
                        </form>
                    @endif
                </div>
            @endif
        </section>

        <aside>
            <section class="card notes">
                <h3>Next steps</h3>
                <ul>
                    <li>Authorized payments can be captured or voided with AlterTran.</li>
                    <li>Captured payments can be refunded.</li>
                    <li>GMO webhooks confirm the final status.</li>
                    <li>Unstable connections stay in "Confirming" until the next notification.</li>
                </ul>
                <div class="row-actions" style="margin-top:16px;">
                    <a href="{{ route('checkout.create') }}" class="btn-ghost">New payment</a>
                    <a href="{{ route('payments.index') }}" class="btn-ghost">All payments</a>
                    <a href="{{ route('payments.show', $order) }}" class="btn-ghost">Reload</a>
                </div>
            </section>
        </aside>
    </div>

    <section class="card" style="margin-top:20px;">
        <h2>GMO request / response trace <span class="tag tag-muted">{{ count($groups) }} group(s)</span></h2>
        @if (count($groups) === 0)
            <p class="empty">No GMO calls recorded yet. Start a payment to see the protocol.</p>
        @else
            @foreach ($groups as $group)
                <h3 style="margin-top:{{ $loop->first ? '4px' : '18px' }};">
                    {{ ucfirst(str_replace(':', ' / ', $group['group'] ?? 'step')) }}
                    <span class="tag tag-muted">{{ $group['at'] ?? '' }}</span>
                </h3>
                @include('partials.trace', ['steps' => $group['steps'] ?? []])
            @endforeach
        @endif
    </section>
@endsection
