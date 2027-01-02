<?php

namespace App\\Services;

use App\\Models\\Order;
use Illuminate\\Support\\Facades\\Http;
use Illuminate\\Support\\Facades\\Log;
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
                'error_type' => class_basename($e),
            ]);
        }
    }

    /**
     * The official REST SDK uses Value as the send result (RecId or error code).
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
            throw new RuntimeException('Melipayamak connection failed ('.class_basename($e).').', 0, $e);
        }

        $value = $response->json('Value');
        $result = is_scalar($value) ? trim((string) $value) : '';

        // The provider returns the message RecId in Value; documented error
        // codes are numeric too, so only a positive RecId is accepted as success.
        if (! $response->successful() || ! ctype_digit($result) || (int) $result <= 0) {
            throw new RuntimeException(sprintf(
                'Melipayamak rejected SMS (http=%d).',
                $response->status()
            ));
        }
    }
}
