<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\Payment;
use App\Services\Zarinpal;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

class PaymentController extends Controller
{
    /**
     * پرداخت یک سفارش را شروع می‌کند و نشانی صفحه‌ی درگاه را برمی‌گرداند.
     */
    public function start(Request $request, Order $order, Zarinpal $zarinpal)
    {
        abort_unless($order->user_id === $request->user()->id, 404);
        abort_unless($order->status === 'pending_payment', 422, 'این سفارش قابل پرداخت نیست.');

        try {
            $authority = $zarinpal->request(
                $order->total,
                "پرداخت سفارش شماره {$order->id}",
                route('payments.callback'),
            );
        } catch (Throwable $e) {
            Log::error('Zarinpal request failed', ['order' => $order->id, 'error' => $e->getMessage()]);

            abort(502, 'اتصال به درگاه پرداخت برقرار نشد. کمی بعد دوباره تلاش کنید.');
        }

        $order->payments()->create(['amount' => $order->total, 'authority' => $authority]);

        return ['url' => $zarinpal->startUrl($authority)];
    }

    /**
     * درگاه، مشتری را بعد از پرداخت به این نشانی برمی‌گرداند.
     * به پارامتر Status اعتماد نمی‌شود؛ نتیجه فقط با تأیید مستقیم از درگاه پذیرفته می‌شود
     * و مبلغ از رکورد خودمان خوانده می‌شود، نه از درخواست.
     */
    public function callback(Request $request, Zarinpal $zarinpal)
    {
        $authority = (string) $request->query('Authority');
        $returnedOk = $request->query('Status') === 'OK';

        $payment = DB::transaction(function () use ($authority, $returnedOk, $zarinpal) {
            $payment = Payment::where('authority', $authority)->lockForUpdate()->first();

            if (! $payment || $payment->status !== 'pending') {
                return $payment; // ناشناخته، یا قبلاً رسیدگی شده (مثلاً تازه‌سازی صفحه)
            }

            $order = Order::whereKey($payment->order_id)->lockForUpdate()->first();
            $result = null;

            if ($returnedOk && $order->status === 'pending_payment') {
                try {
                    $result = $zarinpal->verify($payment->amount, $authority);
                } catch (Throwable $e) {
                    Log::error('Zarinpal verify failed', ['payment' => $payment->id, 'error' => $e->getMessage()]);

                    return $payment; // وضعیت pending می‌ماند تا با بازگشت دوباره قابل تأیید باشد
                }
            }

            if (! $result) {
                $payment->update(['status' => 'failed']);

                return $payment;
            }

            $payment->update(['status' => 'paid', ...$result]);
            $order->update(['status' => 'paid', 'paid_at' => now(), 'ref_id' => $result['ref_id']]);

            return $payment;
        });

        $query = array_filter([
            'status' => $payment?->status === 'paid' ? 'success' : 'failed',
            'order' => $payment?->order_id,
            'ref' => $payment?->ref_id,
        ]);

        return redirect()->away(config('shop.frontend_url').'/payment/result?'.http_build_query($query));
    }
}
