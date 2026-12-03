<?php

namespace App\Services\Gmo;

use App\Services\Gmo\Exceptions\GmoApiException;
use App\Services\Gmo\Exceptions\GmoTransportException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;

final class GmoClient
{
    public const JOB_CHECK = 'CHECK';
    public const JOB_CAPTURE = 'CAPTURE';
    public const JOB_AUTH = 'AUTH';
    public const JOB_SALES = 'SALES';
    public const JOB_VOID = 'VOID';
    public const JOB_RETURN = 'RETURN';

    private const STEP_NAMES = [
        'EntryTran.idPass' => 'EntryTran',
        'ExecTran.idPass' => 'ExecTran',
        'SecureTran2.idPass' => 'SecureTran2',
        'AlterTran.idPass' => 'AlterTran',
        'SearchTrade.idPass' => 'SearchTrade',
        'SaveCard.idPass' => 'SaveCard',
        'SearchCard.idPass' => 'SearchCard',
        'DeleteCard.idPass' => 'DeleteCard',
        'SaveMember.idPass' => 'SaveMember',
    ];

    private readonly string $endpoint;
    private readonly string $shopId;
    private readonly string $shopPass;
    private readonly string $siteId;
    private readonly string $sitePass;
    private readonly int $timeout;
    private readonly int $connectTimeout;
    private readonly string $tdFlag;
    private readonly string $tds2Type;
    private readonly string $tdRequired;
    private readonly ?string $tdTenantName;

    public function __construct(?array $config = null, private readonly ?GmoTrace $trace = null)
    {
        $config ??= (array) config('services.gmo', []);

        $this->endpoint = rtrim((string) ($config['endpoint'] ?? ''), '/');
        $this->shopId = (string) ($config['shop_id'] ?? '');
        $this->shopPass = (string) ($config['shop_pass'] ?? '');
        $this->siteId = (string) ($config['site_id'] ?? '');
        $this->sitePass = (string) ($config['site_pass'] ?? '');
        $this->timeout = (int) ($config['timeout'] ?? 30);
        $this->connectTimeout = (int) ($config['connect_timeout'] ?? 10);
        $this->tdFlag = (string) ($config['td_flag'] ?? '2');
        $this->tds2Type = (string) ($config['tds2_type'] ?? '2');
        $this->tdRequired = (string) ($config['td_required'] ?? '0');
        $this->tdTenantName = isset($config['td_tenant_name']) ? (string) $config['td_tenant_name'] : null;

        if ($this->endpoint === '') {
            throw new InvalidArgumentException('services.gmo.endpoint is required.');
        }
    }

    public function entryTran(
        string $orderId,
        int $amount,
        int $tax,
        string $jobCd = self::JOB_AUTH
    ): array {
        $params = [
            'ShopID' => $this->shopId,
            'ShopPass' => $this->shopPass,
            'OrderID' => $orderId,
            'JobCd' => $jobCd,
            'Amount' => (string) $amount,
            'Tax' => (string) $tax,
            'TdFlag' => $this->tdFlag,
            'Tds2Type' => $this->tds2Type,
            'TdRequired' => $this->tdRequired,
        ];

        if ($this->tdTenantName !== null && $this->tdTenantName !== '') {
            $params['TdTenantName'] = $this->tdTenantName;
        }

        return $this->send('/payment/EntryTran.idPass', $params);
    }

    /**
     * @param  array<string, string>  $options  Token/TokenType, ClientField1-3, etc.
     */
    public function execTran(
        string $accessId,
        string $accessPass,
        string $orderId,
        string $retUrl,
        array $options = []
    ): array {
        return $this->send('/payment/ExecTran.idPass', array_merge([
            'AccessID' => $accessId,
            'AccessPass' => $accessPass,
            'OrderID' => $orderId,
            'Method' => '1',
            'RetUrl' => $retUrl,
            'CallbackType' => '1',
        ], $options));
    }

