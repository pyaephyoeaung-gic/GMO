<?php

namespace App\Http\Controllers\Gmo;

use App\Http\Controllers\Controller;
use App\Services\Gmo\GmoPaymentService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;
use Throwable;

final class GmoWebhookController extends Controller
{
    public function __construct(private readonly GmoPaymentService $payments)
    {
    }

    public function handle(Request $request): Response
    {
        $allowedIps = (array) config('services.gmo.webhook_ips', []);

        if ($allowedIps !== [] && ! in_array($request->ip(), $allowedIps, true)) {
            Log::warning('gmo.webhook.ip_rejected', ['ip' => $request->ip()]);

            abort(403);
        }

        if ($allowedIps === []) {
            Log::warning('gmo.webhook.ip_allowlist_empty');
        }

        try {
            $this->payments->applyNotification($request->all());
        } catch (Throwable $e) {
            report($e);

            return response('1', 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
        }

        return response('0', 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
    }
}
