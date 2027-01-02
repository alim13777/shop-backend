<?php

namespace App\Services;

use App\Models\Order;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

class MelipayamakSms
{
    /**
     * OTP uses the shared service-number pattern (BaseServiceNumber).
     * The approved pattern should contain one variable for the OTP code.
     */
    public function sendOtp(string $phone, string $code): void
    {
        $config = config('services.melipayamak', []);
        $bodyId = $config['otp_body_id'] ?? null;

        if (! $bodyId) {
            throw new RuntimeException('Melipayamak OTP pattern is not configured.');
        }

        $this->post('SendSMS/BaseServiceNumber', [
            'text' => $code,
            'to' => $phone,
            'bodyId' => $bodyId,
        ]);
    }

    /**
     * Sends a free-form SMS from the account's own sender line.
     */
    public function sendMessage(string $phone, string $text): void
    {
        $config = config('services.melipayamak', []);
        $from = $config['from'] ?? null;

        if (! $from) {
            throw new RuntimeException('Melipayamak sender number is not configured.');
        }

        $this->post('SendSMS/SendSMS', [
            'to' => $phone,
            'from' => $from,
            'text' => $text,
            'isflash' => false,
        ]);
    }

    public function sendOrderStatus(Order $order): void
    {
        $labels = [
            'pending_payment' => 'در انتظار پرداخت',
            'paid' => 'پرداخت‌شده',
            'processing' => 'در حال آماده‌سازی',
            'shipped' => 'ارسال‌شده',
            'delivered' => 'تحویل‌شده',
            'cancelled' => 'لغوشده',
        ];

        try {
            $status = $labels[$order->status] ?? $order->status;
            $text = "سفارش شما شماره {$order->id} اکنون در وضعیت «{$status}» قرار دارد.";
            $this->sendMessage($order->phone, $text);
        } catch (Throwable $e) {
            // Do not log message text, credentials, or provider response bodies.
            Log::warning('Melipayamak order SMS failed.', [
                'order_id' => $order->id,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Converts Melipayamak's documented response codes into actionable errors.
     * A numeric RecId (or status 1) means the request was accepted.
     */
    private function post(string $method, array $payload): void
    {
        $config = config('services.melipayamak', []);
        $username = $config['username'] ?? null;
        $password = $config['password'] ?? null;
        $timeout = (int) ($config['timeout'] ?? 20);
        $baseUrl = rtrim($config['base_url'] ?? 'https://rest.payamak-panel.com', '/');

        if (! $username || ! $password) {
            throw new RuntimeException('Melipayamak credentials are not configured.');
        }

        try {
            $response = Http::asForm()
                ->acceptJson()
                ->timeout($timeout)
                ->post($baseUrl.'/api/'.$method, array_merge([
                    'username' => $username,
                    'password' => $password,
                ], $payload));
        } catch (Throwable $e) {
            throw new RuntimeException(
                'Melipayamak connection failed ('.class_basename($e).').',
                0,
                $e
            );
        }

        if (! $response->successful()) {
            throw new RuntimeException(
                'Melipayamak HTTP error: '.$response->status().'.'
            );
        }

        $decoded = $response->json();
        $providerResult = null;

        if (is_array($decoded)) {
            // REST responses commonly wrap the result in Value.
            $providerResult = $decoded['Value']
                ?? $decoded['value']
                ?? $decoded['RetStatus']
                ?? $decoded['retStatus']
                ?? null;
        } elseif (is_scalar($decoded)) {
            $providerResult = $decoded;
        }

        // Some endpoints/versions return the result as a plain numeric body.
        if ($providerResult === null) {
            $providerResult = trim($response->body());
        }

        $result = is_scalar($providerResult)
            ? trim((string) $providerResult)
            : '';

        if ($result === '') {
            throw new RuntimeException(
                'Melipayamak returned an empty or unrecognized response.'
            );
        }

        $isPattern = str_contains($method, 'BaseServiceNumber');
        $errors = $isPattern
            ? $this->patternErrors()
            : $this->sendErrors();

        if (isset($errors[$result])) {
            throw new RuntimeException(
                'Melipayamak error '.$result.': '.$errors[$result]
            );
        }

        // The provider documents "1" as success and also returns a numeric
        // RecId for successful sends.
        if (! ctype_digit($result) || (int) $result <= 0) {
            throw new RuntimeException(
                'Melipayamak returned an unrecognized result: '.$result
            );
        }
    }

    private function sendErrors(): array
    {
        return [
            '-110' => 'استفاده از API Key به‌جای رمز عبور الزامی است.',
            '-109' => 'IP سرور در فهرست IPهای مجاز پنل ثبت نشده است.',
            '-108' => 'IP سرور به‌دلیل درخواست‌های ناموفق مسدود شده است.',
            '-1' => 'خطای نامشخص؛ با پشتیبانی ملی پیامک تماس بگیرید.',
            '0' => 'نام کاربری یا رمز عبور/API Key اشتباه است یا اتصال مجاز نیست.',
            '2' => 'اعتبار پنل پیامکی کافی نیست.',
            '3' => 'محدودیت تعداد ارسال روزانه فعال شده است.',
            '4' => 'محدودیت حجم یا تعداد پیامک‌های ارسالی اعمال شده است.',
            '5' => 'شماره فرستنده یا سرشماره پیامکی معتبر نیست.',
            '6' => 'سامانه در حال به‌روزرسانی است؛ بعداً تلاش کنید.',
            '7' => 'متن پیامک شامل کلمه یا عبارت فیلترشده است.',
            '8' => 'تعداد پیامک کمتر از حداقل مجاز برای ارسال است.',
            '9' => 'ارسال از خطوط عمومی از طریق وب‌سرویس مجاز نیست.',
            '10' => 'پنل پیامکی غیرفعال یا مسدود شده است.',
            '11' => 'شماره گیرنده در لیست سیاه مخابرات است و پیامک ارسال نشده است.',
            '12' => 'مدارک احراز هویت حساب کامل نیست.',
            '14' => 'خط فرستنده امکان ارسال پیامک حاوی لینک را ندارد.',
            '15' => 'در ارسال چندگیرنده‌ای، عبارت لغو11 در انتهای متن درج نشده است.',
            '16' => 'شماره موبایل گیرنده پیدا نشد؛ پارامتر to را بررسی کنید.',
            '17' => 'متن پیامک خالی است؛ پارامتر text را بررسی کنید.',
            '18' => 'شماره موبایل گیرنده نامعتبر است.',
            '35' => 'شماره گیرنده در لیست سیاه مخابرات قرار دارد.',
        ];
    }

    private function patternErrors(): array
    {
        return [
            '-111' => 'IP درخواست‌کننده برای وب‌سرویس پترن معتبر نیست.',
            '-110' => 'استفاده از API Key به‌جای رمز عبور الزامی است.',
            '-109' => 'IP سرور در فهرست IPهای مجاز پنل ثبت نشده است.',
            '-108' => 'IP سرور به‌دلیل درخواست‌های ناموفق مسدود شده است.',
            '-10' => 'ارسال لینک، IP یا ایمیل در متغیر پترن مجاز نیست.',
            '-7' => 'خطای شماره فرستنده؛ با پشتیبانی ملی پیامک تماس بگیرید.',
            '-6' => 'خطای داخلی پترن؛ ساختار الگو یا کاراکترهای آکولاد را بررسی کنید.',
            '-5' => 'تعداد مقادیر ارسالی با تعداد متغیرهای پترن مطابقت ندارد.',
            '-4' => 'شناسه پترن اشتباه است یا پترن هنوز تأیید نشده است.',
            '-3' => 'سرشماره پیامک تعریف نشده یا تعداد شماره‌های گیرنده نامعتبر است.',
            '-2' => 'در هر درخواست پترن فقط یک شماره موبایل مجاز است.',
            '-1' => 'دسترسی وب‌سرویس پترن برای حساب فعال نیست؛ با پشتیبانی تماس بگیرید.',
            '0' => 'نام کاربری یا API Key اشتباه است یا اتصال مجاز نیست.',
            '2' => 'اعتبار پنل پیامکی کافی نیست.',
            '6' => 'سامانه در حال به‌روزرسانی است؛ بعداً تلاش کنید.',
            '7' => 'متن پیامک شامل کلمه یا عبارت فیلترشده است.',
            '10' => 'پنل پیامکی غیرفعال یا مسدود شده است.',
            '11' => 'شماره گیرنده در لیست سیاه پنل پیامکی قرار دارد.',
            '12' => 'مدارک احراز هویت حساب کامل نیست.',
            '16' => 'شماره گیرنده پیدا نشد؛ پارامتر to را بررسی کنید.',
            '17' => 'متن پیامک یا مقدار متغیر پترن خالی است.',
            '18' => 'شماره موبایل گیرنده نامعتبر است.',
            '19' => 'محدودیت ساعتی ارسال پیامک رعایت نشده است.',
        ];
    }
}
