<?php

namespace App\Http\Controllers\Gmo;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Services\Gmo\Exceptions\GmoApiException;
use App\Services\Gmo\Exceptions\GmoTransportException;
use App\Services\Gmo\GmoErrorMessages;
use App\Services\Gmo\GmoPaymentService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use LogicException;

final class PaymentPageController extends Controller
{
    public function __construct(private readonly GmoPaymentService $payments)
    {
    }

    public function index(): View
    {
        return view('gmo.payments', [
            'orders' => Order::query()->latest('id')->take(50)->get(),
            'events' => DB::table('webhook_events')->latest('id')->take(10)->get(),
        ]);
    }

    public function show(Order $order): View
    {
        return view('gmo.result', ['order' => $order]);
    }

    public function action(Order $order, string $action): RedirectResponse
    {
        try {
            match ($action) {
                'capture' => $this->payments->capture($order),
                'void' => $this->payments->void($order),
                'refund' => $this->payments->refund($order),
                default => throw new LogicException('Unknown action.'),
            };
        } catch (LogicException $e) {
            return $this->back($order, $action, 'invalid_state', 409, $e->getMessage());
        } catch (GmoApiException $e) {
            return $this->back($order, $action, 'gmo_api', 422, GmoErrorMessages::for($e), [
                'code' => $e->errCode(),
                'info' => $e->errInfo(),
            ]);
        } catch (GmoTransportException $e) {
            return $this->back($order, $action, 'transport', 502, $e->getMessage());
        }

        $order->refresh();

        return redirect()
            ->route('payments.show', $order)
            ->with('action_result', [
                'ok' => true,
                'action' => $action,
                'data' => [
                    'order_id' => $order->order_id,
                    'status' => $order->status,
                    'paid_at' => $order->paid_at?->toIso8601String(),
                ],
                'trace' => $this->lastTrace($order),
            ]);
    }

    private function back(Order $order, string $action, string $type, int $status, string $message, array $extra = []): RedirectResponse
    {
        $order->refresh();

        return redirect()
            ->route('payments.show', $order)
            ->with('action_result', [
                'ok' => false,
                'action' => $action,
                'error' => array_merge([
                    'type' => $type,
                    'message' => $message,
                    'http_status' => $status,
                ], $extra),
                'trace' => $this->lastTrace($order),
            ]);
    }

    /** @return array<int, array<string, mixed>> */
    private function lastTrace(Order $order): array
    {
        $groups = $order->api_log ?? [];
        $last = end($groups);

        return is_array($last) ? ($last['steps'] ?? []) : [];
    }
}
