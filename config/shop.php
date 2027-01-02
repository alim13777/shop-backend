<?php

return [

    // نشانی فرانت‌اند؛ مشتری بعد از پرداخت به این نشانی برمی‌گردد.
    'frontend_url' => rtrim(env('FRONTEND_URL', 'http://localhost:5173'), '/'),

    // شماره‌ی حساب مدیری که seeder می‌سازد؛ ورود مدیر هم با OTP است.
    'admin' => [
        'phone' => env('ADMIN_PHONE', '09120000001'),
    ],

    'invoice' => [
        'name' => env('INVOICE_STORE_NAME', 'فروشگاه آوا'),
        'phone' => env('INVOICE_STORE_PHONE'),
        'address' => env('INVOICE_STORE_ADDRESS'),
    ],
];
