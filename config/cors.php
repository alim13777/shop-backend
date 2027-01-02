<?php

return [
    'paths' => ['/*'],

    'allowed_methods' => ['*'],


    'allowed_origins' => [
        'http://127.0.0.1:3000',
        'http://localhost:3000',
        'https://gallerya-ava.com',
    ],

    'allowed_origins_patterns' => [],

    'allowed_headers' => ['*'],

    'exposed_headers' => ['X-Request-Id'],

    'max_age' => 0,

    'supports_credentials' => false,
];
