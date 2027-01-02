<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\PaymentGatewayException;
use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\Payment;
use App\Services\Aqayepardakht;
use App\Services\MelipayamakSms;
use App\Services\PaymentLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

class PaymentController extends Controller
{
    public function start(Request $request, Order $order, Aqayepardakht $gateway, PaymentLogger $paymentLogger)
    {
        abort_unless($order->user_id === $request->user()->id, 404);
        abort_unless($order->status === 'pending_payment', 422, 'این سفارش قابل پرداخت نیست.');

        $amount = (int) $order->total;
        if ($amount < 1000 || $amount > 400000000) {
            $message = 'مبلغ پرداخت باید بین ۱٬۰۰۰ تا ۴۰۰٬۰۰۰٬۰۰۰ تومان باشد.';
            $paymentLogger->log('payment_amount_invalid', 'failed', $order, null, [
                'error_message' => $message,
                'request_data' => ['amount' => $amount],
            ], $request);

            return response()->json(['message' => $message], 422);
        }

        $startedAt = microtime(true);
        $paymentLogger->log('payment_request_started', 'pending', $order, null, [
            'request_data' => ['amount' => $amount, 'callback' => config('services.aqayepardakht.callback_url') ?: route('payments.callback')],
        ], $request);

        try {
            $trackingCode = $gateway->request(
                $amount,
                "پرداخت سفارش شماره {$order->id}",
                route('payments.callback'),
                $order->phone,
                $order->recipient,
                (string) $order->id,
            );
        } catch (Throwable $e) {
            $paymentLogger->log('payment_request_failed', 'failed', $order, null, [
                'error_message' => $e->getMessage(),
                'provider_code' => $e instanceof PaymentGatewayException ? $e->providerCode : ($e->getCode() ?: null),
                'provider_message' => $e instanceof PaymentGatewayException ? $e->providerMessage : null,
                'http_status' => $e instanceof PaymentGatewayException ? $e->httpStatus : null,
                'response_data' => $e instanceof PaymentGatewayException ? $e->responseData : [],
                'duration_ms' => (int) round((microtime(true) - $startedAt) * 1000),
            ], $request);
            Log::error('Aqayepardakht request failed', [
                'order' => $order->id,
                'error' => $e->getMessage(),
            ]);
            abort(502, 'اتصال به درگاه پرداخت برقرار نشد. کمی بعد دوباره تلاش کنید.');
        }

        $payment = $order->payments()->create([
            'gateway' => 'aqayepardakht',
            'amount' => $order->total,
            'authority' => $trackingCode,
        ]);

        $paymentLogger->log('payment_request_created', 'success', $order, $payment, [
            'duration_ms' => (int) round((microtime(true) - $startedAt) * 1000),
            ...$gateway->lastResponseMetadata(),
            'response_data' => array_merge($gateway->lastResponseMetadata()['response_data'] ?? [], ['tracking_code' => $trackingCode]),
        ], $request);

        return ['url' => $gateway->startUrl($trackingCode)];
    }

