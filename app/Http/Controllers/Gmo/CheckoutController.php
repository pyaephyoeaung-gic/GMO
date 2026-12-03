<?php

namespace App\Http\Controllers\Gmo;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Services\Gmo\Exceptions\GmoApiException;
use App\Services\Gmo\Exceptions\GmoTransportException;
use App\Services\Gmo\GmoErrorMessages;
use App\Services\Gmo\GmoPaymentService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

final class CheckoutController extends Controller
{
    public function __construct(private readonly GmoPaymentService $payments)
    {
    }

    public function create(): View
    {
        $credentialError = GmoErrorMessages::shopConfigError();

        return view('gmo.checkout', [
            'configured' => $credentialError === null,
            'credentialError' => $credentialError,
            'directCard' => (bool) config('services.gmo.allow_direct_card'),
            'shopId' => (string) config('services.gmo.shop_id'),
            'tokenJsUrl' => (string) config('services.gmo.token_js_url', ''),
            'tdTenantName' => (string) config('services.gmo.td_tenant_name', ''),
            'endpoint' => (string) config('services.gmo.endpoint', ''),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $directCard = (bool) config('services.gmo.allow_direct_card');

        $rules = [
            // Replace amount/tax with totals from the server-side cart.
            'amount' => ['required', 'integer', 'min:1', 'max:9999999'],
            'tax' => ['nullable', 'integer', 'min:0', 'max:9999999'],
        ];

        if ($directCard) {
            $rules += [
                'card_no' => ['required', 'digits_between:12,19'],
                'expire' => ['required', 'digits:4'],
                'holder_name' => ['nullable', 'string', 'max:50'],
                'security_code' => ['nullable', 'digits_between:3,4'],
            ];
        } else {
            $rules['token'] = ['required', 'string', 'max:128'];
        }

        $data = $request->validate($rules);

        $credentialError = GmoErrorMessages::shopConfigError();

        if ($credentialError !== null) {
            return back()
                ->withInput()
                ->withErrors(['payment' => $credentialError]);
        }

        $payment = $directCard
            ? array_filter([
                'CardNo' => preg_replace('/\D/', '', (string) $data['card_no']),
                'Expire' => (string) $data['expire'],
                'HolderName' => $data['holder_name'] ?? null,
                'SecurityCode' => $data['security_code'] ?? null,
            ], static fn ($value): bool => $value !== null && $value !== '')
            : [
                'Token' => (string) $data['token'],
            ];

        $order = $this->payments->createOrder(
            (int) $data['amount'],
            (int) ($data['tax'] ?? 0)
        );

        $request->session()->put([
            'gmo_order_id' => $order->order_id,
            'gmo_view_order' => $order->order_id,
        ]);

        try {
            $redirectUrl = $this->payments->begin($order, $payment);
        } catch (GmoApiException $e) {
            report($e);
            $order->forceFill(['status' => 'failed'])->save();

            return redirect()
                ->route('checkout.result', $order)
                ->withErrors(['payment' => GmoErrorMessages::for($e)]);
        } catch (GmoTransportException $e) {
            report($e);
            $order->forceFill(['status' => 'unknown'])->save();

            return redirect()
                ->route('checkout.result', $order)
                ->withErrors(['payment' => 'We could not confirm the payment status. Please check again shortly.']);
        }

        if ($redirectUrl !== null) {
            return redirect()->away($redirectUrl);
        }

        return redirect()->route('checkout.result', $order);
    }

    public function result(Request $request, Order $order): View
    {
        $allowed = $request->session()->get('gmo_order_id') === $order->order_id
            || $request->session()->get('gmo_view_order') === $order->order_id;

        abort_unless($allowed, 403);

        return view('gmo.result', ['order' => $order]);
    }
}
