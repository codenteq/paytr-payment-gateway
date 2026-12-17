<?php

return [
    'paytr' => [
        'info'        => 'PayTR payment method secure and fast payment option.',
        'name'        => 'PayTR',
        'payment'     => 'PayTR Payment Gateway',
        'title'       => 'Debit or Credit Card',
        'description' => 'PayTR',

        'system' => [
            'title'         => 'Title',
            'description'   => 'Description',
            'image'         => 'Logo',
            'status'        => 'Status',
            'merchant_id'   => 'Merchant ID',
            'merchant_key'  => 'Merchant Key',
            'merchant_salt' => 'Merchant Salt',
            'sandbox'       => 'Test Mode (Sandbox)',
            'debug_on'      => 'Debug Mode',
        ],
    ],

    'resources' => [
        'title' => 'Payment',
    ],
];
