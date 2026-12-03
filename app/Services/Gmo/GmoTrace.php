<?php

namespace App\Services\Gmo;

/**
 * Request-scoped recorder for GMO calls. Every call is stored as a sanitized
 * request/response pair so the UI can show the exact step-by-step protocol.
 */
final class GmoTrace
{
    private const REDACTED = ['ShopPass', 'SitePass', 'AccessPass', 'CardPass', 'SecurityCode'];

    /** @var array<int, array<string, mixed>> */
    private array $steps = [];

    public function record(
        string $step,
        string $endpoint,
        array $request,
        array $response,
        bool $ok,
        ?string $error = null,
        int $httpStatus = 200,
        int $durationMs = 0
    ): void {
        $this->steps[] = [
            'step' => $step,
            'endpoint' => $endpoint,
            'request' => self::sanitize($request),
            'response' => self::sanitize($response),
            'ok' => $ok,
            'error' => $error,
            'http_status' => $httpStatus,
            'duration_ms' => $durationMs,
            'at' => now()->toIso8601String(),
        ];
    }

    /** @return array<int, array<string, mixed>> */
    public function pull(): array
    {
        $steps = $this->steps;
        $this->steps = [];

        return $steps;
    }

    public function reset(): void
    {
        $this->steps = [];
    }

    /** @param array<string, mixed> $params */
    public static function sanitize(array $params): array
    {
        foreach ($params as $key => $value) {
            if (! is_string($value)) {
                continue;
            }

            if (in_array($key, self::REDACTED, true)) {
                $params[$key] = '***';
            } elseif ($key === 'Token' || $key === 'CardNo') {
                $params[$key] = self::mask($value);
            }
        }

        return $params;
    }

    private static function mask(string $value): string
    {
        $length = strlen($value);

        if ($length <= 8) {
            return '***';
        }

        return substr($value, 0, 4).'****'.substr($value, -4);
    }
}
