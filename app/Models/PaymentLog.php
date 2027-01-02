<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PaymentLog extends Model
{
    protected $fillable = [
        'order_id', 'payment_id', 'gateway', 'event', 'status', 'amount',
        'tracking_code', 'provider_code', 'provider_message', 'error_message',
        'http_status', 'duration_ms', 'request_data', 'response_data',
        'ip_address', 'user_agent',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'integer',
            'request_data' => 'array',
            'response_data' => 'array',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }
}
