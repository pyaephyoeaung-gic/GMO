<?php

namespace Tests\Feature;

use App\Models\Order;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class GmoPagesTest extends TestCase
{
    use RefreshDatabase;

    public function test_overview_page_renders_english_feature_cards(): void
    {
        $this->get('/')
            ->assertOk()
            ->assertSee('GMO Payment Gateway demo')
            ->assertSee('Card vault')
            ->assertSee('JSON API');
    }

    public function test_api_reference_page_renders(): void
    {
        $this->get('/api-docs')
            ->assertOk()
            ->assertSee('Endpoints')
            ->assertSee('/api/gmo/cards')
            ->assertSee('Success response')
            ->assertSee('Error response');
    }

    public function test_result_page_replays_the_gmo_trace(): void
    {
        $order = Order::create([
            'order_id' => 'TRACE'.strtoupper(bin2hex(random_bytes(8))),
            'amount' => 1000,
            'tax' => 0,
            'job_cd' => 'AUTH',
            'status' => 'authorized',
            'api_log' => [[
                'group' => 'payment',
                'at' => '2026-12-03T12:00:00+00:00',
                'steps' => [[
                    'step' => 'EntryTran',
                    'endpoint' => '/payment/EntryTran.idPass',
                    'request' => ['ShopID' => 'tshop00079615', 'ShopPass' => '***'],
                    'response' => ['AccessID' => 'AID1'],
                    'ok' => true,
                    'error' => null,
                    'http_status' => 200,
                    'duration_ms' => 120,
                    'at' => '2026-12-03T12:00:00+00:00',
                ]],
            ]],
        ]);

        $this->get(route('payments.show', $order))
            ->assertOk()
            ->assertSee('GMO request / response trace')
            ->assertSee('EntryTran')
            ->assertSee('/payment/EntryTran.idPass')
            ->assertSee('Capture payment');
    }
}
