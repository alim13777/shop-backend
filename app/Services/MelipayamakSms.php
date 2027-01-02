<?php

namespace App\\Services;

use App\\Models\\Order;
use Illuminate\\Support\\Facades\\Log;
use Melipayamak\\MelipayamakApi;
use RuntimeException;
use Throwable;

class MelipayamakSms
{
    public function sendOtp(string $phone, string $code): void
    {
        $bodyId = config('services.melipayamak.otp_body_id');
        if (! $bodyId) throw new RuntimeException('MELIPAYAMAK_OTP_BODY_ID is not configured.');

        $this->sendPattern($phone, [(string) $code], (int) $bodyId);
    }

    public function sendOrderStatus(Order $order): void
    {
        $bodyId = config('services.melipayamak.order_body_id');
        if (! $bodyId) {
            Log::warning('Order SMS skipped: MELIPAYAMAK_ORDER_BODY_ID is not configured.', ['order_id' => $order->id]);
            return;
        }

        $labels = [
            'pending_payment' => 'در انتظار پرداخت',
            'paid' => 'پرداخت‌شده',
            'processing' => 'در حال آماده‌سازی',
            'shipped' => 'ارسال‌شده',
            'delivered' => 'تحویل‌شده',
            'cancelled' => 'لغوشده',
        ];

        try {
            $this->sendPattern($order->phone, [
                (string) $order->id,
                $labels[$order->status] ?? $order->status,
            ], (int) $bodyId);
        } catch (Throwable $e) {
            Log::error('Order status SMS failed.', ['order_id' => $order->id, 'error' => $e->getMessage()]);
        }
    }

    private function sendPattern(string $phone, array $variables, int $bodyId): void
    {
        $username = config('services.melipayamak.username');
        $password = config('services.melipayamak.password');
        if (! $username || ! $password) {
            throw new RuntimeException('Melipayamak credentials are not configured.');
        }

        $api = new MelipayamakApi($username, $password);
        $sms = $api->sms();
        // مقادیر متغیرهای پترن به ترتیب تعریف‌شده در پنل ارسال می‌شوند.
        $response = $sms->sendByBaseNumber(implode(',', $variables), $phone, $bodyId);
        $decoded = json_decode((string) $response, true);
        $value = is_array($decoded) ? ($decoded['Value'] ?? $decoded['value'] ?? null) : trim((string) $response);

        if ((is_numeric($value) && (int) $value < 0) || $response === false || $response === null || $response === '') {
            throw new RuntimeException('Melipayamak rejected the SMS request: '.(string) $response);
        }
    }
}
