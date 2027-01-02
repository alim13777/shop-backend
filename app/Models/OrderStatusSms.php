<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class OrderStatusSms extends Model
{
    protected $table = 'order_status_sms_outbox';

    protected $fillable = [
        'order_id', 'order_number', 'recipient', 'order_status',
        'status', 'attempts', 'available_at', 'reserved_at', 'sent_at', 'last_error',
    ];

    protected function casts(): array
    {
        return [
            'available_at' => 'datetime',
            'reserved_at' => 'datetime',
            'sent_at' => 'datetime',
        ];
    }

    public static function enqueue(Order $order): self
    {
        return static::create([
            'order_id' => $order->id,
            'order_number' => $order->id,
            'recipient' => $order->phone,
            'order_status' => $order->status,
            'status' => 'pending',
            'available_at' => now(),
        ]);
    }
}
