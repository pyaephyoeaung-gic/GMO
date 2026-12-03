@extends('layouts.app')

@section('title', 'JSON API')

@section('content')
    <h1 class="page-title">JSON API</h1>
    <p class="page-sub">
        Stateless endpoints around the same GMO flows. Every response follows one contract:
        <span class="mono">{ ok, data|error, trace }</span>.
    </p>

    @unless ($paymentsConfigured && $cardsConfigured)
        <div class="alert alert-warn">
            Some credentials are missing, so related endpoints will return HTTP 503 with a
            <span class="mono">config</span> error.
        </div>
    @endunless

    <div class="grid">
        <div>
            <section class="card">
                <h2>Endpoints</h2>
                <div class="table-wrap">
                    <table class="list">
                        <thead>
                        <tr><th>Method</th><th>Path</th><th>Purpose</th></tr>
                        </thead>
                        <tbody>
                        <tr><td class="mono" data-label="Method">GET</td><td class="mono" data-label="Path">/api/gmo/payments</td><td data-label="Purpose">List local orders</td></tr>
                        <tr><td class="mono" data-label="Method">POST</td><td class="mono" data-label="Path">/api/gmo/payments</td><td data-label="Purpose">EntryTran + ExecTran (token or stored CardSeq)</td></tr>
                        <tr><td class="mono" data-label="Method">GET</td><td class="mono" data-label="Path">/api/gmo/payments/{order}</td><td data-label="Purpose">Order status + last trace</td></tr>
                        <tr><td class="mono" data-label="Method">POST</td><td class="mono" data-label="Path">/api/gmo/payments/{order}/capture</td><td data-label="Purpose">AlterTran SALES (capture)</td></tr>
                        <tr><td class="mono" data-label="Method">POST</td><td class="mono" data-label="Path">/api/gmo/payments/{order}/void</td><td data-label="Purpose">AlterTran VOID</td></tr>
                        <tr><td class="mono" data-label="Method">POST</td><td class="mono" data-label="Path">/api/gmo/payments/{order}/refund</td><td data-label="Purpose">AlterTran RETURN</td></tr>
                        <tr><td class="mono" data-label="Method">GET</td><td class="mono" data-label="Path">/api/gmo/cards?member_id=</td><td data-label="Purpose">SearchCard</td></tr>
                        <tr><td class="mono" data-label="Method">POST</td><td class="mono" data-label="Path">/api/gmo/members</td><td data-label="Purpose">SaveMember (create / ensure member)</td></tr>
                        <tr><td class="mono" data-label="Method">POST</td><td class="mono" data-label="Path">/api/gmo/cards</td><td data-label="Purpose">SaveCard (token required)</td></tr>
                        <tr><td class="mono" data-label="Method">DELETE</td><td class="mono" data-label="Path">/api/gmo/cards/{cardSeq}?member_id=</td><td data-label="Purpose">DeleteCard</td></tr>
                        </tbody>
                    </table>
                </div>
            </section>

            <div class="grid-even">
                <section class="card">
                    <h2>Success response</h2>
                    <pre class="json">{
  "ok": true,
  "data": {
    "member_id": "{{ $memberId }}",
    "card_seq": "0001",
    "is_default": false,
    "raw": { "CardSeq": "0001" }
  },
  "trace": [
    {
      "step": "SaveCard",
      "endpoint": "/payment/SaveCard.idPass",
      "request": { "SiteID": "{{ $siteId }}", "SitePass": "***", "MemberID": "{{ $memberId }}", "Token": "abcd****wxyz" },
      "response": { "CardSeq": "0001" },
      "ok": true,
      "http_status": 200,
      "duration_ms": 240
    }
  ]
}</pre>
                </section>

                <section class="card">
                    <h2>Error response</h2>
                    <pre class="json">{
  "ok": false,
  "error": {
    "type": "gmo_api",
    "code": "E45",
    "info": "E45010001",
    "message": "No stored card was found for this member.",
    "http_status": 422
  },
  "trace": [
    {
      "step": "DeleteCard",
      "endpoint": "/payment/DeleteCard.idPass",
      "request": { "SiteID": "{{ $siteId }}", "SitePass": "***", "MemberID": "{{ $memberId }}", "CardSeq": "9999" },
      "response": { "ErrCode": "E45", "ErrInfo": "E45010001" },
      "ok": false,
      "error": "E45 E45010001"
    }
  ]
}</pre>
                </section>
            </div>

            <section class="card">
                <h2>Request bodies</h2>
                <h3>Create a payment with a token</h3>
                <pre class="json">POST /api/gmo/payments
{
  "amount": 1000,
  "tax": 0,
  "token": "&lt;token from MpToken.js&gt;"
}</pre>
                <h3 style="margin-top:14px;">Create a payment with a stored card</h3>
                <pre class="json">POST /api/gmo/payments
{
  "amount": 1000,
  "tax": 0,
  "member_id": "{{ $memberId }}",
  "card_seq": "0001"
}</pre>
                <h3 style="margin-top:14px;">Create a member</h3>
                <pre class="json">POST /api/gmo/members
{
  "member_id": "{{ $memberId }}"
}</pre>
                <h3 style="margin-top:14px;">Register a card</h3>
                <pre class="json">POST /api/gmo/cards
{
  "member_id": "{{ $memberId }}",
  "token": "&lt;token from MpToken.js&gt;",
  "default": false
}</pre>
            </section>
        </div>

        <aside>
            <section class="card">
                <h3>Try it</h3>
                <label class="field">
                    <span>Member ID</span>
                    <input type="text" id="member-id" value="{{ $memberId }}">
                </label>
                <label class="field">
                    <span>Order ID</span>
                    <input type="text" id="order-id" placeholder="01XXXXXXXXXXXX..." autocomplete="off">
                </label>
                <label class="field">
                    <span>Card sequence (for stored-card payment)</span>
                    <input type="text" id="card-seq" placeholder="0001" maxlength="4" inputmode="numeric">
                </label>

                <div class="row-actions" style="margin-bottom:10px;">
                    <button type="button" class="btn-outline" data-call="payments">GET payments</button>
                    <button type="button" class="btn-outline" data-call="cards">GET cards</button>
                    <button type="button" class="btn-outline" data-call="member">POST member</button>
                    <button type="button" class="btn-outline" data-call="payment">GET payment</button>
                </div>
                <div class="row-actions">
                    <button type="button" class="btn-outline" data-call="charge">POST charge</button>
                    <button type="button" class="btn-outline" data-call="capture">POST capture</button>
                    <button type="button" class="btn-outline" data-call="void">POST void</button>
                    <button type="button" class="btn-outline" data-call="refund">POST refund</button>
                </div>
                <p class="hint" style="margin-top:10px;">Charge uses amount 1,000 and the member + card sequence above.</p>
            </section>

            <section class="card">
                <h3>Response</h3>
                <div id="api-panel">
                    <p class="empty">No request yet.</p>
                </div>
            </section>

            <section class="card notes">
                <h3>Notes</h3>
                <ul>
                    <li>API routes have no session or CSRF; send JSON and read JSON.</li>
                    <li><span class="mono">trace</span> contains sanitized GMO requests and responses.</li>
                    <li>HTTP status mirrors the error type: 422 API, 409 state, 502 transport, 503 config.</li>
                </ul>
            </section>
        </aside>
    </div>
