<?php

return [
    'paytr' => [
        'info'        => 'PayTR ödeme yöntemi güvenli ve hızlı ödeme seçeneği.',
        'name'        => 'PayTR',
        'payment'     => 'PayTR Ödeme Ağ Geçidi',
        'title'       => 'Banka veya Kredi Kartı',
        'description' => 'PayTR',

        'system' => [
            'title'         => 'Başlık',
            'description'   => 'Açıklama',
            'image'         => 'Logo',
            'status'        => 'Durum',
            'merchant_id'   => 'Mağaza No (Merchant ID)',
            'merchant_key'  => 'Mağaza Parola (Merchant Key)',
            'merchant_salt' => 'Mağaza Gizli Anahtar (Merchant Salt)',
            'sandbox'       => 'Test Modu (Sandbox)',
            'debug_on'      => 'Hata Ayıklama (Debug)',
        ],
    ],

    'resources' => [
        'title' => 'Ödeme',
    ],
];
