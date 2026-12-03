<?php

namespace App\Services\Gmo;

use App\Models\Order;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use InvalidArgumentException;
use LogicException;

final class GmoPaymentService
{
    private const FINAL_STATUSES = ['captured', 'void', 'returned', 'failed'];

    private const STATUS_RANK = [
        'pending' => 0,
        'authorizing' => 1,
        'unknown' => 1,
        'checked' => 1,
        'authorized' => 2,
        'captured' => 3,
        'void' => 4,
        'returned' => 4,
        'failed' => 4,
    ];

    public function __construct(
        private readonly GmoClient $client,
        private readonly GmoTrace $trace
    ) {
    }

    public function createOrder(int $amount, int $tax, array $attributes = []): Order
    {
        return Order::create(array_merge([
            'order_id' => (string) Str::ulid(),
            'amount' => $amount,
            'tax' => $tax,
            'job_cd' => GmoClient::JOB_AUTH,
            'status' => 'pending',
        ], $attributes));
    }

    /**
     * @param  array<string, string>  $payment  Token/TokenType or CardNo/Expire/... or SiteID/SitePass/MemberID/CardSeq.
     * @return string|null 3DS RedirectUrl, or null when no redirect is required.
     */
    public function begin(Order $order, array $payment): ?string
    {
        if ($order->status !== 'pending' || $order->access_id !== null) {
            throw new LogicException('Order is not payable.');
        }

        try {
            $entry = $this->client->entryTran(
                $order->order_id,
                (int) $order->amount,
                (int) $order->tax,
                $order->job_cd ?: GmoClient::JOB_AUTH
            );

            $order->forceFill([
                'access_id' => $entry['AccessID'],
                'access_pass' => $entry['AccessPass'],
                'status' => 'authorizing',
            ])->save();

            $exec = $this->client->execTran(
                $entry['AccessID'],
                $entry['AccessPass'],
                $order->order_id,
                route('gmo.callback'),
                $payment
            );
        } catch (\Throwable $e) {
            $this->persistTrace($order, 'payment');
            throw $e;
        }

        $this->persistTrace($order, 'payment');

        if (($exec['ACS'] ?? '0') !== '0' && ! empty($exec['RedirectUrl'])) {
            return (string) $exec['RedirectUrl'];
        }

        $this->applyExecResult($order, $exec);

        return null;
    }

    public function findCallbackOrder(?string $accessId, ?string $orderId): Order
    {
        $query = Order::query();

        if ($accessId !== null && $accessId !== '') {
            $query->where('access_id', $accessId);
        } elseif ($orderId !== null && $orderId !== '') {
            $query->where('order_id', $orderId);
        } else {
            throw new ModelNotFoundException();
        }

        return $query->firstOrFail();
    }

    public function completeThreeDs(Order $order): Order
    {
        if (in_array($order->status, self::FINAL_STATUSES, true)) {
            return $order;
        }

        if ($order->status !== 'authorizing' || $order->access_id === null || $order->access_pass === null) {
            throw new LogicException("Order {$order->order_id} is not awaiting 3DS completion.");
        }

        try {
            $result = $this->client->secureTran2($order->access_id, $order->access_pass);
        } catch (\Throwable $e) {
            $this->persistTrace($order, '3ds-complete');
            throw $e;
        }

        $this->persistTrace($order, '3ds-complete');
        $this->applyExecResult($order, $result);

        return $order;
    }

    public function capture(Order $order): Order
    {
        if ($order->status !== 'authorized') {
            throw new LogicException('Only authorized payments can be captured.');
        }

        // AlterTran captures an AUTH with SALES (実売上); CAPTURE is the
        // immediate-sale JobCd used at EntryTran, which AUTH transactions reject.
        return $this->alter($order, GmoClient::JOB_SALES, 'captured', true);
    }

    public function void(Order $order): Order
    {
        if (! in_array($order->status, ['authorized', 'checked'], true)) {
            throw new LogicException('Only authorized payments can be voided.');
        }

        return $this->alter($order, GmoClient::JOB_VOID, 'void', false);
    }

    public function refund(Order $order): Order
    {
        if ($order->status !== 'captured') {
            throw new LogicException('Only captured payments can be refunded.');
        }

        return $this->alter($order, GmoClient::JOB_RETURN, 'returned', true);
    }

