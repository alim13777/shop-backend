<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\User;
use Illuminate\Support\Carbon;

class DashboardController extends Controller
{
    /** سفارش‌هایی که پولشان دریافت شده و در درآمد حساب می‌شوند. */
    private const PAID = ['paid', 'processing', 'shipped', 'delivered'];

    /** موجودی کمتر یا مساوی این عدد «رو به اتمام» حساب می‌شود. */
    private const LOW_STOCK = 5;

    public function index()
    {
        $byStatus = Order::selectRaw('status, COUNT(*) as count')->groupBy('status')->pluck('count', 'status');

        // هفت روز اخیر، از قدیم به جدید؛ روزهای بدون سفارش صفر می‌مانند.
        $from = Carbon::today()->subDays(6);
        $recent = Order::where('created_at', '>=', $from)->get(['status', 'total', 'created_at']);
        $days = [];
        for ($i = 0; $i < 7; $i++) {
            $day = $from->copy()->addDays($i);
            $orders = $recent->filter(fn (Order $o) => $o->created_at->isSameDay($day));
            $days[] = [
                'date' => $day->toDateString(),
                'orders' => $orders->count(),
                'revenue' => (int) $orders->whereIn('status', self::PAID)->sum('total'),
            ];
        }

        return [
            'revenue' => (int) Order::whereIn('status', self::PAID)->sum('total'),
            'orders' => (int) $byStatus->sum(),
            'paid_orders' => (int) $byStatus->only(self::PAID)->sum(),
            'pending_orders' => (int) ($byStatus['pending_payment'] ?? 0),
            'customers' => User::where('is_admin', false)->count(),
            'products' => Product::count(),
            'inactive_products' => Product::where('is_active', false)->count(),
            'out_of_stock' => Product::where('stock', '<', 1)->count(),
            'by_status' => collect(Order::STATUSES)->mapWithKeys(fn ($s) => [$s => (int) ($byStatus[$s] ?? 0)]),
            'days' => $days,
            'top_products' => OrderItem::selectRaw('product_name, SUM(quantity) as quantity, SUM(price * quantity) as amount')
                ->whereIn('order_id', Order::where('status', '!=', 'cancelled')->select('id'))
                ->groupBy('product_name')
                ->orderByDesc('quantity')
                ->limit(5)
                ->get()
                ->map(fn ($row) => [
                    'name' => $row->product_name,
                    'quantity' => (int) $row->quantity,
                    'amount' => (int) $row->amount,
                ]),
            'low_stock' => Product::where('stock', '<=', self::LOW_STOCK)
                ->orderBy('stock')
                ->limit(6)
                ->get(['id', 'name', 'stock']),
            'latest_orders' => Order::with('user:id,name,phone')
                ->latest()
                ->limit(5)
                ->get(['id', 'user_id', 'status', 'total', 'created_at']),
        ];
    }
}
