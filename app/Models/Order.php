<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Order extends Model
{
    public const STATUSES = [
        'pending_payment', 'paid', 'processing', 'shipped', 'delivered', 'cancelled',
    ];

    protected $fillable = [
        'user_id', 'status', 'total', 'recipient', 'phone', 'province', 'city', 'address', 'postal_code',
    ];

    protected function casts(): array
    {
        return ['total' => 'integer'];
    }

    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