    public function applyNotification(array $payload): ?Order
    {
        $orderId = (string) ($payload['OrderID'] ?? '');

        if ($orderId === '') {
            throw new InvalidArgumentException('Webhook payload has no OrderID.');
        }

        $eventKey = hash('sha256', implode('|', [
            $orderId,
            $payload['Status'] ?? '',
            $payload['TranID'] ?? '',
            $payload['TranDate'] ?? '',
            $payload['AccessID'] ?? '',
        ]));

        return DB::transaction(function () use ($orderId, $payload, $eventKey): ?Order {
            $inserted = DB::table('webhook_events')->insertOrIgnore([
                'event_key' => $eventKey,
                'order_id' => $orderId,
                'status' => $payload['Status'] ?? null,
                'tran_id' => $payload['TranID'] ?? null,
                'payload' => json_encode(
                    $this->sanitize($payload),
                    JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE
                ),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            if ($inserted === 0) {
                return null;
            }

            $order = Order::query()->where('order_id', $orderId)->lockForUpdate()->first();

            if ($order === null) {
                Log::warning('gmo.webhook.order_not_found', ['order_id' => $orderId]);

                return null;
            }

            $next = $this->mapStatus((string) ($payload['Status'] ?? ''));

            if ($next === null || in_array($order->status, self::FINAL_STATUSES, true)) {
                return $order;
            }

            if ((self::STATUS_RANK[$next] ?? -1) < (self::STATUS_RANK[$order->status] ?? -1)) {
                return $order;
            }

            $order->forceFill([
                'status' => $next,
                'tran_id' => $payload['TranID'] ?? $order->tran_id,
                'paid_at' => $next === 'captured' ? ($order->paid_at ?? now()) : $order->paid_at,
            ])->save();

            return $order;
        });
    }

    private function alter(Order $order, string $jobCd, string $status, bool $withAmount): Order
    {
        try {
            $result = $this->client->alterTran(
                (string) $order->access_id,
                (string) $order->access_pass,
                $jobCd,
                $withAmount ? (int) $order->amount : null,
                $withAmount ? (int) $order->tax : null
            );
        } catch (\Throwable $e) {
            $this->persistTrace($order, 'action:'.$jobCd);
            throw $e;
        }

        $this->persistTrace($order, 'action:'.$jobCd);

        $order->forceFill([
            'status' => $status,
            'tran_id' => $result['TranID'] ?? $order->tran_id,
            'paid_at' => $status === 'captured' ? ($order->paid_at ?? now()) : $order->paid_at,
        ])->save();

        return $order;
    }

    private function persistTrace(Order $order, string $group): void
    {
        $steps = $this->trace->pull();

        if ($steps === []) {
            return;
        }

        $log = $order->api_log ?? [];
        $log[] = [
            'group' => $group,
            'at' => now()->toIso8601String(),
            'steps' => $steps,
        ];

        $order->forceFill(['api_log' => $log])->save();
    }

    private function applyExecResult(Order $order, array $result): void
    {
        $status = match ($order->job_cd ?: GmoClient::JOB_AUTH) {
            GmoClient::JOB_CAPTURE => 'captured',
            GmoClient::JOB_CHECK => 'checked',
            default => 'authorized',
        };

        $order->forceFill([
            'status' => $status,
            'tran_id' => $result['TranID'] ?? $order->tran_id,
            'paid_at' => $status === 'captured' ? ($order->paid_at ?? now()) : $order->paid_at,
        ])->save();
    }

    private function mapStatus(string $status): ?string
    {
        return match ($status) {
            'UNPROCESSED', 'AUTHENTICATED' => 'authorizing',
            'CHECK' => 'checked',
            'AUTH', 'SAUTH' => 'authorized',
            'CAPTURE', 'SALES' => 'captured',
            'VOID' => 'void',
            'RETURN', 'RETURNX' => 'returned',
            default => null,
        };
    }

    private function sanitize(array $payload): array
    {
        return array_diff_key($payload, array_flip([
            'ShopPass',
            'SitePass',
            'AccessID',
            'AccessPass',
            'Token',
            'SecurityCode',
            'CardNo',
        ]));
    }
}
