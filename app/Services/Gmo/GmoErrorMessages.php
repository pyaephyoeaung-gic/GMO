<?php

namespace App\Services\Gmo;

use App\Services\Gmo\Exceptions\GmoApiException;

final class GmoErrorMessages
{
    public static function shopConfigError(): ?string
    {
        $shopId = (string) config('services.gmo.shop_id');
        $shopPass = (string) config('services.gmo.shop_pass');

        if ($shopId === '' || $shopPass === '') {
            return 'GMO shop credentials are not configured. Set GMO_SHOP_ID and GMO_SHOP_PASS in .env.';
        }

        if (! preg_match('/^[A-Za-z0-9]{1,64}$/', $shopPass)) {
            return 'GMO_SHOP_PASS must be half-width alphanumeric and 64 characters or fewer. Symbols are rejected by GMO (E01/E01020008).';
        }

        if (! preg_match('/^[A-Za-z0-9]{1,64}$/', $shopId)) {
            return 'GMO_SHOP_ID must be half-width alphanumeric and 64 characters or fewer.';
        }

        return null;
    }

    public static function siteConfigError(): ?string
    {
        $siteId = (string) config('services.gmo.site_id');
        $sitePass = (string) config('services.gmo.site_pass');

        if ($siteId === '' || $sitePass === '') {
            return 'GMO site credentials are not configured. Set GMO_SITE_ID and GMO_SITE_PASS in .env.';
        }

        if (! preg_match('/^[A-Za-z0-9]{1,64}$/', $siteId) || ! preg_match('/^[A-Za-z0-9]{1,64}$/', $sitePass)) {
            return 'GMO site ID and site password must be half-width alphanumeric and 64 characters or fewer.';
        }

        return null;
    }

    public static function for(GmoApiException $e): string
    {
        $codes = self::parts($e->errCode());
        $infos = self::parts($e->errInfo());
        $code = $codes[0] ?? '';
        $info = $infos[0] ?? '';

        // GMO joins multiple errors with "|": check member/card specific infos first.
        if (in_array('E01390002', $infos, true)) {
            return 'This member does not exist on GMO yet. Create it first (SaveMember), then register a card (E01/E01390002).';
        }

        if (in_array('E01240002', $infos, true)) {
            return 'No card is registered for this member (E01/E01240002).';
        }

        if (in_array('E01390010', $infos, true) || in_array('E01240012', $infos, true)) {
            return 'This member ID is already registered on GMO (SaveMember is idempotent).';
        }

        return match (true) {
            $code === 'E01' && $info === 'E01020001' => 'The GMO shop password is missing (E01/E01020001). Check GMO_SHOP_PASS.',
            $code === 'E01' && $info === 'E01020008' => 'The GMO shop password format is invalid (E01/E01020008). Use half-width alphanumerics up to 64 characters.',
            $code === 'E01' && str_starts_with($info, 'E0101') => 'The GMO shop ID format is invalid ('.$code.'/'.$info.'). Check GMO_SHOP_ID.',
            $code === 'E01' && $info === 'E01050004' => 'GMO cannot run this operation on the transaction in its current state (E01/E01050004). Reload the payment status and try again.',
            $code === 'E01' => 'A required GMO parameter is missing or invalid ('.$code.'/'.$info.').',
            in_array($code, ['E04', 'E05'], true) => 'GMO rejected the shop credentials ('.$code.'/'.$info.').',
            in_array($code, ['E41', 'E42'], true) => 'GMO rejected the site credentials ('.$code.'/'.$info.'). Check GMO_SITE_ID and GMO_SITE_PASS.',
            $code === 'E43' => 'The member ID is invalid (E43/'.$info.').',
            in_array($code, ['E44', 'E48'], true) => 'The card information or card sequence is invalid ('.$code.'/'.$info.').',
            $code === 'E45' => 'No stored card was found for this member (E45/'.$info.').',
            $code === 'E46' => 'This member already has the maximum of 10 registered cards (E46).',
            $code === 'E47' => 'This card is already registered for this member (E47).',
            in_array($code, ['E83', 'E84'], true) => 'GMO could not save the card ('.$code.'/'.$info.'). Check the card details.',
            $code === 'E21' && $info === 'E21030001' => '3-D Secure 2.0 authentication failed (E21/E21030001). Use a 3DS-capable test card such as 4100 0000 0000 0100.',
            $code === 'E21' => 'The payment could not be executed (E21/'.$info.').',
            in_array($code, ['E11', 'E13'], true) => 'The transaction ID is invalid or unknown ('.$code.'/'.$info.').',
            $code === 'E61' && $info === 'E61040001' => 'This shop does not allow raw card numbers (E61/E61040001). Tokenize the card with MpToken.js and send the token instead.',
            $code === 'E61' => 'Card processing failed (E61/'.$info.').',
            default => 'GMO returned an error ('.$code.'/'.$info.').',
        };
    }

    /** @return array<int, string> */
    private static function parts(string $value): array
    {
        return array_values(array_filter(array_map('trim', explode('|', $value))));
    }
}
