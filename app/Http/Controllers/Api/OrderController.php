<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\Product;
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
     * ثبت سفارش از روی سبد خرید.
     * پرداخت واقعی وصل نیست: سفارش با وضعیت pending_payment ساخته می‌شود
     * و درگاه پرداخت باید بعد از همین نقطه اضافه شود.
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
