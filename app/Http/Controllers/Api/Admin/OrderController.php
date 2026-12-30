<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Order;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class OrderController extends Controller
{
    public function index()
    {
        return Order::with(['items', 'user:id,name,email'])->latest('id')->get();
    }

    public function update(Request $request, Order $order)
    {
        $data = $request->validate([
            'status' => ['required', Rule::in(Order::STATUSES)],
        ]);

        // موجودی سفارش لغوشده به انبار برگشته است، پس نمی‌شود آن را دوباره فعال کرد.
        abort_if(
            $order->status === 'cancelled' && $data['status'] !== 'cancelled',
            422,
            'سفارش لغوشده قابل بازگردانی نیست.'
        );

        if ($data['status'] === 'cancelled') {
            $order->cancel();
        } else {
            $order->update($data);
        }

        return $order->load(['items', 'user:id,name,email']);
    }
}