    public function secureTran2(string $accessId, string $accessPass): array
    {
        return $this->send('/payment/SecureTran2.idPass', [
            'AccessID' => $accessId,
            'AccessPass' => $accessPass,
        ]);
    }

    public function alterTran(
        string $accessId,
        string $accessPass,
        string $jobCd,
        ?int $amount = null,
        ?int $tax = null
    ): array {
        $params = [
            'ShopID' => $this->shopId,
            'ShopPass' => $this->shopPass,
            'AccessID' => $accessId,
            'AccessPass' => $accessPass,
            'JobCd' => $jobCd,
        ];

        if ($amount !== null) {
            $params['Amount'] = (string) $amount;
        }

        if ($tax !== null) {
            $params['Tax'] = (string) $tax;
        }

        return $this->send('/payment/AlterTran.idPass', $params);
    }

    public function searchTrade(
        string $orderId,
        ?string $accessId = null,
        ?string $accessPass = null
    ): array {
        $params = [
            'ShopID' => $this->shopId,
            'ShopPass' => $this->shopPass,
            'OrderID' => $orderId,
        ];

        if ($accessId !== null && $accessPass !== null) {
            $params['AccessID'] = $accessId;
            $params['AccessPass'] = $accessPass;
        }

        return $this->send('/payment/SearchTrade.idPass', $params);
    }

    public function saveMember(string $memberId, string $memberName = ''): array
    {
        $this->requireSiteCredentials();

        $params = [
            'SiteID' => $this->siteId,
            'SitePass' => $this->sitePass,
            'MemberID' => $memberId,
        ];

        if ($memberName !== '') {
            $params['MemberName'] = $memberName;
        }

        return $this->send('/payment/SaveMember.idPass', $params);
    }

    /**
     * @param  array<string, string>  $card  Token, or CardNo + Expire (+ HolderName).
     */
    public function saveCard(        string $memberId,
        array $card,
        string $seqMode = '1',
        ?string $cardSeq = null,
        string $defaultFlag = '0'
    ): array {
        $this->requireSiteCredentials();

        $params = [
            'SiteID' => $this->siteId,
            'SitePass' => $this->sitePass,
            'MemberID' => $memberId,
            'SeqMode' => $seqMode,
            'DefaultFlag' => $defaultFlag,
        ];

        if ($cardSeq !== null && $cardSeq !== '') {
            $params['CardSeq'] = $cardSeq;
        }

        return $this->send('/payment/SaveCard.idPass', array_merge($params, $card));
    }

    public function searchCard(string $memberId, string $seqMode = '1', ?string $cardSeq = null): array
    {
        $this->requireSiteCredentials();

        $params = [
            'SiteID' => $this->siteId,
            'SitePass' => $this->sitePass,
            'MemberID' => $memberId,
            'SeqMode' => $seqMode,
        ];

        if ($cardSeq !== null && $cardSeq !== '') {
            $params['CardSeq'] = $cardSeq;
        }

        return $this->send('/payment/SearchCard.idPass', $params);
    }

    public function deleteCard(string $memberId, string $cardSeq, string $seqMode = '1'): array
    {
        $this->requireSiteCredentials();

        return $this->send('/payment/DeleteCard.idPass', [
            'SiteID' => $this->siteId,
            'SitePass' => $this->sitePass,
            'MemberID' => $memberId,
            'CardSeq' => $cardSeq,
            'SeqMode' => $seqMode,
        ]);
    }

