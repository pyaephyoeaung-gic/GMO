<?php

namespace App\Services\Gmo;

use App\Services\Gmo\Exceptions\GmoApiException;
use Illuminate\Support\Str;

final class GmoCardService
{
    private const CARD_FIELDS = ['CardSeq', 'DefaultFlag', 'CardName', 'CardNo', 'Expire', 'HolderName', 'DeleteFlag'];

    public function __construct(
        private readonly GmoClient $client,
        private readonly GmoTrace $trace
    ) {
    }

    /**
     * SaveMember is required before a card can be stored for a member.
     *
     * @return array{member_id: string, created: bool, raw: array, trace: array}
     */
    public function createMember(string $memberId): array
    {
        try {
            $response = $this->client->saveMember($memberId);

            return [
                'member_id' => $memberId,
                'created' => true,
                'raw' => $response,
                'trace' => $this->trace->pull(),
            ];
        } catch (GmoApiException $e) {
            // E01390010 / E01240012: the same member ID is already registered.
            if (array_intersect($this->errInfos($e), ['E01390010', 'E01240012']) !== []) {
                return [
                    'member_id' => $memberId,
                    'created' => false,
                    'raw' => $e->response(),
                    'trace' => $this->trace->pull(),
                ];
            }

            throw $e;
        }
    }

    /**
     * @param  array<string, string>  $card  Token, or CardNo + Expire (+ HolderName).
     * @return array{card_seq: ?string, raw: array, trace: array}
     */
    public function register(string $memberId, array $card, bool $asDefault = false): array
    {
        $response = $this->client->saveCard($memberId, $card, '1', null, $asDefault ? '1' : '0');

        return [
            'card_seq' => $response['CardSeq'] ?? null,
            'raw' => $response,
            'trace' => $this->trace->pull(),
        ];
    }

    /**
     * @return array{cards: array<int, array<string, mixed>>, raw: array, trace: array}
     */
    public function list(string $memberId): array
    {
        try {
            $response = $this->client->searchCard($memberId, '1');
        } catch (GmoApiException $e) {
            $infos = $this->errInfos($e);

            // A registered member without cards returns E01240002. A missing
            // member (E01390002) is a real error: SaveMember must run first.
            if (! in_array('E01390002', $infos, true)
                && array_intersect($infos, ['E01240002', 'E45', 'E46']) !== []) {
                return [
                    'cards' => [],
                    'raw' => $e->response(),
                    'trace' => $this->trace->pull(),
                ];
            }

            throw $e;
        }

        // Deleted cards stay in SearchCard with DeleteFlag=1; hide them from the active list.
        $cards = array_values(array_filter(
            $this->parse($response),
            static fn (array $card): bool => $card['delete_flag'] === false
        ));

        return [
            'cards' => $cards,
            'raw' => $response,
            'trace' => $this->trace->pull(),
        ];
    }

    /**
     * @return array{card_seq: string, raw: array, trace: array}
     */
    public function delete(string $memberId, string $cardSeq): array
    {
        $response = $this->client->deleteCard($memberId, $cardSeq, '1');

        return [
            'card_seq' => $cardSeq,
            'raw' => $response,
            'trace' => $this->trace->pull(),
        ];
    }

    /**
     * SearchCard returns one record per card, with each field pipe-joined:
     * "CardSeq=0001|0002&DefaultFlag=1|0&CardNo=...|...".
     *
     * @param  array<string, string>  $response
     * @return array<int, array<string, mixed>>
     */
    public function parse(array $response): array
    {
        $columns = [];

        foreach (self::CARD_FIELDS as $field) {
            if (! array_key_exists($field, $response)) {
                continue;
            }

            $columns[$field] = explode('|', (string) $response[$field]);
        }

        $count = 0;

        foreach ($columns as $values) {
            $count = max($count, count($values));
        }

        $cards = [];

        for ($i = 0; $i < $count; $i++) {
            $seq = trim((string) ($columns['CardSeq'][$i] ?? ''));

            if ($seq === '') {
                continue;
            }

            $cards[] = [
                'card_seq' => $seq,
                'is_default' => ($columns['DefaultFlag'][$i] ?? '0') === '1',
                'brand' => trim((string) ($columns['CardName'][$i] ?? '')),
                'card_no' => trim((string) ($columns['CardNo'][$i] ?? '')),
                'expire' => trim((string) ($columns['Expire'][$i] ?? '')),
                'holder_name' => trim((string) ($columns['HolderName'][$i] ?? '')),
                'delete_flag' => ($columns['DeleteFlag'][$i] ?? '0') === '1',
            ];
        }

        return $cards;
    }

    public static function memberId(string $candidate = ''): string
    {
        $candidate = trim($candidate);

        if ($candidate !== '' && preg_match('/^[A-Za-z0-9\-_]{1,60}$/', $candidate)) {
            return $candidate;
        }

        return (string) config('services.gmo.demo_member_id', 'demo-member-001');
    }

    /** @return array<int, string> */
    private function errInfos(GmoApiException $e): array
    {
        return array_values(array_filter(array_map('trim', explode('|', $e->errInfo()))));
    }

    public static function maskMemberId(string $memberId): string
    {
        return Str::limit($memberId, 40, '…');
    }
}