    public function callback(Request $request, Aqayepardakht $gateway, MelipayamakSms $sms, PaymentLogger $paymentLogger)
    {
        $trackingCode = (string) ($request->input('transid') ?? $request->query('transid') ?? $request->input('tracking_code') ?? $request->query('tracking_code', ''));
        $trackingNumber = $request->input('tracking_number') ?? $request->query('tracking_number');
        $callbackStatus = $request->input('status') ?? $request->query('status');
        $cardNumber = $request->input('cardnumber') ?? $request->query('cardnumber');

        $payment = Payment::where('authority', $trackingCode)->first();
        if (! $payment) {
            $paymentLogger->log('callback_payment_not_found', 'failed', null, null, [
                'error_message' => 'Callback did not match a known payment.',
                'request_data' => ['tracking_code' => $trackingCode],
            ], $request);

            return redirect()->away(config('shop.frontend_url').'/payment/result?status=failed');
        }

        $order = Order::find($payment->order_id);
        $paymentLogger->log('payment_callback_received', 'info', $order, $payment, [
            'request_data' => ['transid' => $trackingCode, 'tracking_number' => $trackingNumber, 'status' => $callbackStatus],
        ], $request);

        if ($payment->status !== 'pending') {
            $paymentLogger->log('duplicate_payment_callback', 'info', $order, $payment, [], $request);
            return $this->resultRedirect($payment);
        }

        if ((string) $callbackStatus === '0') {
            $payment->update(['status' => 'failed']);
            $paymentLogger->log('payment_callback_declined', 'failed', $order, $payment, [
                'provider_message' => 'درگاه اعلام کرده است که پرداخت ناموفق بوده است.',
                'request_data' => ['status' => (string) $callbackStatus],
            ], $request);

            return $this->resultRedirect($payment);
        }

        if ((string) $callbackStatus !== '1') {
            $paymentLogger->log('payment_callback_invalid_status', 'failed', $order, $payment, [
                'error_message' => 'Callback did not contain a successful provider status.',
                'request_data' => ['status' => $callbackStatus],
            ], $request);

            return $this->resultRedirect($payment);
        }

        $startedAt = microtime(true);
        $result = null;
        try {
            if (! $order || $order->status !== 'pending_payment') {
                throw new \RuntimeException('سفارش در وضعیت قابل پرداخت نیست.');
            }

            // Amount comes from our database; callback parameters are never trusted for amount.
            $result = $gateway->verify(
                (int) $payment->amount,
                $trackingCode,
                $trackingNumber ? (string) $trackingNumber : null,
                $cardNumber ? (string) $cardNumber : null
            );
        } catch (Throwable $e) {
            $paymentLogger->log('payment_verification_failed', 'failed', $order, $payment, [
                'error_message' => $e->getMessage(),
                'provider_code' => $e instanceof PaymentGatewayException ? $e->providerCode : ($e->getCode() ?: null),
                'provider_message' => $e instanceof PaymentGatewayException ? $e->providerMessage : null,
                'http_status' => $e instanceof PaymentGatewayException ? $e->httpStatus : null,
                'response_data' => $e instanceof PaymentGatewayException ? $e->responseData : [],
                'duration_ms' => (int) round((microtime(true) - $startedAt) * 1000),
            ], $request);
            Log::error('Aqayepardakht verify failed', [
                'payment' => $payment->id,
                'error' => $e->getMessage(),
            ]);

            // Keep pending on gateway/network errors so the payment can be reconciled safely.
            return $this->resultRedirect($payment);
        }

        $updated = DB::transaction(function () use ($payment, $order, $result) {
            $lockedPayment = Payment::whereKey($payment->id)->lockForUpdate()->first();
            if (! $lockedPayment || $lockedPayment->status !== 'pending') {
                return false;
            }

            $lockedOrder = Order::whereKey($lockedPayment->order_id)->lockForUpdate()->first();
            if (! $lockedOrder || $lockedOrder->status !== 'pending_payment') {
                $lockedPayment->update(['status' => 'failed']);
                return false;
            }

            $lockedPayment->update(['status' => 'paid', ...$result]);
            $lockedOrder->update([
                'status' => 'paid',
                'paid_at' => now(),
                'ref_id' => $result['ref_id'],
            ]);

            return true;
        });

        $payment->refresh();
        if ($updated) {
            $paymentLogger->log('payment_verified', 'success', $order, $payment, [
                'duration_ms' => (int) round((microtime(true) - $startedAt) * 1000),
                'provider_message' => 'پرداخت با موفقیت تأیید شد.',
                ...$gateway->lastResponseMetadata(),
                'response_data' => array_merge($gateway->lastResponseMetadata()['response_data'] ?? [], ['ref_id' => $result['ref_id']]),
            ], $request);

            $sms->sendOrderStatus($payment->order);
        } elseif ($payment->status === 'paid') {
            $paymentLogger->log('duplicate_payment_callback', 'info', $order, $payment, [
                'provider_message' => 'این پرداخت قبلاً در درخواست هم‌زمان دیگری تأیید شده بود.',
            ], $request);
        } else {
            $paymentLogger->log('payment_confirmation_not_applied', 'failed', $order, $payment, [
                'error_message' => 'وضعیت سفارش یا پرداخت هنگام ثبت نهایی تغییر کرده بود.',
            ], $request);
        }

        return $this->resultRedirect($payment);
    }

    private function resultRedirect(?Payment $payment)
    {
        $query = array_filter([
            'status' => $payment?->status === 'paid' ? 'success' : ($payment?->status === 'pending' ? 'pending' : 'failed'),
            'order' => $payment?->order_id,
            'ref' => $payment?->ref_id,
        ]);

        return redirect()->away(config('shop.frontend_url').'/payment/result?'.http_build_query($query));
    }
}
