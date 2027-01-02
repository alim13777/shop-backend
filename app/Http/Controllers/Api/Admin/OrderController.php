<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\OrderStatusSms;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class OrderController extends Controller
{
    public function index()
    {
        return Order::with(['items', 'user:id,name,phone'])->latest('id')->get();
    }

    public function update(Request $request, Order $order)
    {
        $data = $request->validate(['status' => ['required', Rule::in(Order::STATUSES)]]);
        abort_if($order->status === 'cancelled' && $data['status'] !== 'cancelled', 422, 'سفارش لغوشده قابل بازگردانی نیست.');

        DB::transaction(function () use ($order, $data) {
            $lockedOrder = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();
            $previousStatus = $lockedOrder->status;

            if ($data['status'] === 'cancelled') {
                $lockedOrder->cancel();
            } else {
                $lockedOrder->update($data);
            }

            $lockedOrder->refresh();
            if ($previousStatus !== $lockedOrder->status) {
                OrderStatusSms::enqueue($lockedOrder);
            }
        });

        return $order->refresh()->load(['items', 'user:id,name,phone']);
    }
}
