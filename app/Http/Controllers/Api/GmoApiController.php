<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Services\Gmo\Exceptions\GmoApiException;
use App\Services\Gmo\Exceptions\GmoTransportException;
use App\Services\Gmo\GmoCardService;
use App\Services\Gmo\GmoErrorMessages;
use App\Services\Gmo\GmoPaymentService;
use App\Services\Gmo\GmoTrace;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use LogicException;

final class GmoApiController extends Controller
{
    public function __construct(
        private readonly GmoPaymentService $payments,
        private readonly GmoCardService $cards,
        private readonly GmoTrace $trace
    ) {
    }

    public function listPayments(): JsonResponse
    {
        $orders = Order::query()
            ->latest('id')
            ->take(50)
            ->get()
            ->map(fn (Order $order): array => $this->orderPayload($order))
            ->all();

        return $this->success($orders);
    }

    public function createPayment(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'amount' => ['required', 'integer', 'min:1', 'max:9999999'],
            'tax' => ['nullable', 'integer', 'min:0', 'max:9999999'],
            'token' => ['nullable', 'string', 'max:128', 'required_without:card_seq'],
            'member_id' => ['nullable', 'string', 'max:60', 'required_with:card_seq'],
            'card_seq' => ['nullable', 'digits_between:1,4'],
        ]);

        if ($validator->fails()) {
            return $this->validationError($validator->errors()->toArray());
        }

        $data = $validator->validated();
        // CardSeq "0" is valid and falsy: check presence, not emptiness.
        $usesStoredCard = array_key_exists('card_seq', $data) && $data['card_seq'] !== null;

        $configError = GmoErrorMessages::shopConfigError()
            ?? ($usesStoredCard ? GmoErrorMessages::siteConfigError() : null);

        if ($configError !== null) {
            return $this->error('config', $configError, 503);
        }

        $payment = $usesStoredCard
            ? [
                'SiteID' => (string) config('services.gmo.site_id'),
                'SitePass' => (string) config('services.gmo.site_pass'),
                'MemberID' => (string) $data['member_id'],
                'CardSeq' => (string) $data['card_seq'],
            ]
            : ['Token' => (string) $data['token']];

        $order = $this->payments->createOrder(
            (int) $data['amount'],
            (int) ($data['tax'] ?? 0)
        );

        try {
            $redirectUrl = $this->payments->begin($order, $payment);
        } catch (GmoApiException $e) {
            $order->forceFill(['status' => 'failed'])->save();

            return $this->error('gmo_api', GmoErrorMessages::for($e), 422, $this->traceFrom($order), [
                'code' => $e->errCode(),
                'info' => $e->errInfo(),
                'order_id' => $order->order_id,
            ]);
        } catch (GmoTransportException $e) {
            $order->forceFill(['status' => 'unknown'])->save();

            return $this->error('transport', $e->getMessage(), 502, $this->traceFrom($order), [
                'order_id' => $order->order_id,
            ]);
        }

        $order->refresh();

        return response()->json([
            'ok' => true,
            'data' => [
                'order_id' => $order->order_id,
                'status' => $order->status,
                'amount' => (int) $order->amount,
                'tax' => (int) $order->tax,
                'total' => $order->totalAmount(),
                'requires_3ds' => $redirectUrl !== null,
                'redirect_url' => $redirectUrl,
            ],
            'trace' => $this->traceFrom($order),
        ], 201);
    }

    public function showPayment(Order $order): JsonResponse
    {
        return response()->json([
            'ok' => true,
            'data' => $this->orderPayload($order),
            'trace' => $this->traceFrom($order),
        ]);
    }

    public function capture(Order $order): JsonResponse
    {
        return $this->runAction($order, 'capture');
    }

    public function void(Order $order): JsonResponse
    {
        return $this->runAction($order, 'void');
    }

    public function refund(Order $order): JsonResponse
    {
        return $this->runAction($order, 'refund');
    }

    public function createMember(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'member_id' => ['nullable', 'string', 'max:60'],
        ]);

        if ($validator->fails()) {
            return $this->validationError($validator->errors()->toArray());
        }

        $configError = GmoErrorMessages::siteConfigError();

        if ($configError !== null) {
            return $this->error('config', $configError, 503);
        }

        $memberId = GmoCardService::memberId((string) $request->input('member_id', ''));

        try {
            $result = $this->cards->createMember($memberId);
        } catch (GmoApiException $e) {
            return $this->cardError($e);
        } catch (GmoTransportException $e) {
            return $this->error('transport', $e->getMessage(), 502, $this->trace->pull());
        }

        return response()->json([
            'ok' => true,
            'data' => [
                'member_id' => $memberId,
                'created' => $result['created'],
                'raw' => $result['raw'],
            ],
            'trace' => $result['trace'],
        ], $result['created'] ? 201 : 200);
    }

    public function listCards(Request $request): JsonResponse
    {
        $configError = GmoErrorMessages::siteConfigError();

        if ($configError !== null) {
            return $this->error('config', $configError, 503);
        }

        $memberId = GmoCardService::memberId((string) $request->query('member_id', ''));

        try {
            $result = $this->cards->list($memberId);
        } catch (GmoApiException $e) {
            return $this->cardError($e);
        } catch (GmoTransportException $e) {
            return $this->error('transport', $e->getMessage(), 502, $this->trace->pull());
        }

        return $this->success([
            'member_id' => $memberId,
            'seq_mode' => '1',
            'count' => count($result['cards']),
            'cards' => $result['cards'],
            'raw' => $result['raw'],
        ], $result['trace']);
    }

    public function storeCard(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'member_id' => ['nullable', 'string', 'max:60'],
            'token' => ['required', 'string', 'max:128'],
            'default' => ['nullable', 'boolean'],
        ]);

        if ($validator->fails()) {
            return $this->validationError($validator->errors()->toArray());
        }

        $configError = GmoErrorMessages::siteConfigError();

        if ($configError !== null) {
            return $this->error('config', $configError, 503);
        }

        $data = $validator->validated();
        $memberId = GmoCardService::memberId((string) ($data['member_id'] ?? ''));

        try {
            $result = $this->cards->register(
                $memberId,
                ['Token' => (string) $data['token']],
                (bool) ($data['default'] ?? false)
            );
        } catch (GmoApiException $e) {
            return $this->cardError($e);
        } catch (GmoTransportException $e) {
            return $this->error('transport', $e->getMessage(), 502, $this->trace->pull());
        }

        return response()->json([
            'ok' => true,
            'data' => [
                'member_id' => $memberId,
                'card_seq' => $result['card_seq'],
                'is_default' => (bool) ($data['default'] ?? false),
                'raw' => $result['raw'],
            ],
            'trace' => $result['trace'],
        ], 201);
    }

    public function destroyCard(Request $request, string $cardSeq): JsonResponse
    {
        $validator = Validator::make(
            array_merge($request->all(), ['card_seq' => $cardSeq]),
            [
                'member_id' => ['required', 'string', 'max:60'],
                'card_seq' => ['required', 'digits_between:1,4'],
            ]
        );

        if ($validator->fails()) {
            return $this->validationError($validator->errors()->toArray());
        }

        $configError = GmoErrorMessages::siteConfigError();

        if ($configError !== null) {
            return $this->error('config', $configError, 503);
        }

        $memberId = GmoCardService::memberId((string) $request->input('member_id'));

        try {
            $result = $this->cards->delete($memberId, $cardSeq);
        } catch (GmoApiException $e) {
            return $this->cardError($e);
        } catch (GmoTransportException $e) {
            return $this->error('transport', $e->getMessage(), 502, $this->trace->pull());
        }

        return $this->success([
            'member_id' => $memberId,
            'card_seq' => $result['card_seq'],
            'deleted' => true,
            'raw' => $result['raw'],
        ], $result['trace']);
    }

    private function runAction(Order $order, string $action): JsonResponse
    {
        try {
            match ($action) {
                'capture' => $this->payments->capture($order),
                'void' => $this->payments->void($order),
                'refund' => $this->payments->refund($order),
            };
        } catch (LogicException $e) {
            return $this->error('invalid_state', $e->getMessage(), 409, [], [
                'order_id' => $order->order_id,
                'status' => $order->status,
            ]);
        } catch (GmoApiException $e) {
            $order->refresh();

            return $this->error('gmo_api', GmoErrorMessages::for($e), 422, $this->traceFrom($order), [
                'code' => $e->errCode(),
                'info' => $e->errInfo(),
                'order_id' => $order->order_id,
            ]);
        } catch (GmoTransportException $e) {
            $order->refresh();

            return $this->error('transport', $e->getMessage(), 502, $this->traceFrom($order), [
                'order_id' => $order->order_id,
            ]);
        }

        $order->refresh();

        return response()->json([
            'ok' => true,
            'data' => [
                'order_id' => $order->order_id,
                'action' => $action,
                'status' => $order->status,
                'paid_at' => $order->paid_at?->toIso8601String(),
            ],
            'trace' => $this->traceFrom($order),
        ]);
    }

    private function cardError(GmoApiException $e): JsonResponse
    {
        return $this->error('gmo_api', GmoErrorMessages::for($e), 422, $this->trace->pull(), [
            'code' => $e->errCode(),
            'info' => $e->errInfo(),
        ]);
    }

    /** @return array<string, mixed> */
    private function orderPayload(Order $order): array
    {
        return [
            'order_id' => $order->order_id,
            'status' => $order->status,
            'amount' => (int) $order->amount,
            'tax' => (int) $order->tax,
            'total' => $order->totalAmount(),
            'tran_id' => $order->tran_id,
            'paid_at' => $order->paid_at?->toIso8601String(),
            'created_at' => $order->created_at?->toIso8601String(),
        ];
    }

    /** @return array<int, array<string, mixed>> */
    private function traceFrom(Order $order): array
    {
        $groups = $order->api_log ?? [];
        $last = end($groups);

        return is_array($last) ? ($last['steps'] ?? []) : [];
    }

    private function success(array $data, array $trace = []): JsonResponse
    {
        return response()->json(['ok' => true, 'data' => $data, 'trace' => $trace]);
    }

    private function validationError(array $fields): JsonResponse
    {
        return $this->error('validation', 'The request body is invalid.', 422, [], ['fields' => $fields]);
    }

    private function error(string $type, string $message, int $status, array $trace = [], array $extra = []): JsonResponse
    {
        return response()->json([
            'ok' => false,
            'error' => array_merge([
                'type' => $type,
                'message' => $message,
                'http_status' => $status,
            ], $extra),
            'trace' => $trace,
        ], $status);
    }
}
