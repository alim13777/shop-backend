<?php

return [

    // نشانی فرانت‌اند؛ مشتری بعد از پرداخت به این نشانی برمی‌گردد.
    'frontend_url' => rtrim(env('FRONTEND_URL', 'http://localhost:5173'), '/'),

    // حساب مدیری که seeder می‌سازد. در production باید ADMIN_PASSWORD تنظیم شده باشد.
    'admin' => [
        'phone' => env('ADMIN_PHONE', '09120000001'),
        'password' => env('ADMIN_PASSWORD'),
    ],

    'zarinpal' => [
        // کد پذیرنده‌ی ۳۶ نویسه‌ای. در محیط آزمایشی هر UUID معتبری پذیرفته می‌شود.
        'merchant_id' => env('ZARINPAL_MERCHANT_ID'),

        // true = محیط آزمایشی (بدون پول واقعی)، false = درگاه واقعی.
        'sandbox' => (bool) env('ZARINPAL_SANDBOX', true),

        // مسیر فایل گواهی‌های معتبر (CA bundle). فقط وقتی لازم است که PHP خودش
        // گواهی نداشته باشد (خطای cURL 60 در ویندوز). بررسی SSL هرگز خاموش نمی‌شود.
        'ca_bundle' => env('ZARINPAL_CA_BUNDLE'),
    ],

];
