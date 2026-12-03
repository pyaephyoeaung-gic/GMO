@extends('layouts.app')

@php
    $tones = [
        'pending' => 'warn', 'authorizing' => 'warn', 'unknown' => 'warn', 'checked' => 'warn',
        'authorized' => 'ok', 'captured' => 'ok',
        'void' => 'muted', 'returned' => 'muted', 'failed' => 'bad',
    ];
@endphp

@section('title', 'Payments')

@section('content')
    <div style="display:flex; align-items:flex-end; justify-content:space-between; gap:16px; flex-wrap:wrap;">
        <div>
            <h1 class="page-title">Payments</h1>
            <p class="page-sub" style="margin-bottom:18px;">Orders stored by this app. Open one to capture, void, refund, or replay its GMO trace.</p>
        </div>
        <div class="row-actions" style="margin-bottom:18px;">
            <a href="{{ route('checkout.create') }}" class="btn-ghost">New payment</a>
            <a href="{{ route('api.docs') }}" class="btn-ghost">JSON API</a>
        </div>
    </div>

    <section class="card">
        <h2>Orders <span class="tag tag-muted">{{ $orders->count() }} shown</span></h2>
        @if ($orders->isEmpty())
            <p class="empty">No payments yet. Start one from the checkout page.</p>
        @else
            <div class="table-wrap wide">
                <table class="list">
                    <thead>
                    <tr>
                        <th>Order ID</th>
                        <th class="num">Total</th>
                        <th>Status</th>
                        <th>Transaction</th>
                        <th>Created</th>
                        <th class="num">Detail</th>
                    </tr>
                    </thead>
                    <tbody>
                    @foreach ($orders as $order)
                        @php $tone = $tones[$order->status] ?? 'muted'; @endphp
                        <tr>
                            <td class="mono break" data-label="Order ID">{{ $order->order_id }}</td>
                            <td class="num" data-label="Total">&yen;{{ number_format($order->totalAmount()) }}</td>
                            <td data-label="Status"><span class="status-pill pill-{{ $tone }}">{{ $order->status }}</span></td>
                            <td class="mono break" data-label="Transaction">{{ $order->tran_id ?: '-' }}</td>
                            <td class="mono" data-label="Created">{{ $order->created_at?->format('Y-m-d H:i:s') }}</td>
                            <td class="num" data-label="Detail"><a href="{{ route('payments.show', $order) }}">Open</a></td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>

    <section class="card">
        <h2>GMO webhook events <span class="tag tag-muted">last {{ $events->count() }}</span></h2>
        @if ($events->isEmpty())
            <p class="empty">No webhook events received yet. GMO posts results to <span class="mono">/webhooks/gmo</span>.</p>
        @else
            <div class="table-wrap">
                <table class="list">
                    <thead>
                    <tr>
                        <th>Received</th>
                        <th>Order ID</th>
                        <th>Status</th>
                        <th>Transaction</th>
                    </tr>
                    </thead>
                    <tbody>
                    @foreach ($events as $event)
                        <tr>
                            <td class="mono" data-label="Received">{{ $event->created_at }}</td>
                            <td class="mono break" data-label="Order ID">{{ $event->order_id }}</td>
                            <td data-label="Status">{{ $event->status ?: '-' }}</td>
                            <td class="mono break" data-label="Transaction">{{ $event->tran_id ?: '-' }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>
@endsection
