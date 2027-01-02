<?php

namespace App\Services;

use App\Models\Order;
use App\Models\Payment;
use App\Models\PaymentLog;
use Illuminate\Http\Request;
use Throwable;

class PaymentLogger
{
    public function log(
        string $event,
        string $status,
        ?Order $order = null,
        ?Payment $payment = null,
        array $details = [],
        ?Request $request = null
    ): void {
        try {
            PaymentLog::create([
                'order_id' => $order?->id ?? $payment?->order_id,
                'payment_id' => $payment?->id,
                'gateway' => 'aqayepardakht',
                'event' => $event,
                'status' => $status,
                'amount' => $payment?->amount ?? $order?->total,
                'tracking_code' => $payment?->authority ?? ($details['tracking_code'] ?? null),
                'provider_code' => isset($details['provider_code']) ? (string) $details['provider_code'] : null,
                'provider_message' => $details['provider_message'] ?? null,
                'error_message' => $details['error_message'] ?? null,
                'http_status' => $details['http_status'] ?? null,
                'duration_ms' => $details['duration_ms'] ?? null,
                'request_data' => $this->safeData($details['request_data'] ?? []),
                'response_data' => $this->safeData($details['response_data'] ?? []),
                'ip_address' => $request?->ip(),
                'user_agent' => $request?->userAgent(),
            ]);
        } catch (Throwable $e) {
            // Logging must never prevent checkout or callback handling.
            report($e);
        }
    }

    private function safeData(array $data): array
    {
        $sensitive = ['pin', 'password', 'token', 'authorization', 'card_number', 'card_pan'];

        foreach ($data as $key => $value) {
            if (in_array(strtolower((string) $key), $sensitive, true)) {
                unset($data[$key]);
                continue;
            }

            if (is_array($value)) {
                $data[$key] = $this->safeData($value);
            }
        }

        return $data;
    }
}
