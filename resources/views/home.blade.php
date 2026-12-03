@extends('layouts.app')

@section('title', 'Overview')

@section('content')
    <section class="hero">
        <h1>GMO Payment Gateway demo</h1>
        <p>
            A standard Laravel app wired to PG Multi-Payment Service (idPass). Every click shows the
            exact GMO request and response, so you can follow the protocol step by step.
        </p>
        <div class="chips">
            <span class="chip mono">{{ $endpoint }}</span>
            <span class="chip">3-D Secure 2.0</span>
            <span class="chip">MpToken.js tokenization</span>
            <span class="chip">Shift_JIS idPass</span>
        </div>
    </section>

    @unless ($paymentsConfigured && $cardsConfigured)
        <div class="alert alert-warn">
            <strong>Credentials incomplete.</strong>
            @unless ($paymentsConfigured)
                Shop ID / password are missing or malformed (GMO_SHOP_ID / GMO_SHOP_PASS).
            @endunless
            @unless ($cardsConfigured)
                Site ID / password are missing or malformed for card registration (GMO_SITE_ID / GMO_SITE_PASS).
            @endunless
        </div>
    @endunless

    <div class="feature-grid">
        <section class="card feature">
            <h2>1. 3-D Secure checkout <span class="tag">EntryTran &rarr; ExecTran &rarr; SecureTran2</span></h2>
            <p>Tokenize a card in the browser, authorize it with 3-D Secure 2.0, and inspect every API call.</p>
            <ol class="steps">
                <li><strong>Tokenize</strong> the card in the browser with MpToken.js.</li>
                <li><strong>EntryTran</strong> reserves the transaction on GMO.</li>
                <li><strong>ExecTran</strong> starts authorization and returns the 3DS redirect.</li>
                <li><strong>3DS</strong> sends the shopper to the card issuer and back.</li>
                <li><strong>SecureTran2</strong> finalizes the payment and stores the result.</li>
            </ol>
            <div class="row-actions">
                <a href="{{ route('checkout.create') }}" class="btn-ghost">Open checkout</a>
            </div>
        </section>

        <section class="card feature">
            <h2>2. Card vault <span class="tag">SaveCard &middot; SearchCard &middot; DeleteCard</span></h2>
            <p>Register a card against a member ID, list masked stored cards, and delete them.</p>
            <ol class="steps">
                <li><strong>SaveMember</strong> creates the member under SiteID + MemberID.</li>
                <li><strong>Tokenize</strong> the new card with MpToken.js.</li>
                <li><strong>SaveCard</strong> stores it under that member.</li>
                <li><strong>SearchCard</strong> lists masked numbers and card sequences.</li>
                <li><strong>DeleteCard</strong> removes a stored card by sequence.</li>
            </ol>
            <div class="row-actions">
                <a href="{{ route('cards.index') }}" class="btn-ghost">Open card vault</a>
            </div>
        </section>

        <section class="card feature">
            <h2>3. Payments &amp; actions <span class="tag">AlterTran</span></h2>
            <p>Track orders locally, then capture, cancel, or refund an authorized payment on GMO.</p>
            <ol class="steps">
                <li><strong>Authorized</strong> orders can be captured or voided.</li>
                <li><strong>Captured</strong> orders can be refunded.</li>
                <li>Every action returns its own request/response trace.</li>
            </ol>
            <div class="row-actions">
                <a href="{{ route('payments.index') }}" class="btn-ghost">Open payments</a>
            </div>
        </section>

        <section class="card feature">
            <h2>4. JSON API <span class="tag">Success &amp; error envelopes</span></h2>
            <p>Call the same flows as a stateless JSON API with a consistent success/error contract.</p>
            <ol class="steps">
                <li><strong>Success</strong>: <span class="mono">{ ok: true, data, trace }</span></li>
                <li><strong>Error</strong>: <span class="mono">{ ok: false, error, trace }</span></li>
                <li>Try requests live from the API reference page.</li>
            </ol>
            <div class="row-actions">
                <a href="{{ route('api.docs') }}" class="btn-ghost">Open API reference</a>
            </div>
        </section>
    </div>
@endsection
