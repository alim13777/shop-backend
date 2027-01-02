<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\Product;
use App\Services\MelipayamakSms;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class OrderController extends Controller
{
    public function index(Request $request)
    {
        return $request->user()->orders()->with('items')->latest('id')->get();
    }

    public function show(Request $request, Order $order)
    {
        abort_unless($order->user_id === $request->user()->id, 404);

        return $order->load('items');
    }

    /**
     * مشتری فقط سفارش پرداخت‌نشده‌ی خودش را می‌تواند لغو کند.
     */
    public function cancel(Request $request, Order $order)
    {
        abort_unless($order->user_id === $request->user()->id, 404);
        abort_unless($order->status === 'pending_payment', 422, 'فقط سفارش پرداخت‌نشده قابل لغو است.');

        DB::transaction(function () use ($order) {
            $lockedOrder = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();
            abort_unless($lockedOrder->status === 'pending_payment', 422, 'فقط سفارش پرداخت‌نشده قابل لغو است.');

            $lockedOrder->cancel();
            $lockedOrder->refresh();
            OrderStatusSms::enqueue($lockedOrder);
        });

        return $order->refresh()->load('items');
    }

    /**
     * اطلاعات فاکتور فقط برای سفارش پرداخت‌شده و مالک همان سفارش.
     */
    public function invoice(Request $request, Order $order)
    {
        abort_unless($order->user_id === $request->user()->id, 404);
        abort_unless(in_array($order->status, ['paid', 'processing', 'shipped', 'delivered'], true), 422, 'فاکتور پس از پرداخت موفق قابل دریافت است.');

        $order->load('items');
        $payment = $order->payments()->where('status', 'paid')->latest('id')->first();

        return response()->json([
            'invoice_number' => 'INV-'.str_pad((string) $order->id, 8, '0', STR_PAD_LEFT),
            'issued_at' => ($order->paid_at ?? $order->created_at)->toISOString(),
            'store' => [
                'name' => config('shop.invoice.name'),
                'phone' => config('shop.invoice.phone'),
                'address' => config('shop.invoice.address'),
            ],
            'customer' => [
                'name' => $order->recipient,
                'phone' => $order->phone,
                'province' => $order->province,
                'city' => $order->city,
                'address' => $order->address,
                'postal_code' => $order->postal_code,
            ],
            'order' => [
                'id' => $order->id,
                'status' => $order->status,
                'total' => (int) $order->total,
                'paid_at' => optional($order->paid_at)->toISOString(),
            ],
            'items' => $order->items->map(fn ($item) => [
                'name' => $item->product_name,
                'price' => (int) $item->price,
                'quantity' => (int) $item->quantity,
                'total' => (int) $item->price * (int) $item->quantity,
            ])->values(),
            'payment' => $payment ? [
                'gateway' => $payment->gateway,
                'tracking_code' => $payment->authority,
                'reference' => $payment->ref_id,
                'amount' => (int) $payment->amount,
                'status' => $payment->status,
            ] : null,
        ]);
    }

    /**
     * ثبت سفارش از روی سبد خرید.
     * سفارش با وضعیت pending_payment ساخته می‌شود و موجودی همین‌جا کم می‌شود؛
     * پرداخت در PaymentController انجام می‌شود.
     */
    public function store(Request $request)
    {
        $data = $request->validate([
            'address_id' => ['required', 'integer'],
        ]);

        $user = $request->user();
        $address = $user->addresses()->findOrFail($data['address_id']);

        $order = DB::transaction(function () use ($user, $address) {
            $cartItems = $user->cartItems()->get();

            if ($cartItems->isEmpty()) {
                throw ValidationException::withMessages(['cart' => ['سبد خرید خالی است.']]);
            }

            $products = Product::whereIn('id', $cartItems->pluck('product_id'))
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            $total = 0;
            $lines = [];

            foreach ($cartItems as $item) {
                $product = $products->get($item->product_id);

                if (! $product || ! $product->is_active) {
                    throw ValidationException::withMessages(['cart' => ['یکی از کالاهای سبد دیگر موجود نیست.']]);
                }

                if ($item->quantity > $product->stock) {
                    throw ValidationException::withMessages([
                        'cart' => ["موجودی «{$product->name}» فقط {$product->stock} عدد است."],
                    ]);
                }

                $product->decrement('stock', $item->quantity);
                $total += $product->price * $item->quantity;
                $lines[] = [
                    'product_id' => $product->id,
                    'product_name' => $product->name,
                    'price' => $product->price,
                    'quantity' => $item->quantity,
                ];
            }

            $order = $user->orders()->create([
                'status' => 'pending_payment',
                'total' => $total,
                ...$address->only(['recipient', 'phone', 'province', 'city', 'address', 'postal_code']),
            ]);

            $order->items()->createMany($lines);
            $user->cartItems()->delete();

            return $order;
        });

        return response()->json($order->load('items'), 201);
    }
}
