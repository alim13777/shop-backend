<?php

namespace App\Services;

use App\Models\Order;
use App\Models\SmsLog;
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

        $this->post('SendSMS/BaseServiceNumber', [
            'text' => $code,
            'to' => $phone,
            'bodyId' => $bodyId,
        ], 'otp', $phone, null, $bodyId, strlen($code));
    }

    /**
     * Sends a free-form SMS from the account's own sender line.
     */
    public function sendMessage(string $phone, string $text, ?Order $order = null): void
    {
        $config = config('services.melipayamak', []);
        $from = $config['from'] ?? null;

        $this->post('SendSMS/SendSMS', [
            'to' => $phone,
            'from' => $from,
            'text' => $text,
            'isflash' => false,
        ], $order ? 'order_status' : 'general', $phone, $from, null, mb_strlen($text), $order);
    }

    public function sendOrderStatus(Order $order): void
    {
        $this->sendOrderStatusNotification($order->phone, $order->id, $order->status, $order);
    }

    /**
     * Sends a status snapshot from the outbox. The status is stored when the
     * order changes, so later transitions cannot rewrite an older notification.
     */
    public function sendOrderStatusNotification(string $phone, int $orderNumber, string $statusCode, ?Order $order = null): void
    {
        $labels = [
            'pending_payment' => 'در انتظار پرداخت',
            'paid' => 'پرداخت‌شده',
            'processing' => 'در حال آماده‌سازی',
            'shipped' => 'ارسال‌شده',
            'delivered' => 'تحویل‌شده',
            'cancelled' => 'لغوشده',
        ];

        $status = $labels[$statusCode] ?? $statusCode;
        $text = "سفارش شما شماره {$orderNumber} اکنون در وضعیت «{$status}» قرار دارد.";
        $this->sendMessage($phone, $text, $order);
    }

    /**
     * Converts Melipayamak's documented response codes into actionable errors.
     * A numeric RecId (or status 1) means the request was accepted.
     */
    private function post(
        string $method,
        array $payload,
        string $type,
        string $phone,
        ?string $sender = null,
        ?string $bodyId = null,
        int $messageLength = 0,
        ?Order $order = null
    ): void
    {
        $config = config('services.melipayamak', []);
        $startedAt = microtime(true);
        $log = SmsLog::create([
            'user_id' => auth()->id(),
            'order_id' => $order?->id,
            'provider' => 'melipayamak',
            'type' => $type,
            'endpoint' => $method,
            'recipient' => $phone,
            'sender' => $sender,
            'body_id' => $bodyId ? (string) $bodyId : null,
            'status' => 'pending',
            'message_length' => $messageLength,
            'metadata' => ['timeout' => (int) ($config['timeout'] ?? 20)],
        ]);

        $httpStatus = null;
        $providerCode = null;

        try {
            $username = $config['username'] ?? null;
            $password = $config['password'] ?? null;
            $timeout = (int) ($config['timeout'] ?? 20);
            $baseUrl = rtrim($config['base_url'] ?? 'https://rest.payamak-panel.com', '/');

            if (! $username || ! $password) {
                throw new RuntimeException('Melipayamak credentials are not configured.');
            }
            if ($type === 'otp' && ! $bodyId) {
                throw new RuntimeException('Melipayamak OTP pattern is not configured.');
            }
            if ($type !== 'otp' && ! $sender) {
                throw new RuntimeException('Melipayamak sender number is not configured.');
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
                throw new RuntimeException('Melipayamak connection failed ('.class_basename($e).').', 0, $e);
            }

            $httpStatus = $response->status();
            if (! $response->successful()) {
                throw new RuntimeException('Melipayamak HTTP error: '.$httpStatus.'.');
            }

            $decoded = $response->json();
            $providerResult = null;
            if (is_array($decoded)) {
                $providerResult = $decoded['Value']
                    ?? $decoded['value']
                    ?? $decoded['RetStatus']
                    ?? $decoded['retStatus']
                    ?? null;
            } elseif (is_scalar($decoded)) {
                $providerResult = $decoded;
            }
            if ($providerResult === null) {
                $providerResult = trim($response->body());
            }

            $result = is_scalar($providerResult) ? trim((string) $providerResult) : '';
            if ($result === '') {
                throw new RuntimeException('Melipayamak returned an empty or unrecognized response.');
            }

            $providerCode = $result;
            $errors = str_contains($method, 'BaseServiceNumber')
                ? $this->patternErrors()
                : $this->sendErrors();

            if (isset($errors[$result])) {
                throw new RuntimeException('Melipayamak error '.$result.': '.$errors[$result]);
            }
            if (! ctype_digit($result) || (int) $result <= 0) {
                throw new RuntimeException('Melipayamak returned an unrecognized result: '.$result);
            }

            $log->update([
                'status' => 'sent',
                'provider_code' => $providerCode,
                'provider_message' => 'Accepted by provider',
                'http_status' => $httpStatus,
                'duration_ms' => (int) round((microtime(true) - $startedAt) * 1000),
                'sent_at' => now(),
            ]);
        } catch (Throwable $e) {
            $log->update([
                'status' => 'failed',
                'provider_code' => $providerCode,
                'provider_message' => $providerCode !== null ? 'Provider response: '.$providerCode : null,
                'error_message' => mb_substr($e->getMessage(), 0, 4000),
                'http_status' => $httpStatus,
                'duration_ms' => (int) round((microtime(true) - $startedAt) * 1000),
                'metadata' => array_merge($log->metadata ?? [], ['exception' => class_basename($e)]),
            ]);
            throw $e;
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
