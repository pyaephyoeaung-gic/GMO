<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    'gmo' => [
        // Test: https://pt01.mul-pay.jp / Production: https://p01.mul-pay.jp
        'endpoint' => env('GMO_ENDPOINT', 'https://pt01.mul-pay.jp'),
        'shop_id' => env('GMO_SHOP_ID'),
        'shop_pass' => env('GMO_SHOP_PASS'),

        // Optional member/site credentials for SaveMember / SaveCard flows.
        'site_id' => env('GMO_SITE_ID'),
        'site_pass' => env('GMO_SITE_PASS'),

        // Demo member used by the card vault (SaveCard/SearchCard/DeleteCard).
        'demo_member_id' => env('GMO_DEMO_MEMBER_ID', 'demo-member-001'),

        // 3DS2 settings (TdFlag must be 2; Tds2Type must be 2 or 3).
        'td_flag' => env('GMO_TD_FLAG', '2'),
        'tds2_type' => env('GMO_TDS2_TYPE', '2'),
        'td_required' => env('GMO_TD_REQUIRED', '0'),
        'td_tenant_name' => env('GMO_TD_TENANT_NAME'),

        'timeout' => (int) env('GMO_TIMEOUT', 30),
        'connect_timeout' => (int) env('GMO_CONNECT_TIMEOUT', 10),

        // GMO result-notification source IPs (test / production).
        'webhook_ips' => array_values(array_filter(array_map(
            'trim',
            explode(',', (string) env('GMO_WEBHOOK_IPS', '210.197.108.196,210.175.7.20'))
        ))),

        // Most GMO shops reject raw card numbers with E61040001; the browser
        // must tokenize with MpToken.js. Only enable direct card entry if the
        // shop contract explicitly allows it (PCI DSS scope on your side).
        'allow_direct_card' => (bool) env('GMO_ALLOW_DIRECT_CARD', false),

        // MpToken.js v2: https://stg.static.mul-pay.jp/payment/js/mp-token.js (test)
        //                https://static.mul-pay.jp/payment/js/mp-token.js (production)
        'token_js_url' => env(
            'GMO_TOKEN_JS_URL',
            'https://stg.static.mul-pay.jp/payment/js/mp-token.js'
        ),
    ],

];
