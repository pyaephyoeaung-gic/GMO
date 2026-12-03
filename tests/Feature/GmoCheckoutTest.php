<?php

namespace Tests\Feature;

use App\Models\Order;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

final class GmoCheckoutTest extends TestCase
{
    use RefreshDatabase;

    private function order(string $status = 'captured'): Order
    {
        return Order::create([
            'order_id' => 'TEST'.strtoupper(bin2hex(random_bytes(10))),
            'amount' => 1000,
            'tax' => 100,
            'job_cd' => 'AUTH',
            'status' => $status,
            'tran_id' => 'T123456789',
            'paid_at' => $status === 'captured' ? now() : null,
        ]);
    }

    public function test_checkout_page_renders(): void
    {
        $this->get('/checkout')
            ->assertOk()
            ->assertSee('Checkout')
            ->assertSee('card_no')
            ->assertSee('mp-token.js')
            ->assertSee('name="token"', false);
    }

    public function test_token_is_required_when_direct_card_is_disabled(): void
    {
        config()->set('services.gmo.allow_direct_card', false);
        config()->set('services.gmo.shop_id', 'tshop00079615');
        config()->set('services.gmo.shop_pass', 'eayvv8ww2nv4f6x4ev7nuctvs5pu17g42cw2');

        $this->from('/checkout')
            ->post('/checkout', ['amount' => 1000, 'tax' => 0])
            ->assertRedirect('/checkout')
            ->assertSessionHasErrors('token');

        $this->assertSame(0, Order::query()->count());
    }

    public function test_checkout_sends_the_token_instead_of_the_card_number(): void
    {
        config()->set('services.gmo.allow_direct_card', false);
        config()->set('services.gmo.shop_id', 'tshop00079615');
        config()->set('services.gmo.shop_pass', 'eayvv8ww2nv4f6x4ev7nuctvs5pu17g42cw2');

        Http::fake([
            '*/payment/EntryTran.idPass' => Http::response('AccessID=AID123&AccessPass=APASS123'),
            '*/payment/ExecTran.idPass' => Http::response('ACS=1&RedirectUrl=https://3ds.example.test/auth'),
        ]);

        $this->post('/checkout', [
            'amount' => 1000,
            'tax' => 0,
            'token' => 'MP_TOKEN_ABC',
        ])->assertRedirect('https://3ds.example.test/auth');

        Http::assertSent(function ($request): bool {
            if (! str_contains($request->url(), '/payment/ExecTran.idPass')) {
                return false;
            }

            return str_contains($request->body(), 'Token=MP_TOKEN_ABC')
                && ! str_contains($request->body(), 'CardNo=');
        });

        $this->assertSame('authorizing', Order::query()->sole()->status);
    }

    public function test_3ds_redirect_url_keeps_its_own_query_string(): void
    {
        config()->set('services.gmo.allow_direct_card', false);
        config()->set('services.gmo.shop_id', 'tshop00079615');
        config()->set('services.gmo.shop_pass', 'eayvv8ww2nv4f6x4ev7nuctvs5pu17g42cw2');

        $redirect = 'https://pt01.mul-pay.jp/payment/Tds2StubCallback.idPass?transId=abc&t=def';

        Http::fake([
            '*/payment/EntryTran.idPass' => Http::response('AccessID=AID123&AccessPass=APASS123'),
            '*/payment/ExecTran.idPass' => Http::response('ACS=2&RedirectUrl='.$redirect),
        ]);

        $this->post('/checkout', [
            'amount' => 1000,
            'tax' => 0,
            'token' => 'MP_TOKEN_ABC',
        ])->assertRedirect($redirect);
    }

    public function test_shop_that_rejects_raw_card_numbers_is_explained(): void
    {
        config()->set('services.gmo.allow_direct_card', true);
        config()->set('services.gmo.shop_id', 'tshop00079615');
        config()->set('services.gmo.shop_pass', 'eayvv8ww2nv4f6x4ev7nuctvs5pu17g42cw2');

        Http::fake([
            '*/payment/EntryTran.idPass' => Http::response('AccessID=AID123&AccessPass=APASS123'),
            '*/payment/ExecTran.idPass' => Http::response('ErrCode=E61&ErrInfo=E61040001'),
        ]);

        $this->from('/checkout')->post('/checkout', [
            'amount' => 1000,
            'tax' => 0,
            'card_no' => '4111111111111111',
            'expire' => '3012',
            'security_code' => '123',
        ])->assertRedirect();

        $this->assertStringContainsString('E61040001', session('errors')->first('payment'));
    }

    public function test_checkout_blocks_when_credentials_missing(): void
    {
        config()->set('services.gmo.allow_direct_card', true);
        config()->set('services.gmo.shop_pass', '');

        $this->from('/checkout')->post('/checkout', [
            'amount' => 1000,
            'tax' => 0,
            'card_no' => '4111111111111111',
            'expire' => '3012',
            'security_code' => '123',
        ])
            ->assertRedirect('/checkout')
            ->assertSessionHasErrors('payment');

        $this->assertSame(0, Order::query()->count());
    }

    public function test_checkout_blocks_when_shop_password_contains_symbols(): void
    {
        config()->set('services.gmo.allow_direct_card', true);
        config()->set('services.gmo.shop_id', 'tshop00079615');
        config()->set('services.gmo.shop_pass', 'Jdvp345@gmail.com');

        $this->get('/checkout')->assertSee('half-width alphanumeric');

        $this->from('/checkout')->post('/checkout', [
            'amount' => 1000,
            'tax' => 0,
            'card_no' => '4111111111111111',
            'expire' => '3012',
            'security_code' => '123',
        ])
            ->assertRedirect('/checkout')
            ->assertSessionHasErrors(['payment' => 'GMO_SHOP_PASS must be half-width alphanumeric and 64 characters or fewer. Symbols are rejected by GMO (E01/E01020008).']);

        $this->assertSame(0, Order::query()->count());
    }

    public function test_result_page_is_session_guarded(): void
    {
        $order = $this->order();

        $this->get(route('checkout.result', $order))->assertForbidden();

        $this->withSession(['gmo_view_order' => $order->order_id])
            ->get(route('checkout.result', $order))
            ->assertOk()
            ->assertSee('Paid')
            ->assertSee($order->order_id);
    }

    public function test_webhook_acknowledges_and_deduplicates(): void
    {
        config()->set('services.gmo.webhook_ips', []);

        $payload = [
            'OrderID' => 'ORDER1',
            'Status' => 'CAPTURE',
            'TranID' => 'T1',
            'TranDate' => '20261203120000',
        ];

        $this->post('/webhooks/gmo', $payload)->assertOk()->assertSee('0');
        $this->post('/webhooks/gmo', $payload)->assertOk()->assertSee('0');

        $this->assertSame(1, DB::table('webhook_events')->count());
    }

    public function test_callback_without_identifiers_is_not_found(): void
    {
        $this->get('/gmo/callback')->assertNotFound();
    }
}
