<?php

namespace Tests\Feature;

use App\Models\Order;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

final class GmoCardApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('services.gmo.site_id', 'tsite00062761');
        config()->set('services.gmo.site_pass', 'f7tz6w1fz6qa9fxbxfd9727h8dg2sce94f4s');
    }

    public function test_search_card_returns_parsed_cards_and_trace(): void
    {
        Http::fake([
            '*/payment/SearchCard.idPass' => Http::response(
                'CardSeq=0001|0002&DefaultFlag=1|0&CardName=VISA|MASTER'
                .'&CardNo=************1111|************2222&Expire=3012|3012'
                .'&HolderName=TARO YAMADA|JANE DOE'
            ),
        ]);

        $response = $this->getJson('/api/gmo/cards?member_id=member-1');

        $response->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('data.member_id', 'member-1')
            ->assertJsonPath('data.seq_mode', '1')
            ->assertJsonPath('data.count', 2)
            ->assertJsonPath('data.cards.0.card_seq', '0001')
            ->assertJsonPath('data.cards.0.is_default', true)
            ->assertJsonPath('data.cards.0.card_no', '************1111')
            ->assertJsonPath('data.cards.1.card_seq', '0002')
            ->assertJsonPath('data.cards.1.is_default', false)
            ->assertJsonPath('data.cards.1.brand', 'MASTER');

        $this->assertCount(1, $response->json('trace'));
        $this->assertSame('SearchCard', $response->json('trace.0.step'));
        $this->assertSame('***', $response->json('trace.0.request.SitePass'));
        $this->assertSame('member-1', $response->json('trace.0.request.MemberID'));

        Http::assertSent(fn ($request): bool => str_contains($request->url(), '/payment/SearchCard.idPass')
            && str_contains($request->body(), 'SeqMode=1'));
    }

    public function test_create_member_returns_created_json(): void
    {
        Http::fake([
            '*/payment/SaveMember.idPass' => Http::response('MemberID=member-1'),
        ]);

        $this->postJson('/api/gmo/members', ['member_id' => 'member-1'])
            ->assertStatus(201)
            ->assertJsonPath('ok', true)
            ->assertJsonPath('data.member_id', 'member-1')
            ->assertJsonPath('data.created', true)
            ->assertJsonPath('trace.0.step', 'SaveMember');

        Http::assertSent(fn ($request): bool => str_contains($request->url(), '/payment/SaveMember.idPass')
            && str_contains($request->body(), 'MemberID=member-1')
            && str_contains($request->body(), 'SiteID=tsite00062761')
            && str_contains($request->body(), 'SitePass='));
    }

    public function test_create_member_is_idempotent_when_already_registered(): void
    {
        Http::fake([
            '*/payment/SaveMember.idPass' => Http::response('ErrCode=E01&ErrInfo=E01390010'),
        ]);

        $this->postJson('/api/gmo/members', ['member_id' => 'member-1'])
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('data.created', false)
            ->assertJsonPath('trace.0.ok', false);
    }

    public function test_search_card_returns_empty_list_when_member_has_no_cards(): void
    {
        Http::fake([
            '*/payment/SearchCard.idPass' => Http::response('ErrCode=E01|E01&ErrInfo=E01240002'),
        ]);

        $this->getJson('/api/gmo/cards?member_id=member-1')
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('data.count', 0)
            ->assertJsonPath('data.cards', [])
            ->assertJsonPath('trace.0.ok', false);
    }

    public function test_search_card_keeps_missing_member_as_error(): void
    {
        Http::fake([
            '*/payment/SearchCard.idPass' => Http::response('ErrCode=E01&ErrInfo=E01390002'),
        ]);

        $this->getJson('/api/gmo/cards?member_id=member-1')
            ->assertStatus(422)
            ->assertJsonPath('ok', false)
            ->assertJsonPath('error.code', 'E01')
            ->assertJsonPath('error.info', 'E01390002');
    }

    public function test_search_card_hides_cards_flagged_as_deleted(): void
    {
        Http::fake([
            '*/payment/SearchCard.idPass' => Http::response(
                'CardSeq=0001|0002&DefaultFlag=0|0&CardNo=************1111|************2222'
                .'&Expire=3012|3012&DeleteFlag=0|1'
            ),
        ]);

        $this->getJson('/api/gmo/cards?member_id=member-1')
            ->assertOk()
            ->assertJsonPath('data.count', 1)
            ->assertJsonPath('data.cards.0.card_seq', '0001')
            ->assertJsonMissingPath('data.cards.1');
    }

    public function test_search_card_maps_gmo_error_to_error_json(): void
    {
        Http::fake([
            '*/payment/SearchCard.idPass' => Http::response('ErrCode=E41&ErrInfo=E41010001'),
        ]);

        $this->getJson('/api/gmo/cards?member_id=member-1')
            ->assertStatus(422)
            ->assertJsonPath('ok', false)
            ->assertJsonPath('error.type', 'gmo_api')
            ->assertJsonPath('error.code', 'E41')
            ->assertJsonPath('trace.0.ok', false)
            ->assertJsonPath('trace.0.response.ErrCode', 'E41');
    }

    public function test_register_card_uses_token_and_returns_success_json(): void
    {
        Http::fake([
            '*/payment/SaveCard.idPass' => Http::response('CardSeq=0001'),
        ]);

        $this->postJson('/api/gmo/cards', [
            'member_id' => 'member-1',
            'token' => 'TOKEN123456',
            'default' => true,
        ])
            ->assertStatus(201)
            ->assertJsonPath('ok', true)
            ->assertJsonPath('data.member_id', 'member-1')
            ->assertJsonPath('data.card_seq', '0001')
            ->assertJsonPath('data.is_default', true)
            ->assertJsonPath('trace.0.step', 'SaveCard');

        Http::assertSent(function ($request): bool {
            if (! str_contains($request->url(), '/payment/SaveCard.idPass')) {
                return false;
            }

            return str_contains($request->body(), 'Token=TOKEN123456')
                && str_contains($request->body(), 'MemberID=member-1')
                && str_contains($request->body(), 'DefaultFlag=1')
                && str_contains($request->body(), 'SiteID=tsite00062761')
                && ! str_contains($request->body(), 'CardNo=');
        });
    }

    public function test_register_card_returns_error_json(): void
    {
        Http::fake([
            '*/payment/SaveCard.idPass' => Http::response('ErrCode=E47&ErrInfo=E47010001'),
        ]);

        $this->postJson('/api/gmo/cards', [
            'member_id' => 'member-1',
            'token' => 'TOKEN123456',
        ])
            ->assertStatus(422)
            ->assertJsonPath('ok', false)
            ->assertJsonPath('error.code', 'E47')
            ->assertJsonPath('trace.0.step', 'SaveCard')
            ->assertJsonPath('trace.0.ok', false);
    }

    public function test_delete_card_returns_success_json(): void
    {
        Http::fake([
            '*/payment/DeleteCard.idPass' => Http::response('CardSeq=0001'),
        ]);

        $this->deleteJson('/api/gmo/cards/0001?member_id=member-1')
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('data.card_seq', '0001')
            ->assertJsonPath('data.deleted', true)
            ->assertJsonPath('trace.0.step', 'DeleteCard');

        Http::assertSent(fn ($request): bool => str_contains($request->url(), '/payment/DeleteCard.idPass')
            && str_contains($request->body(), 'CardSeq=0001')
            && str_contains($request->body(), 'MemberID=member-1'));
    }

    public function test_card_api_validates_token_and_cards_when_site_credentials_missing(): void
    {
        $this->postJson('/api/gmo/cards', ['member_id' => 'member-1'])
            ->assertStatus(422)
            ->assertJsonPath('error.type', 'validation');

        config()->set('services.gmo.site_pass', '');

        $this->getJson('/api/gmo/cards?member_id=member-1')
            ->assertStatus(503)
            ->assertJsonPath('error.type', 'config');
    }

    public function test_card_page_renders(): void
    {
        $this->get('/cards')
            ->assertOk()
            ->assertSee('Card vault')
            ->assertSee('Tokenize and register')
            ->assertSee('mp-token.js');
    }

    public function test_payments_page_and_detail_render(): void
    {
        $order = Order::create([
            'order_id' => 'PAY'.strtoupper(bin2hex(random_bytes(8))),
            'amount' => 1000,
            'tax' => 100,
            'job_cd' => 'AUTH',
            'status' => 'authorized',
        ]);

        $this->get('/payments')
            ->assertOk()
            ->assertSee('Payments')
            ->assertSee($order->order_id);

        $this->get(route('payments.show', $order))
            ->assertOk()
            ->assertSee('Authorized')
            ->assertSee($order->order_id);
    }
}
