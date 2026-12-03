<?php

namespace App\Http\Controllers\Gmo;

use App\Http\Controllers\Controller;
use App\Services\Gmo\Exceptions\GmoApiException;
use App\Services\Gmo\Exceptions\GmoTransportException;
use App\Services\Gmo\GmoPaymentService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

final class GmoCallbackController extends Controller
{
    public function __construct(private readonly GmoPaymentService $payments)
    {
    }

    public function handle(Request $request): RedirectResponse|Response
    {
        $accessId = $request->input('AccessID');
        $sessionOrderId = $request->session()->pull('gmo_order_id');

        $order = $this->payments->findCallbackOrder(
            is_string($accessId) ? $accessId : null,
            is_string($sessionOrderId) ? $sessionOrderId : null
        );

        $request->session()->put('gmo_view_order', $order->order_id);

        try {
            $this->payments->completeThreeDs($order);
        } catch (GmoApiException $e) {
            report($e);
            $order->forceFill(['status' => 'failed'])->save();

            return redirect()
                ->route('checkout.result', $order)
                ->withErrors(['payment' => '3-D Secure authentication could not be completed.']);
        } catch (GmoTransportException $e) {
            report($e);

            if ($request->isMethod('post')) {
                return response('1', 503, ['Content-Type' => 'text/plain; charset=UTF-8']);
            }

            return redirect()
                ->route('checkout.result', $order)
                ->withErrors(['payment' => 'We are confirming the payment result. Please check again shortly.']);
        }

        return redirect()->route('checkout.result', $order);
    }
}
