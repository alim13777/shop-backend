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
        $this->sendSimpleSms($phone, "کد تایید شما: {$code}");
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
            $message = "سفارش شما شماره {$order->id} اکنون در وضعیت «{$status}» قرار دارد.";
            $this->sendSimpleSms($order->phone, $message);
        } catch (Throwable $e) {
            Log::error('Order status SMS failed.', [
                'order_id' => $order->id,
                'error' => $e->getMessage(),
            ]);
        }
    }

    private function sendSimpleSms(string $phone, string $text): void
    {
        $username = config('services.melipayamak.username');
        $password = config('services.melipayamak.password');
        $from = config('services.melipayamak.from');

        if (! $username || ! $password || ! $from) {
            throw new RuntimeException('Melipayamak credentials or sender number are not configured.');
        }

        $response = Http::asForm()
            ->timeout(20)
            ->post('https://rest.payamak-panel.com/api/SendSMS/SendSimpleSMS2', [
                'username' => $username,
                'password' => $password,
                'from' => $from,
                'to' => $phone,
                'text' => $text,
                'isflash' => false,
            ])
            ->throw();

        $raw = trim($response->body());
        $decoded = $response->json();
        $value = is_array($decoded)
            ? ($decoded['Value'] ?? $decoded['value'] ?? null)
            : $raw;

        if ($raw === '' || (is_numeric($value) && (int) $value < 0)) {
            throw new RuntimeException('Melipayamak rejected the SMS request: '.$raw);
        }
    }
}
