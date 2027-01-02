<?php

return [
    'postmark' => ['key' => env('POSTMARK_API_KEY')],
    'resend' => ['key' => env('RESEND_API_KEY')],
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
    'melipayamak' => [
        'username' => env('MELIPAYAMAK_USERNAME'),
        'password' => env('MELIPAYAMAK_PASSWORD'),
        'from' => env('MELIPAYAMAK_FROM'),
        'otp_body_id' => env('MELIPAYAMAK_OTP_BODY_ID'),
        'base_url' => env('MELIPAYAMAK_BASE_URL', 'https://rest.payamak-panel.com'),
        'timeout' => (int) env('MELIPAYAMAK_TIMEOUT', 20),
    ],
    'aqayepardakht' => [
        'pin' => env('AQAYEPARDAKHT_PIN'),
        'sandbox' => (bool) env('AQAYEPARDAKHT_SANDBOX', false),
        'callback_url' => env('AQAYEPARDAKHT_CALLBACK_URL'),
        'timeout' => (int) env('AQAYEPARDAKHT_TIMEOUT', 20),
    ],
];
