<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

class Order extends Model
{
    public const STATUSES = [
        'pending_payment', 'paid', 'processing', 'shipped', 'delivered', 'cancelled',
    ];

    protected $fillable = [
        'user_id', 'status', 'total', 'paid_at', 'ref_id',
        'recipient', 'phone', 'province', 'city', 'address', 'postal_code',
    ];

    protected function casts(): array
    {
        return ['total' => 'integer', 'paid_at' => 'datetime'];
    }

    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    public function paymentLogs(): HasMany
    {
        return $this->hasMany(PaymentLog::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * سفارش را لغو می‌کند و موجودی کالاها را برمی‌گرداند.
     * اگر سفارش قبلاً لغو شده باشد کاری نمی‌کند تا موجودی دو بار برنگردد.
     */
    public function cancel(): void
    {
        DB::transaction(function () {
            $order = static::whereKey($this->id)->lockForUpdate()->first();

            if ($order->status === 'cancelled') {
                return;
            }

            foreach ($order->items as $item) {
                if ($item->product_id) {
                    Product::whereKey($item->product_id)->increment('stock', $item->quantity);
                }
            }

            $order->update(['status' => 'cancelled']);
        });

        $this->refresh();
    }
}
