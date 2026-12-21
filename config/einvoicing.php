<?php

return [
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
