@extends('layouts.app')

@section('title', 'Checkout')

@section('content')
    <h1 class="page-title">Checkout</h1>
    <p class="page-sub">Pay by credit card with 3-D Secure 2.0. Card data is tokenized in the browser before it reaches the server.</p>

    @if (! $configured)
        <div class="alert alert-warn">
            <strong>Check your GMO credentials.</strong>
            {{ $credentialError }}
            (Test console: <a href="https://kt01.mul-pay.jp" target="_blank" rel="noopener">kt01.mul-pay.jp</a>)
        </div>
    @endif

    @if ($errors->any())
        <div class="alert alert-error">
            <ul>
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <form id="gmo-checkout-form" method="post" action="{{ route('checkout.store') }}" autocomplete="off">
        @csrf
        <div class="grid">
            <div>
                <section class="card">
                    <h2>Order</h2>
                    <div class="field-row">
                        <label class="field">
                            <span>Amount (excl. tax)</span>
                            <span class="input-group">
                                <span class="prefix">&yen;</span>
                                <input type="number" name="amount" value="{{ old('amount', 1000) }}"
                                       min="1" max="9999999" inputmode="numeric" required>
                            </span>
                            @error('amount')<em class="field-error">{{ $message }}</em>@enderror
                        </label>
                        <label class="field">
                            <span>Tax / shipping</span>
                            <span class="input-group">
                                <span class="prefix">&yen;</span>
                                <input type="number" name="tax" value="{{ old('tax', 0) }}"
                                       min="0" max="9999999" inputmode="numeric">
                            </span>
                            @error('tax')<em class="field-error">{{ $message }}</em>@enderror
                        </label>
                    </div>
                    <p class="hint">Total = amount + tax. In production, use the server-side cart total.</p>
                </section>

                <section class="card">
                    <h2>Card details <span class="tag">Test environment</span></h2>
                    <label class="field">
                        <span>Card number</span>
                        <input type="text" id="card_no" @if ($directCard) name="card_no" @endif
                               value="{{ $directCard ? old('card_no', '4100000000000100') : '4100000000000100' }}"
                               inputmode="numeric" maxlength="19" placeholder="4100000000000100" required>
                        @if ($directCard)
                            @error('card_no')<em class="field-error">{{ $message }}</em>@enderror
                        @endif
                    </label>
                    <div class="field-row">
                        <label class="field">
                            <span>Expiry (YYMM)</span>
                            <input type="text" id="expire" @if ($directCard) name="expire" @endif
                                   value="{{ $directCard ? old('expire', '3012') : '3012' }}"
                                   inputmode="numeric" maxlength="4" placeholder="3012" required>
                            @if ($directCard)
                                @error('expire')<em class="field-error">{{ $message }}</em>@enderror
                            @endif
                        </label>
                        <label class="field">
                            <span>Security code</span>
                            <input type="text" id="security_code" @if ($directCard) name="security_code" @endif
                                   value="{{ $directCard ? old('security_code', '123') : '123' }}"
                                   inputmode="numeric" maxlength="4" placeholder="123">
                            @if ($directCard)
                                @error('security_code')<em class="field-error">{{ $message }}</em>@enderror
                            @endif
                        </label>
                    </div>
                    <label class="field">
                        <span>Cardholder name (required for 3-D Secure)</span>
                        <input type="text" id="holder_name" @if ($directCard) name="holder_name" @endif
                               value="{{ $directCard ? old('holder_name', 'TARO YAMADA') : 'TARO YAMADA' }}"
                               maxlength="50" placeholder="TARO YAMADA">
                        @if ($directCard)
                            @error('holder_name')<em class="field-error">{{ $message }}</em>@enderror
                        @endif
                    </label>
                    @unless ($directCard)
                        <input type="hidden" name="token" id="token" value="{{ old('token') }}">
                        @error('token')<em class="field-error">{{ $message }}</em>@enderror
                        <div id="token-error" class="alert alert-error" hidden></div>
                    @endunless
                    <p class="hint">
                        3DS success test card: <span class="mono">4100 0000 0000 0100</span> / expiry <span class="mono">3012</span>.
                        @unless ($directCard)
                            The number is sent straight from the browser to GMO and never stored on this server (MpToken.js).
                        @endunless
                    </p>
                </section>

                <button type="submit" id="pay-button" class="btn" @disabled(! $configured)>
                    Pay now
                </button>
            </div>

            <aside>
                <section class="card">
                    <h3>What happens when you click Pay</h3>
                    <ol class="steps">
                        <li><strong>Tokenize</strong> the card with MpToken.js in the browser.</li>
                        <li><strong>EntryTran</strong> reserves the transaction on GMO.</li>
                        <li><strong>ExecTran</strong> starts 3DS2 and returns a redirect URL.</li>
                        <li><strong>3DS</strong> authenticates the shopper with the issuer.</li>
                        <li><strong>SecureTran2</strong> finalizes and stores the result.</li>
                    </ol>
                    <p class="hint" style="margin-top:12px;">The result page replays every request and response.</p>
                </section>

                <section class="card notes">
                    <h3>Notes</h3>
                    <ul>
                        <li>3-D Secure 2.0 is enforced with <span class="mono">TdFlag=2</span>.</li>
                        <li>The issuer screen is only shown when the card requires it.</li>
                        <li>Webhooks from GMO confirm the final status.</li>
                        @if ($tdTenantName !== '')
                            <li>Issuer screen display name: {{ $tdTenantName }}</li>
                        @endif
                    </ul>
                </section>

                <section class="card notes">
                    <h3>Endpoint</h3>
                    <p class="mono break" style="margin:0;">{{ $endpoint }}</p>
                    <p class="hint" style="margin-top:8px;">GMO test API endpoint.</p>
                </section>
            </aside>
        </div>
    </form>

    @unless ($directCard)
        <script src="{{ $tokenJsUrl }}"></script>
        <script>
            // MpToken.js result codes: https://docs.gmo-pg.com/mulpay/docs/developer-support/mp-token/errorcode
            function gmoTokenErrorMessage(code) {
                switch (code) {
                    case '100':
                        return 'Enter the card number (100).';
                    case '101':
                    case '102':
                        return 'The card number must be 10-16 digits (' + code + '). In the test environment use 4100 0000 0000 0100.';
                    case '110':
                        return 'Enter the expiry date (110).';
                    case '111':
                    case '112':
                    case '113':
                        return 'The expiry date must be YYMM with month 01-12, for example 3012 (' + code + ').';
                    case '121':
                    case '122':
                        return 'The security code must be 3-4 digits (' + code + ').';
                    case '131':
                    case '132':
                        return 'The cardholder name must be half-width alphanumeric, 50 characters or fewer (' + code + ').';
                    case '180':
                    case '901':
                    case '902':
                        return 'The card service is unavailable (' + code + '). Please try again shortly.';
                    default:
                        return 'The card could not be verified (' + code + '). Check the number, expiry, and security code.';
                }
            }

            function gmoClientValidationError(card) {
                if (card.cardno.length < 10 || card.cardno.length > 16) {
                    return 'The card number must be 10-16 digits. In the test environment use 4100 0000 0000 0100.';
                }

                if (! /^\d{4}$/.test(card.expire) || Number(card.expire.slice(2)) < 1 || Number(card.expire.slice(2)) > 12) {
                    return 'The expiry date must be YYMM with month 01-12, for example 3012.';
                }

                if (card.securitycode !== '' && ! /^\d{3,4}$/.test(card.securitycode)) {
                    return 'The security code must be 3-4 digits.';
                }

                if (card.holdername !== '' && ! /^[\x20-\x7E]+$/.test(card.holdername)) {
                    return 'The cardholder name must be half-width alphanumeric.';
                }

                return null;
            }

            let gmoInitialized = false;
            let gmoSubmitting = false;

            function gmoTokenCallback(result) {
                const form = document.getElementById('gmo-checkout-form');
                const button = document.getElementById('pay-button');
                const errorBox = document.getElementById('token-error');

                if (result.resultCode !== '000') {
                    gmoSubmitting = false;
                    errorBox.textContent = gmoTokenErrorMessage(result.resultCode);
                    errorBox.hidden = false;
                    button.disabled = false;
                    button.textContent = 'Pay now';
                    return;
                }

                document.getElementById('token').value = result.tokenObject.token;
                form.submit();
            }

            (function () {
                const form = document.getElementById('gmo-checkout-form');
                const button = document.getElementById('pay-button');
                const errorBox = document.getElementById('token-error');

                form.addEventListener('submit', function (event) {
                    event.preventDefault();

                    if (gmoSubmitting) {
                        return;
                    }

                    errorBox.hidden = true;

                    if (typeof Multipayment === 'undefined') {
                        errorBox.textContent = 'The card library could not be loaded. Check your connection.';
                        errorBox.hidden = false;
                        return;
                    }

                    gmoSubmitting = true;
                    button.disabled = true;
                    button.textContent = 'Checking card details...';

                    if (! gmoInitialized) {
                        Multipayment.init(@json($shopId));
                        gmoInitialized = true;
                    }

                    const card = {
                        cardno: document.getElementById('card_no').value.replace(/\D/g, ''),
                        expire: document.getElementById('expire').value.replace(/\D/g, ''),
                        securitycode: document.getElementById('security_code').value.replace(/\D/g, ''),
                        holdername: document.getElementById('holder_name').value.trim(),
                    };

                    const invalid = gmoClientValidationError(card);

                    if (invalid !== null) {
                        errorBox.textContent = invalid;
                        errorBox.hidden = false;
                        gmoSubmitting = false;
                        button.disabled = false;
                        button.textContent = 'Pay now';
                        return;
                    }

                    if (card.securitycode === '') {
                        delete card.securitycode;
                    }

                    if (card.holdername === '') {
                        delete card.holdername;
                    }

                    Multipayment.getToken(card, gmoTokenCallback);
                });
            })();
        </script>
    @endunless
@endsection
