<?php

namespace App\\Http\\Controllers\\Api\\Admin;

use App\\Http\\Controllers\\Controller;
use App\\Models\\Order;
use App\\Services\\MelipayamakSms;
use Illuminate\\Http\\Request;
use Illuminate\\Validation\\Rule;

class OrderController extends Controller
{
    public function index()
    {
        return Order::with(['items', 'user:id,name,phone'])->latest('id')->get();
    }

    public function update(Request $request, Order $order, MelipayamakSms $sms)
    {
        $data = $request->validate(['status' => ['required', Rule::in(Order::STATUSES)]]);
        abort_if($order->status === 'cancelled' && $data['status'] !== 'cancelled', 422, 'سفارش لغوشده قابل بازگردانی نیست.');

        $previousStatus = $order->status;
        if ($data['status'] === 'cancelled') {
            $order->cancel();
        } else {
            $order->update($data);
        }

        $order->refresh();
        if ($previousStatus !== $order->status) {
            $sms->sendOrderStatus($order);
        }

        return $order->load(['items', 'user:id,name,phone']);
    }
}
