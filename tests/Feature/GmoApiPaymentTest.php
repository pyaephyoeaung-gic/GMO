<?php

namespace Tests\Feature;

use App\Models\Order;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

final class GmoApiPaymentTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('services.gmo.shop_id', 'tshop00079615');
        config()->set('services.gmo.shop_pass', 'eayvv8ww2nv4f6x4ev7nuctvs5pu17g42cw2');
        config()->set('services.gmo.site_id', 'tsite00062761');
        config()->set('services.gmo.site_pass', 'f7tz6w1fz6qa9fxbxfd9727h8dg2sce94f4s');
    }

    private function order(string $status = 'authorized'): Order
    {
        return Order::create([
            'order_id' => 'ORD'.strtoupper(bin2hex(random_bytes(9))),
            'amount' => 1000,
            'tax' => 100,
            'job_cd' => 'AUTH',
            'status' => $status,
            'access_id' => 'AID123',
            'access_pass' => 'APASS123',
        ]);
    }

    public function test_create_payment_with_token_returns_success_json(): void
    {
        Http::fake([
            '*/payment/EntryTran.idPass' => Http::response('AccessID=AID123&AccessPass=APASS123'),
            '*/payment/ExecTran.idPass' => Http::response('ACS=0&TranID=TRX1'),
        ]);

        $response = $this->postJson('/api/gmo/payments', [
            'amount' => 1000,
            'tax' => 100,
            'token' => 'TOKEN123456',
        ]);

        $response->assertStatus(201)
            ->assertJsonPath('ok', true)
            ->assertJsonPath('data.status', 'authorized')
            ->assertJsonPath('data.total', 1100)
            ->assertJsonPath('data.requires_3ds', false)
            ->assertJsonPath('data.redirect_url', null)
            ->assertJsonPath('trace.0.step', 'EntryTran')
            ->assertJsonPath('trace.1.step', 'ExecTran');

        $this->assertCount(2, $response->json('trace'));

        Http::assertSent(fn ($request): bool => str_contains($request->url(), '/payment/ExecTran.idPass')
            && str_contains($request->body(), 'Token=TOKEN123456'));
    }

    public function test_create_payment_requiring_3ds_returns_redirect_url(): void
    {
        $redirect = 'https://pt01.mul-pay.jp/payment/Tds2StubCallback.idPass?transId=abc&t=def';

        Http::fake([
            '*/payment/EntryTran.idPass' => Http::response('AccessID=AID123&AccessPass=APASS123'),
            '*/payment/ExecTran.idPass' => Http::response('ACS=2&RedirectUrl='.$redirect),
        ]);

        $this->postJson('/api/gmo/payments', [
            'amount' => 1000,
            'token' => 'TOKEN123456',
        ])
            ->assertStatus(201)
            ->assertJsonPath('ok', true)
            ->assertJsonPath('data.requires_3ds', true)
            ->assertJsonPath('data.redirect_url', $redirect)
            ->assertJsonPath('data.status', 'authorizing');
    }

    public function test_create_payment_with_stored_card_sends_card_seq(): void
    {
        Http::fake([
            '*/payment/EntryTran.idPass' => Http::response('AccessID=AID123&AccessPass=APASS123'),
            '*/payment/ExecTran.idPass' => Http::response('ACS=0&TranID=TRX1'),
        ]);

        $this->postJson('/api/gmo/payments', [
            'amount' => 1000,
            'member_id' => 'member-1',
            'card_seq' => '0001',
        ])
            ->assertStatus(201)
            ->assertJsonPath('data.status', 'authorized');

        Http::assertSent(fn ($request): bool => str_contains($request->url(), '/payment/ExecTran.idPass')
            && str_contains($request->body(), 'CardSeq=0001')
            && str_contains($request->body(), 'MemberID=member-1')
            && str_contains($request->body(), 'SiteID=tsite00062761'));
    }

    public function test_create_payment_accepts_card_seq_zero(): void
    {
        Http::fake([
            '*/payment/EntryTran.idPass' => Http::response('AccessID=AID123&AccessPass=APASS123'),
            '*/payment/ExecTran.idPass' => Http::response('ACS=0&TranID=TRX1'),
        ]);

        $this->postJson('/api/gmo/payments', [
            'amount' => 1000,
            'member_id' => 'member-1',
            'card_seq' => '0',
        ])
            ->assertStatus(201)
            ->assertJsonPath('data.status', 'authorized');

        Http::assertSent(fn ($request): bool => str_contains($request->url(), '/payment/ExecTran.idPass')
            && str_contains($request->body(), 'CardSeq=0'));
    }

    public function test_create_payment_returns_error_json_for_gmo_failure(): void
    {
        Http::fake([
            '*/payment/EntryTran.idPass' => Http::response('AccessID=AID123&AccessPass=APASS123'),
            '*/payment/ExecTran.idPass' => Http::response('ErrCode=E21&ErrInfo=E21030001'),
        ]);

        $response = $this->postJson('/api/gmo/payments', [
            'amount' => 1000,
            'token' => 'TOKEN123456',
        ]);

        $response->assertStatus(422)
            ->assertJsonPath('ok', false)
            ->assertJsonPath('error.type', 'gmo_api')
            ->assertJsonPath('error.code', 'E21')
            ->assertJsonPath('trace.0.step', 'EntryTran')
            ->assertJsonPath('trace.1.step', 'ExecTran')
            ->assertJsonPath('trace.1.ok', false);

        $this->assertStringContainsString('3-D Secure', $response->json('error.message'));
        $this->assertSame('failed', Order::query()->latest('id')->first()->status);
    }

    public function test_create_payment_requires_token_or_stored_card(): void
    {
        Http::fake();

        $this->postJson('/api/gmo/payments', ['amount' => 1000])
            ->assertStatus(422)
            ->assertJsonPath('error.type', 'validation')
            ->assertJsonStructure(['error' => ['fields' => ['token']]]);

        Http::assertNothingSent();
    }

    public function test_capture_moves_authorized_order_to_captured(): void
    {
        Http::fake(['*/payment/AlterTran.idPass' => Http::response('TranID=TRX9')]);

        $order = $this->order('authorized');

        $this->postJson("/api/gmo/payments/{$order->order_id}/capture")
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('data.action', 'capture')
            ->assertJsonPath('data.status', 'captured')
            ->assertJsonPath('trace.0.step', 'AlterTran');

        $order->refresh();
        $this->assertSame('captured', $order->status);
        $this->assertSame('TRX9', $order->tran_id);
        $this->assertSame('AlterTran', $order->api_log[0]['steps'][0]['step']);
        $this->assertSame('SALES', $order->api_log[0]['steps'][0]['request']['JobCd']);
        $this->assertSame('***', $order->api_log[0]['steps'][0]['request']['ShopPass']);

        Http::assertSent(fn ($request): bool => str_contains($request->url(), '/payment/AlterTran.idPass')
            && str_contains($request->body(), 'ShopID=')
            && str_contains($request->body(), 'JobCd=SALES'));
    }

    public function test_void_moves_authorized_order_to_void(): void
    {
        Http::fake(['*/payment/AlterTran.idPass' => Http::response('TranID=TRX9')]);

        $order = $this->order('authorized');

        $this->postJson("/api/gmo/payments/{$order->order_id}/void")
            ->assertOk()
            ->assertJsonPath('data.status', 'void');

        $this->assertSame('void', $order->fresh()->status);
    }

    public function test_refund_moves_captured_order_to_returned(): void
    {
        Http::fake(['*/payment/AlterTran.idPass' => Http::response('TranID=TRX9')]);

        $order = $this->order('captured');

        $this->postJson("/api/gmo/payments/{$order->order_id}/refund")
            ->assertOk()
            ->assertJsonPath('data.status', 'returned');

        $this->assertSame('returned', $order->fresh()->status);
    }

    public function test_action_on_wrong_state_returns_409_without_calling_gmo(): void
    {
        Http::fake();

        $order = $this->order('pending');

        $this->postJson("/api/gmo/payments/{$order->order_id}/capture")
            ->assertStatus(409)
            ->assertJsonPath('error.type', 'invalid_state')
            ->assertJsonPath('error.http_status', 409);

        Http::assertNothingSent();
    }

    public function test_payments_list_and_detail_return_json(): void
    {
        $order = $this->order('authorized');

        $this->getJson('/api/gmo/payments')
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('data.0.order_id', $order->order_id);

        $this->getJson("/api/gmo/payments/{$order->order_id}")
            ->assertOk()
            ->assertJsonPath('data.order_id', $order->order_id)
            ->assertJsonPath('data.status', 'authorized')
            ->assertJsonPath('data.total', 1100);
    }

    public function test_web_capture_action_redirects_with_result(): void
    {
        Http::fake(['*/payment/AlterTran.idPass' => Http::response('TranID=TRX9')]);

        $order = $this->order('authorized');

        $this->post(route('payments.action', [$order, 'capture']))
            ->assertRedirect(route('payments.show', $order))
            ->assertSessionHas('action_result');

        $this->assertSame('captured', $order->fresh()->status);
    }
}
