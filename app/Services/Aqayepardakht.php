<?php

namespace App\Services;

use App\Exceptions\PaymentGatewayException;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * اتصال به درگاه آقای پرداخت.
 * مطابق SDK رسمی: POST /v3/pay و POST /v3/verify
 * مبلغ‌ها در این پروژه به تومان هستند.
 */
class Aqayepardakht
{
    private array $lastResponseMetadata = [];

    public function lastResponseMetadata(): array
    {
        return $this->lastResponseMetadata;
    }

    private const API_URL = 'https://api.aqayepardakht.ir/v3';
    private const PAYMENT_URL = 'https://api.aqayepardakht.ir/startpay/';

    private function pin(): string
    {
        return (string) (config('services.aqayepardakht.pin')
            ?: throw new RuntimeException('AQAYEPARDAKHT_PIN در تنظیمات سرور تعریف نشده است.'));
    }

    private function http()
    {
        return Http::acceptJson()->asForm()->timeout((int) config('services.aqayepardakht.timeout', 20));
    }

    /**
     * ایجاد درخواست پرداخت و دریافت tracking_code.
     */
    public function request(int $amount, string $description, string $callbackUrl, ?string $phone = null, ?string $name = null, ?string $invoiceId = null): string
    {
        // محدودیت مبلغ مطابق اعتبارسنجی SDK رسمی آقای پرداخت
        if ($amount <= 1000 || $amount >= 100000000) {
            throw new RuntimeException('مبلغ پرداخت باید بیشتر از ۱۰۰۰ و کمتر از ۱۰۰٬۰۰۰٬۰۰۰ تومان باشد.');
        }

        $payload = [
            'pin' => $this->pin(),
            'amount' => $amount,
            'description' => $description,
            'callback' => $callbackUrl,
        ];

        if ($phone) $payload['phone'] = $phone;
        if ($name) $payload['name'] = $name;
        if ($invoiceId) $payload['invoice_id'] = $invoiceId;

        $response = $this->http()->post(self::API_URL.'/pay', $payload);
        $body = $response->json();
        $this->lastResponseMetadata = [
            'http_status' => $response->status(),
            'response_data' => is_array($body) ? $body : [],
        ];

        $trackingCode = data_get($body, 'tracking_code');
        if (! $response->successful() || ! is_array($body) || ($body['status'] ?? null) === 'error' || ! $trackingCode) {
            $message = is_array($body) ? ($body['message'] ?? 'پاسخ نامعتبر از درگاه') : 'پاسخ نامعتبر از درگاه';
            $code = is_array($body) ? ($body['code'] ?? $response->status()) : $response->status();
            throw new PaymentGatewayException("آقای پرداخت درخواست را نپذیرفت (کد {$code}): {$message}", $response->status(), is_numeric($code) ? (string) $code : null, (string) $message, is_array($body) ? $body : []);
        }

        return (string) $trackingCode;
    }

    public function startUrl(string $trackingCode): string
    {
        return self::PAYMENT_URL.rawurlencode($trackingCode);
    }

    /**
     * تأیید تراکنش با مبلغ ثبت‌شده در دیتابیس، نه مبلغ دریافتی از callback.
     *
     * @return array{ref_id: string, card_pan: ?string}
     */
    public function verify(int $amount, string $trackingCode, ?string $trackingNumber = null): array
    {
        $response = $this->http()->post(self::API_URL.'/verify', [
            'pin' => $this->pin(),
            'tracking_code' => $trackingCode,
            'amount' => $amount,
        ]);
        $body = $response->json();
        $this->lastResponseMetadata = [
            'http_status' => $response->status(),
            'response_data' => is_array($body) ? $body : [],
        ];

        if (! $response->successful() || ! is_array($body) || ($body['status'] ?? null) === 'error') {
            $message = is_array($body) ? ($body['message'] ?? 'تأیید تراکنش ناموفق بود') : 'پاسخ نامعتبر از درگاه';
            $code = is_array($body) ? ($body['code'] ?? $response->status()) : $response->status();
            throw new PaymentGatewayException("تأیید پرداخت در آقای پرداخت ناموفق بود (کد {$code}): {$message}", $response->status(), is_numeric($code) ? (string) $code : null, (string) $message, is_array($body) ? $body : []);
        }

        return [
            'ref_id' => (string) ($body['tracking_number'] ?? $trackingNumber ?? $trackingCode),
            'card_pan' => $body['card_number'] ?? $body['card_pan'] ?? null,
        ];
    }
}
