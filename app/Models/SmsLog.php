<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SmsLog extends Model
{
    protected $fillable = [
        'user_id', 'order_id', 'provider', 'type', 'endpoint', 'recipient',
        'sender', 'body_id', 'status', 'provider_code', 'provider_message',
        'error_message', 'http_status', 'duration_ms', 'message_length',
        'metadata', 'sent_at',
    ];

    protected function casts(): array
    {
        return [
            'metadata' => 'array',
            'sent_at' => 'datetime',
        ];
    }
}
