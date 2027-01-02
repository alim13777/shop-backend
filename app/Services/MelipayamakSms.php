<?php

namespace App\Services;

use App\Models\Order;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

class MelipayamakSms
{
    public function sendOtp(string $phone, string $code): void
    {
        $this->send($phone, "کد تایید شما: {$code}");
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
            $this->send($order->phone, $text);
        } catch (Throwable $e) {
            // Do not log message text, credentials, or provider response bodies.
            Log::warning('Melipayamak order SMS failed.', [
                'order_id' => $order->id,
                'error_type' => class_basename($e),
            ]);
        }
    }

    private function send(string $mobile, string $text): void
    {
        $config = config('services.melipayamak', []);
        $username = $config['username'] ?? null;
        $password = $config['password'] ?? null;
        $number = $config['number'] ?? null;
        $timeout = (int) ($config['timeout'] ?? 20);
        $baseUrl = rtrim($config['base_url'] ?? 'https://rest.payamak-panel.com', '/');

        if (! $username || ! $password || ! $number) {
            throw new RuntimeException('Melipayamak is not configured.');
        }

        try {
            $response = Http::asForm()
                ->acceptJson()
                ->timeout($timeout)
                ->post($baseUrl.'/api/SendSMS/SendSMS', [
                    'username' => $username,
                    'password' => $password,
                    'to' => $mobile,
                    'from' => $number,
                    'text' => $text,
                    'isFlash' => 'false',
                ]);
        } catch (Throwable $e) {
            throw new RuntimeException('Melipayamak connection failed ('.class_basename($e).').', 0, $e);
        }

        $value = $response->json('Value');
        $value = is_scalar($value) && ctype_digit((string) $value) ? (string) $value : '';
        $status = $response->json('RetStatus');

        if (
            ! $response->successful()
            || ! is_numeric($status)
            || (int) $status !== 1
            || strlen($value) < 6
        ) {
            $numericStatus = is_numeric($status) ? (string) (int) $status : 'none';
            throw new RuntimeException(sprintf(
                'Melipayamak rejected SMS (http=%d status=%s).',
                $response->status(),
                $numericStatus
            ));
        }
    }
}
