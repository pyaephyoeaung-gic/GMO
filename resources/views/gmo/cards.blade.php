@extends('layouts.app')

@section('title', 'Card vault')

@section('content')
    <h1 class="page-title">Card vault</h1>
    <p class="page-sub">
        Register a card with SaveCard, list masked stored cards with SearchCard, delete with DeleteCard.
        Each action calls the JSON API and shows the exact request and response.
    </p>

    @if ($siteError)
        <div class="alert alert-warn">
            <strong>Card registration is not configured.</strong>
            {{ $siteError }}
        </div>
    @endif

    <div class="grid">
        <div>
            <section class="card">
                <h2>1. Member <span class="tag">SiteID + MemberID</span></h2>
                <label class="field">
                    <span>Member ID</span>
                    <input type="text" id="member-id" value="{{ $memberId }}" maxlength="60" autocomplete="off">
                </label>
                <div class="row-actions">
                    <button type="button" id="ensure-member" class="btn btn-sm" @disabled((bool) $siteError)>
                        Create / ensure member
                    </button>
                    <button type="button" id="load-cards" class="btn-outline">Load stored cards</button>
                </div>
                <p class="hint" style="margin-top:8px;">
                    SaveMember must run once. Until the member exists, SearchCard returns
                    <span class="mono">E01/E01390002</span>.
                </p>
            </section>

            <section class="card">
                <h2>2. Register a card <span class="tag">MpToken.js &rarr; SaveCard</span></h2>
                <label class="field">
                    <span>Card number</span>
                    <input type="text" id="card-no" value="4100000000000100" inputmode="numeric"
                           maxlength="19" placeholder="4100000000000100" autocomplete="off">
                </label>
                <div class="field-row">
                    <label class="field">
                        <span>Expiry (YYMM)</span>
                        <input type="text" id="expire" value="3012" inputmode="numeric" maxlength="4" placeholder="3012">
                    </label>
                    <label class="field">
                        <span>Security code</span>
                        <input type="text" id="security-code" value="123" inputmode="numeric" maxlength="4" placeholder="123">
                    </label>
                </div>
                <label class="field">
                    <span>Cardholder name</span>
                    <input type="text" id="holder-name" value="TARO YAMADA" maxlength="50" placeholder="TARO YAMADA">
                </label>
                <label class="check">
                    <input type="checkbox" id="default-card">
                    Set as the default card
                </label>
                <button type="button" id="register-card" class="btn" @disabled((bool) $siteError)>
                    Tokenize and register
                </button>
                <div id="card-error" class="alert alert-error" style="margin-top:14px;" hidden></div>
                <p class="hint" style="margin-top:12px;">
                    Test cards: <span class="mono">4100 0000 0000 0100</span> (3DS success),
                    <span class="mono">4111 1111 1111 1111</span> (non-3DS), expiry <span class="mono">3012</span>.
                </p>
            </section>

            <section class="card">
                <h2>3. Stored cards <span class="tag">SearchCard</span></h2>
                <p class="hint" id="cards-status" style="margin-bottom:12px;">Loading stored cards...</p>
                <div class="table-wrap">
                    <table class="list">
                        <thead>
                        <tr>
                            <th>Card</th>
                            <th>Expiry</th>
                            <th>Default</th>
                            <th class="num">Actions</th>
                        </tr>
                        </thead>
                        <tbody id="cards-body">
                        <tr><td colspan="4" class="empty">No cards loaded yet.</td></tr>
                        </tbody>
                    </table>
                </div>
            </section>
        </div>

        <aside>
            <section class="card">
                <h3>Flow</h3>
                <ol class="steps">
                    <li><strong>SaveMember</strong> creates the member under SiteID + MemberID.</li>
                    <li><strong>Tokenize</strong> in the browser (MpToken.js).</li>
                    <li><strong>SaveCard</strong> stores the token under that member.</li>
                    <li><strong>SearchCard</strong> returns masked numbers and CardSeq values.</li>
                    <li><strong>DeleteCard</strong> removes one card by CardSeq.</li>
                    <li><strong>Payment</strong> reuses a CardSeq with 3-D Secure.</li>
                </ol>
            </section>

            <section class="card">
                <h3>Last response</h3>
                <div id="panel">
                    <p class="empty">No API call yet. Load, register, or delete a card.</p>
                </div>
            </section>

            <section class="card notes">
                <h3>Connection</h3>
                <p class="mono break" style="margin:0;">{{ $endpoint }}</p>
                <p class="hint" style="margin-top:8px;">Site ID: <span class="mono">{{ config('services.gmo.site_id') }}</span></p>
            </section>
        </aside>
    </div>
