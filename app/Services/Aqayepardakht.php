<?php

namespace App\Services;

use App\Exceptions\PaymentGatewayException;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Aqayepardakht API v2 integration.
 * Amounts in this application are stored and sent in Toman.
 */
class Aqayepardakht
{
    private const API_URL = 'https://panel.aqayepardakht.ir/api/v2';
    private const PAYMENT_URL = 'https://panel.aqayepardakht.ir/startpay/';

    private array $lastResponseMetadata = [];

    public function lastResponseMetadata(): array
    {
        return $this->lastResponseMetadata;
    }

    private function pin(): string
    {
        return (string) (config('services.aqayepardakht.pin')
            ?: throw new RuntimeException('AQAYEPARDAKHT_PIN در تنظیمات سرور تعریف نشده است.'));
    }

    private function isSandbox(): bool
    {
        return (bool) config('services.aqayepardakht.sandbox', false);
    }

    private function http()
    {
        return Http::acceptJson()
            ->asJson()
            ->timeout((int) config('services.aqayepardakht.timeout', 20));
    }

    private function rememberResponse($response): array
    {
        $body = $response->json();
        $responseData = is_array($body)
            ? $body
            : ['raw_body' => mb_substr((string) $response->body(), 0, 2000)];

        $this->lastResponseMetadata = [
            'http_status' => $response->status(),
            'response_data' => $responseData,
        ];

        return is_array($body) ? $body : [];
    }

    private function throwProviderError(string $operation, $response, array $body): never
    {
        $providerCode = isset($body['code']) ? (string) $body['code'] : (string) $response->status();
        $providerMessage = $body['message'] ?? $body['error'] ?? 'پاسخ نامعتبر از درگاه';
        $message = $operation.' آقای پرداخت ناموفق بود (کد '.$providerCode.'): '.$providerMessage;

        throw new PaymentGatewayException(
            $message,
            $response->status(),
            $providerCode,
            (string) $providerMessage,
            $this->lastResponseMetadata['response_data'] ?? $body,
        );
    }

    /**
     * Create a payment and return the provider transid.
     */
    public function request(
        int $amount,
        string $description,
        string $callbackUrl,
        ?string $phone = null,
        ?string $name = null,
        ?string $invoiceId = null
    ): string {
        if ($amount < 1000 || $amount > 400000000) {
            throw new RuntimeException('مبلغ پرداخت باید بین ۱٬۰۰۰ تا ۴۰۰٬۰۰۰٬۰۰۰ تومان باشد.');
        }

        $callbackUrl = (string) (config('services.aqayepardakht.callback_url') ?: $callbackUrl);

        $payload = [
            'pin' => $this->pin(),
            'amount' => $amount,
            'callback' => $callbackUrl,
            'callback_method' => 'GET',
            'description' => $description,
        ];

        if ($phone) {
            $payload['mobile'] = $phone;
        }
        if ($invoiceId) {
            $payload['invoice_id'] = $invoiceId;
        }

        $response = $this->http()->post(self::API_URL.'/create', $payload);
        $body = $this->rememberResponse($response);

        $transId = $body['transid'] ?? null;
        if (! $response->successful() || ($body['status'] ?? null) !== 'success' || ! $transId) {
            $this->throwProviderError('ایجاد تراکنش', $response, $body);
        }

        return (string) $transId;
    }

    public function startUrl(string $transId): string
    {
        $path = $this->isSandbox() ? 'sandbox/' : '';
        return self::PAYMENT_URL.$path.rawurlencode($transId);
    }

    /**
     * Verify using the amount saved in our database, never callback input.
     *
     * @return array{ref_id: string, card_pan: ?string}
     */
    public function verify(int $amount, string $transId, ?string $trackingNumber = null, ?string $cardNumber = null): array
    {
        $response = $this->http()->post(self::API_URL.'/verify', [
            'pin' => $this->pin(),
            'amount' => $amount,
            'transid' => $transId,
        ]);
        $body = $this->rememberResponse($response);

        if (! $response->successful() || ($body['status'] ?? null) !== 'success' || (string) ($body['code'] ?? '') !== '1') {
            $this->throwProviderError('تأیید تراکنش', $response, $body);
        }

        return [
            'ref_id' => (string) ($trackingNumber ?: $transId),
            'card_pan' => $cardNumber,
        ];
    }
}
