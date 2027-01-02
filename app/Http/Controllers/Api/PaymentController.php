<?php

namespace App\\Http\\Controllers\\Api;

use App\\Http\\Controllers\\Controller;
use App\\Models\\Order;
use App\\Models\\Payment;
use App\\Services\\Aqayepardakht;
use App\\Services\\MelipayamakSms;
use Illuminate\\Http\\Request;
use Illuminate\\Support\\Facades\\DB;
use Illuminate\\Support\\Facades\\Log;
use Throwable;

class PaymentController extends Controller
{
    public function start(Request $request, Order $order, Aqayepardakht $gateway)
    {
        abort_unless($order->user_id === $request->user()->id, 404);
        abort_unless($order->status === 'pending_payment', 422, 'این سفارش قابل پرداخت نیست.');

        try {
            $trackingCode = $gateway->request(
                (int) $order->total,
                "پرداخت سفارش شماره {$order->id}",
                route('payments.callback'),
                $order->phone,
                $order->recipient,
                (string) $order->id,
            );
        } catch (Throwable $e) {
            Log::error('Aqayepardakht request failed', [
                'order' => $order->id,
                'error' => $e->getMessage(),
            ]);
            abort(502, 'اتصال به درگاه پرداخت برقرار نشد. کمی بعد دوباره تلاش کنید.');
        }

        $order->payments()->create([
            'gateway' => 'aqayepardakht',
            'amount' => $order->total,
            'authority' => $trackingCode,
        ]);

        return ['url' => $gateway->startUrl($trackingCode)];
    }

    public function callback(Request $request, Aqayepardakht $gateway, MelipayamakSms $sms)
    {
        // درگاه ممکن است پارامترها را در query یا body ارسال کند.
        $trackingCode = (string) ($request->input('tracking_code') ?? $request->query('tracking_code', ''));
        $trackingNumber = $request->input('tracking_number') ?? $request->query('tracking_number');

        $payment = DB::transaction(function () use ($trackingCode, $trackingNumber, $gateway) {
            $payment = Payment::where('authority', $trackingCode)->lockForUpdate()->first();
            if (! $payment || $payment->status !== 'pending') {
                return $payment;
            }

            $order = Order::whereKey($payment->order_id)->lockForUpdate()->first();
            if (! $order || $order->status !== 'pending_payment') {
                $payment->update(['status' => 'failed']);
                return $payment;
            }

            try {
                // مبلغ همواره از رکورد پرداخت خوانده می‌شود؛ callback قابل اعتماد نیست.
                $result = $gateway->verify((int) $payment->amount, $trackingCode, $trackingNumber ? (string) $trackingNumber : null);
            } catch (Throwable $e) {
                Log::error('Aqayepardakht verify failed', [
                    'payment' => $payment->id,
                    'error' => $e->getMessage(),
                ]);
                // در خطای ارتباطی، pending باقی می‌ماند تا امکان استعلام مجدد وجود داشته باشد.
                return $payment;
            }

            $payment->update(['status' => 'paid', ...$result]);
            $order->update([
                'status' => 'paid',
                'paid_at' => now(),
                'ref_id' => $result['ref_id'],
            ]);

            return $payment;
        });

        if ($payment?->status === 'paid' && $payment->wasChanged('status')) {
            $sms->sendOrderStatus($payment->order);
        }

        $query = array_filter([
            'status' => $payment?->status === 'paid' ? 'success' : 'failed',
            'order' => $payment?->order_id,
            'ref' => $payment?->ref_id,
        ]);

        return redirect()->away(config('shop.frontend_url').'/payment/result?'.http_build_query($query));
    }
}