@endsection

@unless ($siteError)
    @section('scripts')
        <script src="{{ $tokenJsUrl }}"></script>
        <script>
            const GMO_API = '/api/gmo';
            const MEMBER_DEFAULT = @json($memberId);
            const SHOP_ID = @json($shopId);

            let gmoInitialized = false;
            let busy = false;

            function api(path) {
                return GMO_API + path;
            }

            function memberId() {
                const value = document.getElementById('member-id').value.trim();
                return value !== '' ? value : MEMBER_DEFAULT;
            }

            function pretty(value) {
                return JSON.stringify(value, null, 2);
            }

            function maskToken(token) {
                if (typeof token !== 'string' || token.length <= 8) {
                    return '***';
                }
                return token.slice(0, 4) + '****' + token.slice(-4);
            }

            function cardErrorMessage(code) {
                switch (code) {
                    case '100': return 'Enter the card number (100).';
                    case '101':
                    case '102': return 'The card number must be 10-16 digits (' + code + '). Use 4100 0000 0000 0100 in the test environment.';
                    case '110': return 'Enter the expiry date (110).';
                    case '111':
                    case '112':
                    case '113': return 'The expiry date must be YYMM with month 01-12 (' + code + ').';
                    case '121':
                    case '122': return 'The security code must be 3-4 digits (' + code + ').';
                    case '131':
                    case '132': return 'The cardholder name must be half-width alphanumeric, 50 characters or fewer (' + code + ').';
                    case '180':
                    case '901':
                    case '902': return 'The card service is unavailable (' + code + '). Try again shortly.';
                    default: return 'The card could not be verified (' + code + ').';
                }
            }

            function validateCard(card) {
                if (card.cardno.length < 10 || card.cardno.length > 16) {
                    return 'The card number must be 10-16 digits.';
                }
                if (! /^\d{4}$/.test(card.expire) || Number(card.expire.slice(2)) < 1 || Number(card.expire.slice(2)) > 12) {
                    return 'The expiry date must be YYMM with month 01-12.';
                }
                if (card.securitycode !== '' && ! /^\d{3,4}$/.test(card.securitycode)) {
                    return 'The security code must be 3-4 digits.';
                }
                if (card.holdername !== '' && ! /^[\x20-\x7E]+$/.test(card.holdername)) {
                    return 'The cardholder name must be half-width alphanumeric.';
                }
                return null;
            }

            function showError(message) {
                const box = document.getElementById('card-error');
                box.textContent = message;
                box.hidden = false;
            }

            function clearError() {
                const box = document.getElementById('card-error');
                box.hidden = true;
                box.textContent = '';
            }

            function renderPanel(title, payload) {
                const panel = document.getElementById('panel');
                panel.innerHTML = '';

                const wrap = document.createElement('div');
                wrap.className = 'response-panel ' + (payload.ok ? 'ok' : 'bad');

                const head = document.createElement('div');
                head.className = 'response-head';
                const badge = document.createElement('span');
                badge.className = 'badge ' + (payload.ok ? 'ok' : 'bad');
                badge.textContent = payload.ok ? 'SUCCESS' : 'ERROR';
                head.appendChild(badge);
                head.appendChild(document.createTextNode(' ' + title));
                wrap.appendChild(head);

                const pre = document.createElement('pre');
                pre.className = 'json';
                pre.textContent = pretty(payload);
                wrap.appendChild(pre);

                panel.appendChild(wrap);

                if (payload.ok && payload.data && payload.data.redirect_url) {
                    const link = document.createElement('a');
                    link.href = payload.data.redirect_url;
                    link.className = 'btn';
                    link.style.marginTop = '12px';
                    link.textContent = 'Continue to 3-D Secure';
                    panel.appendChild(link);
                } else if (payload.ok && payload.data && payload.data.order_id) {
                    const link = document.createElement('a');
                    link.href = '/payments/' + payload.data.order_id;
                    link.className = 'btn-ghost';
                    link.style.marginTop = '12px';
                    link.textContent = 'Open payment result';
                    panel.appendChild(link);
                }

                const steps = payload.trace || [];

                if (steps.length > 0) {
                    const heading = document.createElement('h3');
                    heading.textContent = 'Step-by-step calls';
                    heading.style.marginTop = '16px';
                    panel.appendChild(heading);

                    steps.forEach(function (step, index) {
                        const details = document.createElement('details');
                        details.className = 'tl-item ' + (step.ok ? 'tl-ok' : 'tl-bad');
                        details.style.marginTop = '10px';

                        const summary = document.createElement('summary');
                        const num = document.createElement('span');
                        num.className = 'tl-num';
                        num.textContent = String(index + 1);
                        summary.appendChild(num);

                        const name = document.createElement('span');
                        name.textContent = step.step || 'Call';
                        summary.appendChild(name);

                        const endpoint = document.createElement('span');
                        endpoint.className = 'mono tl-ep';
                        endpoint.textContent = step.endpoint || '';
                        summary.appendChild(endpoint);

                        const state = document.createElement('span');
                        state.className = 'badge ' + (step.ok ? 'ok' : 'bad');
                        state.textContent = step.ok ? 'OK' : 'ERROR';
                        summary.appendChild(state);

                        details.appendChild(summary);

                        const grid = document.createElement('div');
                        grid.className = 'json-grid';

                        [['Request', step.request], ['Response', step.response]].forEach(function (pair) {
                            const box = document.createElement('div');
                            const label = document.createElement('h4');
                            label.textContent = pair[0];
                            box.appendChild(label);
                            const code = document.createElement('pre');
                            code.className = 'json';
                            code.textContent = pretty(pair[1] || {});
                            box.appendChild(code);
                            grid.appendChild(box);
                        });

                        details.appendChild(grid);

                        if (step.error) {
                            const error = document.createElement('p');
                            error.className = 'tl-error';
                            error.textContent = 'Error: ' + step.error;
                            details.appendChild(error);
                        }

                        panel.appendChild(details);
                    });
                }
            }

            function renderCards(body) {
                const status = document.getElementById('cards-status');
                const tbody = document.getElementById('cards-body');
                tbody.innerHTML = '';

                if (!body.ok) {
                    status.textContent = body.error && body.error.message ? body.error.message : 'Could not load cards.';
                    tbody.appendChild(emptyRow('The card list could not be loaded.', 4));
                    return;
                }

                const cards = body.data.cards || [];
                status.textContent = cards.length + ' stored card(s) for member ' + body.data.member_id + '.';

                if (cards.length === 0) {
                    tbody.appendChild(emptyRow('No cards stored for this member yet.', 4));
                    return;
                }

                cards.forEach(function (card) {
                    const tr = document.createElement('tr');

                    const number = document.createElement('td');
                    number.className = 'mono';
                    number.setAttribute('data-label', 'Card');
                    number.textContent = (card.brand ? card.brand + ' ' : '') + (card.card_no || '-');
                    tr.appendChild(number);

                    const expire = document.createElement('td');
                    expire.className = 'mono';
                    expire.setAttribute('data-label', 'Expiry');
                    expire.textContent = card.expire || '-';
                    tr.appendChild(expire);

                    const flag = document.createElement('td');
                    flag.setAttribute('data-label', 'Default');
                    if (card.is_default) {
                        const tag = document.createElement('span');
                        tag.className = 'tag';
                        tag.textContent = 'Default';
                        flag.appendChild(tag);
                    } else {
                        flag.textContent = '-';
                    }
                    tr.appendChild(flag);

                    const actions = document.createElement('td');
                    actions.className = 'num';
                    actions.setAttribute('data-label', 'Actions');
                    const row = document.createElement('div');
                    row.className = 'row-actions';
                    row.style.justifyContent = 'flex-end';

                    const pay = document.createElement('button');
                    pay.type = 'button';
                    pay.className = 'btn-outline';
                    pay.textContent = 'Pay ¥1,000';
                    pay.addEventListener('click', function () { payWithCard(card.card_seq); });
                    row.appendChild(pay);

                    const del = document.createElement('button');
                    del.type = 'button';
                    del.className = 'btn-outline';
                    del.style.color = 'var(--bad)';
                    del.textContent = 'Delete';
                    del.addEventListener('click', function () { deleteCard(card.card_seq); });
                    row.appendChild(del);

                    actions.appendChild(row);
                    tr.appendChild(actions);
                    tbody.appendChild(tr);
                });
            }

            function emptyRow(message, columns) {
                const tr = document.createElement('tr');
                const td = document.createElement('td');
                td.colSpan = columns;
                td.className = 'empty';
                td.textContent = message;
                tr.appendChild(td);
                return tr;
            }

            async function loadCards(showPanel) {
                const status = document.getElementById('cards-status');
                status.textContent = 'Loading stored cards...';

                try {
                    const response = await fetch(api('/cards?member_id=' + encodeURIComponent(memberId())), {
                        headers: { 'Accept': 'application/json' },
                    });
                    const body = await response.json();
                    renderCards(body);
                    if (showPanel) {
                        renderPanel('SearchCard', body);
                    }
                } catch (error) {
                    status.textContent = 'Network error: ' + error.message;
                    if (showPanel) {
                        renderPanel('SearchCard', {
                            ok: false,
                            error: { type: 'network', message: error.message, http_status: 0 },
                            trace: [],
                        });
                    }
                }
            }

            function onTokenized(result, request) {
                const tokenizeStep = {
                    step: 'MpToken.getToken',
                    endpoint: 'mp-token.js (browser)',
                    request: request,
                    response: {
                        resultCode: result.resultCode,
                        tokenObject: result.tokenObject ? {
                            token: maskToken(result.tokenObject.token),
                            expire: result.tokenObject.expire,
                        } : null,
                    },
                    ok: result.resultCode === '000',
                    error: result.resultCode === '000' ? null : cardErrorMessage(result.resultCode),
                    width: 0,
                    duration_ms: 0,
                };

                if (result.resultCode !== '000') {
                    showError(cardErrorMessage(result.resultCode));
                    renderPanel('MpToken.getToken', {
                        ok: false,
                        error: { type: 'mp_token', code: result.resultCode, message: cardErrorMessage(result.resultCode), http_status: 0 },
                        trace: [tokenizeStep],
                    });
                    finishBusy();
                    return;
                }

                fetch(api('/cards'), {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                    },
                    body: JSON.stringify({
                        member_id: memberId(),
                        token: result.tokenObject.token,
                        default: document.getElementById('default-card').checked,
                    }),
                })
                    .then(async function (response) {
                        const body = await response.json();
                        body.trace = [tokenizeStep].concat(body.trace || []);
                        renderPanel('SaveCard', body);
                        if (!body.ok) {
                            showError(body.error && body.error.message ? body.error.message : 'The card could not be registered.');
                        }
                        await loadCards(false);
                    })
                    .catch(function (error) {
                        showError('Network error: ' + error.message);
                        renderPanel('SaveCard', {
                            ok: false,
                            error: { type: 'network', message: error.message, http_status: 0 },
                            trace: [tokenizeStep],
                        });
                    })
                    .finally(finishBusy);
            }

            async function deleteCard(cardSeq) {
                if (!window.confirm('Delete card sequence ' + cardSeq + ' from GMO?')) {
                    return;
                }

                try {
                    const response = await fetch(
                        api('/cards/' + encodeURIComponent(cardSeq) + '?member_id=' + encodeURIComponent(memberId())),
                        { method: 'DELETE', headers: { 'Accept': 'application/json' } }
                    );
                    const body = await response.json();
                    renderPanel('DeleteCard', body);
                    await loadCards(false);
                } catch (error) {
                    renderPanel('DeleteCard', {
                        ok: false,
                        error: { type: 'network', message: error.message, http_status: 0 },
                        trace: [],
                    });
                }
            }

            async function payWithCard(cardSeq) {
                try {
                    const response = await fetch(api('/payments'), {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'Accept': 'application/json',
                        },
                        body: JSON.stringify({
                            amount: 1000,
                            tax: 0,
                            member_id: memberId(),
                            card_seq: cardSeq,
                        }),
                    });
                    const body = await response.json();
                    renderPanel('Payment with stored card', body);
                } catch (error) {
                    renderPanel('Payment with stored card', {
                        ok: false,
                        error: { type: 'network', message: error.message, http_status: 0 },
                        trace: [],
                    });
                }
            }

            function startBusy() {
                busy = true;
                const button = document.getElementById('register-card');
                button.disabled = true;
                button.textContent = 'Working...';
            }

            function finishBusy() {
                busy = false;
                const button = document.getElementById('register-card');
                button.disabled = false;
                button.textContent = 'Tokenize and register';
            }

            document.getElementById('load-cards').addEventListener('click', function () {
                loadCards(true);
            });

            document.getElementById('ensure-member').addEventListener('click', async function () {
                const button = document.getElementById('ensure-member');
                button.disabled = true;
                button.textContent = 'Creating...';

                try {
                    const response = await fetch(api('/members'), {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'Accept': 'application/json',
                        },
                        body: JSON.stringify({ member_id: memberId() }),
                    });
                    const body = await response.json();
                    renderPanel('SaveMember', body);
                    await loadCards(false);
                } catch (error) {
                    renderPanel('SaveMember', {
                        ok: false,
                        error: { type: 'network', message: error.message, http_status: 0 },
                        trace: [],
                    });
                } finally {
                    button.disabled = false;
                    button.textContent = 'Create / ensure member';
                }
            });

            document.getElementById('member-id').addEventListener('change', function () {
                loadCards(false);
            });

            document.getElementById('register-card').addEventListener('click', function () {
                if (busy) {
                    return;
                }

                clearError();

                if (typeof Multipayment === 'undefined') {
                    showError('The card library could not be loaded. Check your connection.');
                    return;
                }

                const card = {
                    cardno: document.getElementById('card-no').value.replace(/\D/g, ''),
                    expire: document.getElementById('expire').value.replace(/\D/g, ''),
                    securitycode: document.getElementById('security-code').value.replace(/\D/g, ''),
                    holdername: document.getElementById('holder-name').value.trim(),
                };

                const invalid = validateCard(card);

                if (invalid !== null) {
                    showError(invalid);
                    return;
                }

                startBusy();

                if (! gmoInitialized) {
                    Multipayment.init(SHOP_ID);
                    gmoInitialized = true;
                }

                const requestView = Object.assign({}, card);
                requestView.cardno = maskToken(card.cardno);

                if (requestView.securitycode) {
                    requestView.securitycode = '***';
                }

                if (requestView.holdername === '') {
                    delete requestView.holdername;
                }

                Multipayment.getToken(card, function (result) {
                    onTokenized(result, requestView);
                });
            });

            loadCards(false);
        </script>
    @endsection
@endunless