@endsection

@section('scripts')
    <script>
        function apiValue(id) {
            return document.getElementById(id).value.trim();
        }

        function pretty(value) {
            return JSON.stringify(value, null, 2);
        }

        function render(body, label) {
            const panel = document.getElementById('api-panel');
            panel.innerHTML = '';

            const wrap = document.createElement('div');
            wrap.className = 'response-panel ' + (body.ok ? 'ok' : 'bad');

            const head = document.createElement('div');
            head.className = 'response-head';
            const badge = document.createElement('span');
            badge.className = 'badge ' + (body.ok ? 'ok' : 'bad');
            badge.textContent = body.ok ? 'SUCCESS' : 'ERROR';
            head.appendChild(badge);
            head.appendChild(document.createTextNode(' ' + label));
            wrap.appendChild(head);

            const pre = document.createElement('pre');
            pre.className = 'json';
            pre.textContent = pretty(body);
            wrap.appendChild(pre);
            panel.appendChild(wrap);

            if (body.ok && body.data && body.data.redirect_url) {
                const link = document.createElement('a');
                link.href = body.data.redirect_url;
                link.className = 'btn';
                link.style.marginTop = '12px';
                link.textContent = 'Continue to 3-D Secure';
                panel.appendChild(link);
            } else if (body.ok && body.data && body.data.order_id) {
                const link = document.createElement('a');
                link.href = '/payments/' + body.data.order_id;
                link.className = 'btn-ghost';
                link.style.marginTop = '12px';
                link.textContent = 'Open payment';
                panel.appendChild(link);
            }
        }

        async function call(method, path, payload, label) {
            const options = { method: method, headers: { 'Accept': 'application/json' } };

            if (payload !== undefined) {
                options.headers['Content-Type'] = 'application/json';
                options.body = JSON.stringify(payload);
            }

            try {
                const response = await fetch(path, options);
                const body = await response.json();
                render(body, label);
            } catch (error) {
                render({ ok: false, error: { type: 'network', message: error.message, http_status: 0 }, trace: [] }, label);
            }
        }

        document.querySelectorAll('[data-call]').forEach(function (button) {
            button.addEventListener('click', function () {
                const action = button.getAttribute('data-call');
                const member = apiValue('member-id');
                const order = apiValue('order-id');

                switch (action) {
                    case 'payments':
                        call('GET', '/api/gmo/payments', undefined, 'GET /api/gmo/payments');
                        break;
                    case 'cards':
                        call('GET', '/api/gmo/cards?member_id=' + encodeURIComponent(member), undefined, 'GET /api/gmo/cards');
                        break;
                    case 'member':
                        call('POST', '/api/gmo/members', { member_id: member }, 'POST /api/gmo/members');
                        break;
                    case 'payment':
                        if (order === '') { render({ ok: false, error: { type: 'input', message: 'Enter an order ID.', http_status: 0 }, trace: [] }, 'GET payment'); return; }
                        call('GET', '/api/gmo/payments/' + encodeURIComponent(order), undefined, 'GET payment');
                        break;
                    case 'charge':
                        call('POST', '/api/gmo/payments', {
                            amount: 1000,
                            tax: 0,
                            member_id: member,
                            card_seq: apiValue('card-seq'),
                        }, 'POST /api/gmo/payments');
                        break;
                    case 'capture':
                    case 'void':
                    case 'refund':
                        if (order === '') { render({ ok: false, error: { type: 'input', message: 'Enter an order ID.', http_status: 0 }, trace: [] }, 'POST ' + action); return; }
                        call('POST', '/api/gmo/payments/' + encodeURIComponent(order) + '/' + action, {}, 'POST ' + action);
                        break;
                }
            });
        });
    </script>
@endsection
