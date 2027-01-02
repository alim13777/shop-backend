<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AuditLog extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'user_id', 'event', 'service', 'method', 'route', 'status_code',
        'successful', 'ip_address', 'user_agent', 'request_data',
        'duration_ms', 'exception', 'created_at',
    ];

    protected function casts(): array
    {
        return [
            'request_data' => 'array',
            'successful' => 'boolean',
            'created_at' => 'datetime',
        ];
    }
}
