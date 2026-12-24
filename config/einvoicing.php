<?php

return [
    // Independent from client_credentials. No live access by default, even with a test secret installed.
    'partner' => [
        'trial_network' => env('SUPERPDP_TRIAL_NETWORK', false),
        'self_service' => env('SUPERPDP_SELF_SERVICE', false),
        'client_id' => env('SUPERPDP_OAUTH_CLIENT_ID'),
        'secret' => env('SUPERPDP_OAUTH_CLIENT_SECRET'),
        'pilot_ids' => array_map('trim', explode(',', (string) env('SUPERPDP_OAUTH_PILOT_IDS', ''))),
        'send' => env('SUPERPDP_OAUTH_SEND', false),
        'receive' => env('SUPERPDP_OAUTH_RECEIVE', false),
        'auto_sync' => env('SUPERPDP_OAUTH_AUTO_SYNC', false),
        'reply' => env('SUPERPDP_OAUTH_REPLY', false),
        'report' => env('SUPERPDP_OAUTH_REPORT', false),
    ],
    'auto_sync' => env('SUPERPDP_TEST_AUTO_SYNC', false),
    // Only the designated tester can reach the external sandbox.
    'sandbox' => [
        'user_id' => env('SUPERPDP_TEST_USER_ID'),
        'company_id' => env('SUPERPDP_TEST_COMPANY_ID'),
        'buyer_company_id' => env('SUPERPDP_TEST_BUYER_COMPANY_ID'),
        'client_id' => env('SUPERPDP_TEST_CLIENT_ID'),
        'secret' => env('SUPERPDP_TEST_CLIENT_SECRET'),
        'seller' => env('SUPERPDP_TEST_SELLER_SIREN'),
        'buyer' => env('SUPERPDP_TEST_BUYER_SIREN'),
    ],
];
