<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\CartItem;
use App\Models\Product;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class CartController extends Controller
{
    public function index(Request $request)
    {
        return $this->cart($request);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'product_id' => ['required', 'integer', 'exists:products,id'],
            'quantity' => ['nullable', 'integer', 'min:1'],
        ]);

        $product = Product::where('is_active', true)->findOrFail($data['product_id']);

        $item = CartItem::firstOrNew([
            'user_id' => $request->user()->id,
            'product_id' => $product->id,
        ]);

        $quantity = ($item->exists ? $item->quantity : 0) + ($data['quantity'] ?? 1);
        $this->ensureStock($product, $quantity);

        $item->quantity = $quantity;
        $item->save();

        return $this->cart($request);
    }

    public function update(Request $request, CartItem $item)
    {
        abort_unless($item->user_id === $request->user()->id, 404);

        $data = $request->validate(['quantity' => ['required', 'integer', 'min:1']]);
        $this->ensureStock($item->product, $data['quantity']);

        $item->update($data);

        return $this->cart($request);
    }

    public function destroy(Request $request, CartItem $item)
    {
        abort_unless($item->user_id === $request->user()->id, 404);

        $item->delete();

        return $this->cart($request);
    }

    private function ensureStock(Product $product, int $quantity): void
    {
        if ($quantity > $product->stock) {
            throw ValidationException::withMessages([
                'quantity' => ["موجودی «{$product->name}» فقط {$product->stock} عدد است."],
            ]);
        }
    }

    private function cart(Request $request)
    {
        $items = $request->user()->cartItems()->with('product.category')->orderBy('id')->get();

        return response()->json([
            'items' => $items,
            'count' => $items->sum('quantity'),
            'total' => $items->sum(fn ($i) => $i->quantity * $i->product->price),
        ]);
    }
}
