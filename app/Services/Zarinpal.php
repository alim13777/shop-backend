<?php

namespace App\Services;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * اتصال به درگاه زرین‌پال (نسخه‌ی ۴ API).
 * مبلغ‌ها به تومان فرستاده می‌شوند (currency = IRT).
 */
class Zarinpal
{
    private function baseUrl(): string
    {
        return config('shop.zarinpal.sandbox')
            ? 'https://sandbox.zarinpal.com'
            : 'https://payment.zarinpal.com';
    }

    /** کد پذیرنده‌ی آزمایشی: سندباکس هر UUID معتبری را می‌پذیرد و پولی جابه‌جا نمی‌شود. */
    private const SANDBOX_MERCHANT_ID = '5fcb5d42-ad08-4bf1-80e4-aa4e8151f687';

    private function merchantId(): string
    {
        $merchantId = config('shop.zarinpal.merchant_id');

        // در سندباکس بدون تنظیم هم کار می‌کند؛ درگاه واقعی حتماً کد پذیرنده‌ی خودش را می‌خواهد.
        if (! $merchantId && config('shop.zarinpal.sandbox')) {
            return self::SANDBOX_MERCHANT_ID;
        }

        return $merchantId
            ?: throw new RuntimeException('ZARINPAL_MERCHANT_ID در فایل .env تنظیم نشده است.');
    }

    private function http(): PendingRequest
    {
        $http = Http::acceptJson()->asJson()->timeout(20);
        $caBundle = config('shop.zarinpal.ca_bundle');

        return $caBundle ? $http->withOptions(['verify' => $caBundle]) : $http;
    }

    /**
     * درخواست پرداخت می‌سازد و کد پیگیری درگاه (authority) را برمی‌گرداند.
     */
    public function request(int $amount, string $description, string $callbackUrl): string
    {
        $response = $this->http()->post($this->baseUrl().'/pg/v4/payment/request.json', [
            'merchant_id' => $this->merchantId(),
            'amount' => $amount,
            'currency' => 'IRT',
            'description' => $description,
            'callback_url' => $callbackUrl,
        ]);

        $authority = $response->json('data.authority');

        if ((int) $response->json('data.code') !== 100 || ! $authority) {
            throw new RuntimeException('زرین‌پال درخواست پرداخت را نپذیرفت: '.$this->error($response->json()));
        }

        return $authority;
    }

    public function startUrl(string $authority): string
    {
        return $this->baseUrl().'/pg/StartPay/'.$authority;
    }

    /**
     * پرداخت را نزد درگاه تأیید می‌کند.
     * در صورت موفقیت شماره‌ی پیگیری و شماره‌ی کارت را برمی‌گرداند، وگرنه null.
     *
     * @return array{ref_id: string, card_pan: ?string}|null
     */
    public function verify(int $amount, string $authority): ?array
    {
        $response = $this->http()->post($this->baseUrl().'/pg/v4/payment/verify.json', [
            'merchant_id' => $this->merchantId(),
            'amount' => $amount,
            'authority' => $authority,
        ]);

        // 100 = تأیید شد، 101 = قبلاً تأیید شده بود
        if (! in_array((int) $response->json('data.code'), [100, 101], true)) {
            return null;
        }

        return [
            'ref_id' => (string) $response->json('data.ref_id'),
            'card_pan' => $response->json('data.card_pan'),
        ];
    }

    private function error(?array $body): string
    {
        $errors = $body['errors'] ?? [];

        return is_array($errors) && isset($errors['message'])
            ? $errors['message'].' (کد '.($errors['code'] ?? '?').')'
            : 'پاسخ نامعتبر';
    }
}