    /**
     * EntryTran/ExecTran are not idempotent: never wrap this in an automatic retry.
     */
    private function send(string $path, array $params): array
    {
        $this->requireCredentials($path);

        $body = http_build_query(array_map(
            static fn ($value): string => mb_convert_encoding((string) $value, 'SJIS-win', 'UTF-8'),
            $params
        ));

        $startedAt = microtime(true);
        $step = self::STEP_NAMES[basename($path)] ?? basename($path);

        try {
            $response = Http::withBody(
                $body,
                'application/x-www-form-urlencoded; charset=windows-31j'
            )
                ->connectTimeout($this->connectTimeout)
                ->timeout($this->timeout)
                ->post($this->endpoint.$path);
        } catch (ConnectionException $e) {
            Log::error('gmo.transport_error', [
                'path' => $path,
                'order_id' => $params['OrderID'] ?? null,
                'duration_ms' => (int) ((microtime(true) - $startedAt) * 1000),
                'error' => $e->getMessage(),
            ]);

            $this->trace?->record($step, $path, $params, [], false, $e->getMessage(), 0);

            throw new GmoTransportException("GMO transport error: {$e->getMessage()}", 0, $e);
        }

        $result = $this->parseResponse(
            mb_convert_encoding($response->body(), 'UTF-8', 'SJIS-win')
        );

        $duration = (int) ((microtime(true) - $startedAt) * 1000);

        if (! $response->successful()) {
            Log::error('gmo.http_error', [
                'path' => $path,
                'order_id' => $params['OrderID'] ?? null,
                'status' => $response->status(),
                'duration_ms' => $duration,
            ]);

            $this->trace?->record(
                $step,
                $path,
                $params,
                $result,
                false,
                'HTTP '.$response->status(),
                $response->status(),
                $duration
            );

            throw new GmoTransportException("GMO HTTP {$response->status()}", $response->status());
        }

        if ($result === []) {
            $this->trace?->record($step, $path, $params, [], false, 'Empty response', $response->status(), $duration);

            throw new GmoTransportException('GMO returned an empty response.');
        }

        if (($result['ErrCode'] ?? '') !== '') {
            Log::warning('gmo.api_error', [
                'path' => $path,
                'order_id' => $params['OrderID'] ?? null,
                'err_code' => $result['ErrCode'],
                'err_info' => $result['ErrInfo'] ?? null,
                'duration_ms' => $duration,
            ]);

            $this->trace?->record(
                $step,
                $path,
                $params,
                $result,
                false,
                trim($result['ErrCode'].' '.($result['ErrInfo'] ?? '')),
                $response->status(),
                $duration
            );

            throw new GmoApiException(
                (string) $result['ErrCode'],
                (string) ($result['ErrInfo'] ?? ''),
                $result
            );
        }

        $this->trace?->record($step, $path, $params, $result, true, null, $response->status(), $duration);

        return $result;
    }

    private function requireCredentials(string $path): void
    {
        if (str_contains($path, 'Member') || str_contains($path, 'Card')) {
            $this->requireSiteCredentials();

            return;
        }

        if ($this->shopId === '' || $this->shopPass === '') {
            throw new GmoTransportException('GMO shop credentials are not configured.');
        }
    }

    private function requireSiteCredentials(): void
    {
        if ($this->siteId === '' || $this->sitePass === '') {
            throw new GmoTransportException('GMO site credentials are not configured.');
        }
    }

    /**
     * GMO does not URL-encode RedirectUrl, and the 3DS2 value carries its own
     * query string ("...Tds2StubCallback.idPass?transId=...&t=..."), so a plain
     * parse_str() would drop everything after the first "&". GMO's own keys are
     * CamelCase, so lowercase segments are treated as part of the URL.
     *
     * @return array<string, string>
     */
    private function parseResponse(string $body): array
    {
        $result = [];
        $parts = explode('&', $body);
        $count = count($parts);

        for ($i = 0; $i < $count; $i++) {
            $part = $parts[$i];

            if ($part === '' || ! str_contains($part, '=')) {
                continue;
            }

            [$key, $value] = explode('=', $part, 2);

            if (in_array($key, ['RedirectUrl', 'ForwardURL'], true)) {
                while ($i + 1 < $count) {
                    $nextKey = explode('=', $parts[$i + 1], 2)[0];

                    if ($nextKey === '' || ctype_upper($nextKey[0])) {
                        break;
                    }

                    $value .= '&'.$parts[++$i];
                }
            }

            $result[urldecode($key)] = urldecode($value);
        }

        return $result;
    }
}
